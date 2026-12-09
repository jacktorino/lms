<?php

namespace App\Support;

use Generator;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use PDO;
use PDOException;
use PDOStatement;
use RuntimeException;
use Throwable;

class LegacyLmsImporter
{
    private const SOURCE_TABLES = [
        'announcements',
        'course_modules',
        'course_teachers',
        'courses',
        'enrollments',
        'graph_mailbox_connection',
        'item_blocks',
        'item_completions',
        'item_timers',
        'messages',
        'module_items',
        'quiz_attempts',
        'quiz_certificates',
        'quiz_questions',
        'quiz_settings',
        'users',
    ];

    private const ARCHIVE_TABLES = [
        'announcements',
        'course_modules',
        'course_teachers',
        'enrollments',
        'item_blocks',
        'item_completions',
        'item_timers',
        'messages',
        'module_items',
        'quiz_attempts',
        'quiz_certificates',
        'quiz_questions',
        'quiz_settings',
    ];

    private const TARGET_TABLES = [
        'users',
        'courses',
        'course_sections',
        'lessons',
        'lesson_progress',
        'course_enrollments',
        'course_materials',
        'assessments',
        'assessment_questions',
        'assessment_attempts',
        'assessment_certificates',
        'app_announcements',
        'direct_messages',
        'legacy_import_runs',
        ...self::ARCHIVE_TABLES,
    ];

    private const REDACTED_SOURCE_COLUMNS = [
        'graph_mailbox_connection' => ['access_token', 'refresh_token'],
    ];

    /**
     * @var array<string, list<string>>
     */
    private array $columnCache = [];

    public function __construct(private readonly LegacySqlDumpReader $reader)
    {
    }

    /**
     * @return array<string, mixed>
     */
    public function run(
        string $dumpPath,
        string $clonePath,
        ?string $assetRoot,
        ?string $storageRoot,
        ?string $backupPath,
        bool $commit,
    ): array {
        $staging = $this->stageDump($dumpPath);
        $dumpHash = hash_file('sha256', $dumpPath);
        if ($dumpHash === false) {
            throw new RuntimeException('Unable to calculate the SQL dump checksum.');
        }

        $preflightDatabase = $this->openDatabase($clonePath, false);
        $this->assertCloneSchema($preflightDatabase);
        $assetPlan = $this->assetPlan($staging, $assetRoot, $storageRoot);
        $report = $this->preflight($staging, $preflightDatabase, $assetPlan, $dumpHash);
        $report['mode'] = $commit ? 'write-capable clone import' : 'read-only preflight; no rows or files written';
        $report['committed'] = false;

        if (! $commit) {
            return $report;
        }
        if (! $report['can_import']) {
            throw new RuntimeException('Import is blocked by preflight checks; run without --commit to review the aggregate report.');
        }
        if ($backupPath === null || ! is_dir(dirname($backupPath)) || $storageRoot === null) {
            throw new RuntimeException('A new backup path in an existing directory is required for --commit.');
        }

        $preflightDatabase = null;
        if (file_exists($backupPath) || ! copy($clonePath, $backupPath)) {
            throw new RuntimeException('The clone backup could not be created at the requested path.');
        }
        if (hash_file('sha256', $clonePath) !== hash_file('sha256', $backupPath)) {
            throw new RuntimeException('The clone backup did not match the source clone.');
        }

        $database = $this->openDatabase($clonePath, true);
        $this->assertCloneSchema($database);
        $finalPreflight = $this->preflight($staging, $database, $assetPlan, $dumpHash);
        if (! $finalPreflight['can_import']) {
            throw new RuntimeException('The clone changed after preflight; no import rows were written.');
        }

        $this->currentStorageRoot = realpath($storageRoot) ?: throw new RuntimeException('The isolated media destination is unavailable.');
        $createdFiles = [];
        try {
            $assetPaths = $this->copyAssets($assetPlan['files'], $createdFiles);
            $database->beginTransaction();
            $result = $this->importRows($staging, $database, $assetPaths, $dumpHash);
            $database->commit();
            $report['imported'] = $result;
            $report['committed'] = true;

            return $report;
        } catch (Throwable $exception) {
            if ($database->inTransaction()) {
                $database->rollBack();
            }
            foreach ($createdFiles as $createdFile) {
                if (is_file($createdFile) && ! unlink($createdFile)) {
                    throw new RuntimeException('Import failed and a copied media file could not be removed.', previous: $exception);
                }
            }

            throw $exception;
        }
    }

    private function openDatabase(string $path, bool $write): PDO
    {
        $options = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION];
        if (! $write) {
            $options[PDO::SQLITE_ATTR_OPEN_FLAGS] = PDO::SQLITE_OPEN_READONLY;
        }
        $database = new PDO('sqlite:'.$path, options: $options);
        $database->exec('PRAGMA foreign_keys = ON');
        $database->exec('PRAGMA busy_timeout = 5000');

        return $database;
    }

    private function stageDump(string $path): PDO
    {
        $tables = $this->reader->tableNames($path);
        $missingTables = array_values(array_diff(self::SOURCE_TABLES, $tables));
        $unexpectedTables = array_values(array_diff($tables, self::SOURCE_TABLES));
        if ($missingTables !== [] || $unexpectedTables !== []) {
            throw new RuntimeException('The SQL dump table inventory does not match the supported legacy export.');
        }

        $staging = new PDO('sqlite::memory:', options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $staging->exec('PRAGMA temp_store = MEMORY');
        $staging->exec('CREATE TABLE legacy_rows (table_name TEXT NOT NULL, row_id TEXT NULL, row_json TEXT NOT NULL)');
        $staging->exec('CREATE UNIQUE INDEX legacy_rows_primary_id ON legacy_rows (table_name, row_id) WHERE row_id IS NOT NULL');
        $insert = $this->prepareStatement($staging, 'INSERT INTO legacy_rows (table_name, row_id, row_json) VALUES (:table, :id, :row)');

        try {
            foreach ($this->reader->rows($path, self::REDACTED_SOURCE_COLUMNS) as $record) {
                if (! in_array($record['table'], self::SOURCE_TABLES, true)) {
                    throw new RuntimeException('The SQL dump contains an unsupported table.');
                }
                $row = $record['row'];
                $insert->execute([
                    'table' => $record['table'],
                    'id' => $row['id'] ?? null,
                    'row' => json_encode($row, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE),
                ]);
            }
        } catch (PDOException $exception) {
            throw new RuntimeException('The SQL dump contains duplicate primary identifiers.', previous: $exception);
        }

        return $staging;
    }

    /**
     * @param  array{files: list<array<string, string>>, report: array<string, int|bool>}  $assetPlan
     * @return array<string, mixed>
     */
    private function preflight(
        PDO $staging,
        PDO $database,
        array $assetPlan,
        string $dumpHash,
    ): array {
        $this->assertCloneSchema($database);
        $nonEmptyTables = [];
        foreach (self::TARGET_TABLES as $table) {
            if ((int) $this->queryStatement($database, "SELECT COUNT(*) FROM \"{$table}\"")->fetchColumn() > 0) {
                $nonEmptyTables[] = $table;
            }
        }

        $sourceCounts = [];
        foreach ($this->queryStatement($staging, 'SELECT table_name, COUNT(*) AS row_count FROM legacy_rows GROUP BY table_name') as $row) {
            $sourceCounts[$row['table_name']] = (int) $row['row_count'];
        }
        foreach (self::SOURCE_TABLES as $table) {
            $sourceCounts[$table] = $sourceCounts[$table] ?? 0;
        }
        ksort($sourceCounts);

        $roles = [];
        $emailKeys = [];
        $studentKeys = [];
        $duplicateEmails = 0;
        $duplicateStudentNumbers = 0;
        $unsupportedRoles = 0;
        $includedAdmins = 0;
        foreach ($this->rows($staging, 'users') as $user) {
            $role = strtolower(trim((string) ($user['role'] ?? '')));
            $roles[$role === '' ? '(empty)' : $role] = ($roles[$role === '' ? '(empty)' : $role] ?? 0) + 1;
            if (in_array($role, ['teacher', 'course_designer'], true)) {
                continue;
            }
            if (! in_array($role, ['admin', 'student'], true)) {
                $unsupportedRoles++;

                continue;
            }
            if ($role === 'admin') {
                $includedAdmins++;
            }

            $email = mb_strtolower(trim((string) ($user['email'] ?? '')));
            if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                $unsupportedRoles++;
            } elseif (isset($emailKeys[$email])) {
                $duplicateEmails++;
            } else {
                $emailKeys[$email] = true;
            }

            $studentNumber = mb_strtolower(trim((string) ($user['student_no'] ?? '')));
            if ($studentNumber !== '') {
                if (isset($studentKeys[$studentNumber])) {
                    $duplicateStudentNumbers++;
                } else {
                    $studentKeys[$studentNumber] = true;
                }
            }
        }

        $assetReport = $assetPlan['report'];
        $alreadyImported = $this->prepareStatement($database, 'SELECT COUNT(*) FROM legacy_import_runs WHERE dump_sha256 = :hash');
        $alreadyImported->execute(['hash' => $dumpHash]);
        $alreadyImported = (int) $alreadyImported->fetchColumn() > 0;

        $blocked = $nonEmptyTables !== []
            || $alreadyImported
            || $unsupportedRoles > 0
            || $includedAdmins === 0
            || $duplicateEmails > 0
            || $duplicateStudentNumbers > 0
            || $assetReport['missing'] > 0
            || $assetReport['unsafe'] > 0
            || $assetReport['external'] > 0
            || $assetReport['invalid_images'] > 0
            || $assetReport['destination_collisions'] > 0
            || ($assetReport['references'] > 0 && ! $assetReport['destination_ready']);

        return [
            'can_import' => ! $blocked,
            'source_rows' => $sourceCounts,
            'source_user_roles' => $roles,
            'excluded_roles' => ['teacher', 'course_designer'],
            'unmapped_or_invalid_users' => $unsupportedRoles,
            'included_admins' => $includedAdmins,
            'duplicate_emails' => $duplicateEmails,
            'duplicate_student_numbers' => $duplicateStudentNumbers,
            'clone_non_empty_tables' => $nonEmptyTables,
            'dump_already_imported' => $alreadyImported,
            'assets' => $assetReport,
            'mailbox_connections_discarded' => $sourceCounts['graph_mailbox_connection'],
        ];
    }

    private function assertCloneSchema(PDO $database): void
    {
        if ($this->queryStatement($database, 'PRAGMA quick_check')->fetchColumn() !== 'ok') {
            throw new RuntimeException('The SQLite clone failed its integrity check.');
        }
        if ($this->queryStatement($database, 'PRAGMA foreign_key_check')->fetch(PDO::FETCH_ASSOC) !== false) {
            throw new RuntimeException('The SQLite clone contains foreign-key violations.');
        }

        $existing = array_flip($this->queryStatement($database,
            "SELECT name FROM sqlite_master WHERE type = 'table'",
        )->fetchAll(PDO::FETCH_COLUMN));
        foreach (self::TARGET_TABLES as $table) {
            if (! isset($existing[$table])) {
                throw new RuntimeException("The SQLite clone is missing the required {$table} table.");
            }
            $this->tableColumns($database, $table);
        }

        foreach ([
            'course_enrollments' => ['progress', 'status', 'date_enrolled', 'modality', 'class_id', 'subject', 'section', 'schedule'],
            'direct_messages' => ['read_at'],
            'messages' => ['read_at'],
            'legacy_import_runs' => ['dump_sha256', 'report', 'imported_at'],
        ] as $table => $requiredColumns) {
            $missing = array_values(array_diff($requiredColumns, $this->tableColumns($database, $table)));
            if ($missing !== []) {
                throw new RuntimeException("The SQLite clone is missing importer schema in {$table}.");
            }
        }
    }

    /**
     * @return list<string>
     */
    private function tableColumns(PDO $database, string $table): array
    {
        if (! preg_match('/^[a-z_]+$/', $table)) {
            throw new RuntimeException('An invalid table name was encountered.');
        }
        if (isset($this->columnCache[$table])) {
            return $this->columnCache[$table];
        }

        $columns = array_column(
            $this->queryStatement($database, "PRAGMA table_info('{$table}')")->fetchAll(PDO::FETCH_ASSOC),
            'name',
        );

        return $this->columnCache[$table] = $columns;
    }

    /**
     * @return array{files: list<array<string, string>>, report: array<string, int|bool>}
     */
    private function assetPlan(PDO $staging, ?string $assetRoot, ?string $storageRoot): array
    {
        $references = [];
        foreach ([
            'users' => ['avatar' => 'user_avatars'],
            'courses' => ['cover_image' => 'course_covers', 'banner_path' => 'course_covers'],
            'course_modules' => ['cover_image' => 'section_covers'],
            'module_items' => ['file_path' => 'module_item_files'],
            'item_blocks' => ['file_path' => 'item_block_files'],
        ] as $table => $fields) {
            foreach ($this->rows($staging, $table) as $row) {
                foreach ($fields as $field => $category) {
                    $path = trim((string) ($row[$field] ?? ''));
                    if ($path !== '') {
                        $references[$category.'|'.$path] = ['category' => $category, 'path' => $path];
                    }
                }
            }
        }

        $files = [];
        $missing = 0;
        $unsafe = 0;
        $external = 0;
        $invalidImages = 0;
        $destinationCollisions = 0;
        if ($references !== [] && $assetRoot !== null) {
            $root = realpath($assetRoot);
            if ($root === false || ! is_dir($root)) {
                $unsafe++;
            } else {
                foreach ($references as $reference) {
                    $relative = str_replace('\\', '/', trim($reference['path']));
                    if (preg_match('/^[A-Za-z][A-Za-z0-9+.-]*:\/\//', $relative)) {
                        $external++;

                        continue;
                    }
                    if (
                        $relative === ''
                        || str_starts_with($relative, '/')
                        || preg_match('/^[A-Za-z]:/', $relative)
                        || in_array('..', explode('/', $relative), true)
                    ) {
                        $unsafe++;

                        continue;
                    }

                    $source = realpath($root.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $relative));
                    $rootPrefix = rtrim(strtolower($root), '\\/').DIRECTORY_SEPARATOR;
                    if ($source === false || ! is_file($source) || ! is_readable($source)) {
                        $missing++;

                        continue;
                    }
                    if (! str_starts_with(strtolower($source), strtolower($rootPrefix))) {
                        $unsafe++;

                        continue;
                    }
                            if (in_array($reference['category'], ['user_avatars', 'course_covers', 'section_covers'], true)) {
                                $image = @getimagesize($source);
                                $extension = strtolower(pathinfo($relative, PATHINFO_EXTENSION));
                                if (
                                    $image === false
                                    || ! in_array($extension, ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif', 'bmp'], true)
                                ) {
                                    $invalidImages++;

                                    continue;
                                }
                            }
                            $sourceHash = hash_file('sha256', $source);
                            if ($sourceHash === false) {
                                $missing++;

                                continue;
                            }

                    $target = $this->assetTarget($reference['category'], $relative);
                    $files[] = [
                        'category' => $reference['category'],
                        'source_relative' => $relative,
                        'source' => $source,
                        'sha256' => $sourceHash,
                        'target_relative' => $target['relative'],
                        'target_disk' => $target['disk'],
                    ];
                }
            }
        }

        $pathsUsedByImport = $this->mediaPathsUsedByImport($staging);
        $files = array_values(array_filter(
            $files,
            fn (array $file): bool => isset($pathsUsedByImport[$file['category'].'|'.$file['source_relative']]),
        ));

        if ($storageRoot !== null && is_dir($storageRoot)) {
            $resolvedStorage = realpath($storageRoot);
            if ($resolvedStorage !== false) {
                foreach ($files as $file) {
                    $target = $resolvedStorage.DIRECTORY_SEPARATOR.$file['target_disk'].DIRECTORY_SEPARATOR
                        .str_replace('/', DIRECTORY_SEPARATOR, $file['target_relative']);
                    if (file_exists($target)) {
                        $destinationCollisions++;
                    }
                }
            }
        }

        return [
            'files' => $files,
            'report' => [
                'references' => count($references),
                'checked' => $assetRoot !== null,
                'missing' => $missing,
                'unsafe' => $unsafe,
                'external' => $external,
                'invalid_images' => $invalidImages,
                'destination_collisions' => $destinationCollisions,
                'destination_ready' => $references === [] || $this->validStorageRoot($storageRoot, $assetRoot),
            ],
        ];
    }

    /**
     * @return array<string, true>
     */
    private function mediaPathsUsedByImport(PDO $staging): array
    {
        $paths = [];
        $addPath = static function (array &$paths, string $category, mixed $path): void {
            $path = trim((string) $path);
            if ($path !== '') {
                $paths[$category.'|'.str_replace('\\', '/', $path)] = true;
            }
        };
        foreach ($this->rows($staging, 'users') as $user) {
            if (in_array(strtolower((string) ($user['role'] ?? '')), ['admin', 'student'], true)) {
                $addPath($paths, 'user_avatars', $user['avatar'] ?? null);
            }
        }

        $courseIds = [];
        foreach ($this->rows($staging, 'courses') as $course) {
            $courseIds[(string) ($course['id'] ?? '')] = true;
            $addPath($paths, 'course_covers', $course['cover_image'] ?? null);
            $addPath($paths, 'course_covers', $course['banner_path'] ?? null);
        }
        $moduleIds = [];
        foreach ($this->rows($staging, 'course_modules') as $module) {
            if (isset($courseIds[(string) ($module['course_id'] ?? '')])) {
                $moduleIds[(string) ($module['id'] ?? '')] = true;
                $addPath($paths, 'section_covers', $module['cover_image'] ?? null);
            }
        }
        $itemIds = [];
        foreach ($this->rows($staging, 'module_items') as $item) {
            if (isset($moduleIds[(string) ($item['module_id'] ?? '')])) {
                $itemIds[(string) ($item['id'] ?? '')] = true;
                $addPath($paths, 'module_item_files', $item['file_path'] ?? null);
            }
        }
        foreach ($this->rows($staging, 'item_blocks') as $block) {
            if (isset($itemIds[(string) ($block['item_id'] ?? '')])) {
                $addPath($paths, 'item_block_files', $block['file_path'] ?? null);
            }
        }

        return $paths;
    }

    private function validStorageRoot(?string $storageRoot, ?string $assetRoot): bool
    {
            if ($storageRoot === null || ! is_dir($storageRoot)) {
                return false;
            }
            $storage = realpath($storageRoot);
            $assets = $assetRoot === null ? false : realpath($assetRoot);
            if ($storage === false || $assets === false) {
                return false;
            }

            $storagePrefix = rtrim(strtolower($storage), '\\/').DIRECTORY_SEPARATOR;
            $assetPrefix = rtrim(strtolower($assets), '\\/').DIRECTORY_SEPARATOR;

            return ! str_starts_with(strtolower($storage), $assetPrefix)
                && ! str_starts_with(strtolower($assets), $storagePrefix);
    }

    /**
     * @return array{disk: string, relative: string}
     */
    private function assetTarget(string $category, string $sourceRelative): array
    {
        [$disk, $folder] = match ($category) {
            'user_avatars' => ['public', 'avatars'],
            'course_covers' => ['public', 'courses'],
            'section_covers' => ['public', 'sections'],
            'module_item_files' => ['private', 'module-items'],
            'item_block_files' => ['private', 'item-blocks'],
            default => throw new RuntimeException('The SQL dump refers to an unsupported media category.'),
        };
        $extension = strtolower(pathinfo($sourceRelative, PATHINFO_EXTENSION));
        if (! preg_match('/^[a-z0-9]{1,8}$/', $extension)) {
            $extension = 'bin';
        }
        $digest = substr(hash('sha256', $category."\0".$sourceRelative), 0, 24);

        return [
            'disk' => $disk,
            'relative' => 'legacy-import/'.$folder.'/'.$digest.'.'.$extension,
        ];
    }

    /**
     * @param  list<array<string, string>>  $files
     * @param  list<string>  $createdFiles
     * @return array<string, string>
     */
    private function copyAssets(array $files, array &$createdFiles): array
    {
        $paths = [];
        foreach ($files as $file) {
            $diskPath = $file['target_disk'].DIRECTORY_SEPARATOR
                .str_replace('/', DIRECTORY_SEPARATOR, $file['target_relative']);
            $target = $this->currentStorageRoot.DIRECTORY_SEPARATOR.$diskPath;
            $directory = dirname($target);
            if (! is_dir($directory) && ! mkdir($directory, 0750, true) && ! is_dir($directory)) {
                throw new RuntimeException('The isolated media destination could not be created.');
            }
            $resolvedDirectory = realpath($directory);
            $rootPrefix = rtrim(strtolower($this->currentStorageRoot), '\\/').DIRECTORY_SEPARATOR;
            if ($resolvedDirectory === false || ! str_starts_with(strtolower($resolvedDirectory), $rootPrefix)) {
                throw new RuntimeException('The isolated media destination resolves outside its configured root.');
            }
            if (file_exists($target)) {
                throw new RuntimeException('A planned isolated media destination already exists.');
            }
            $sourceHandle = fopen($file['source'], 'rb');
            $targetHandle = fopen($target, 'xb');
            if ($sourceHandle === false || $targetHandle === false) {
                if (is_resource($sourceHandle)) {
                    fclose($sourceHandle);
                }
                if (is_resource($targetHandle)) {
                    fclose($targetHandle);
                    $createdFiles[] = $target;
                }

                throw new RuntimeException('A referenced media asset could not be copied.');
            }
            $createdFiles[] = $target;
            $copiedBytes = stream_copy_to_stream($sourceHandle, $targetHandle);
            fflush($targetHandle);
            fclose($sourceHandle);
            fclose($targetHandle);
            if ($copiedBytes === false || hash_file('sha256', $target) !== $file['sha256']) {
                throw new RuntimeException('A copied media asset failed its checksum verification.');
            }
            $key = $file['category'].'|'.$file['source_relative'];
            $paths[$key] = $file['target_relative'];
        }

        return $paths;
    }

    private string $currentStorageRoot;

    /**
     * @param  array<string, string>  $assetPaths
     * @return array<string, int>
     */
    private function importRows(
        PDO $staging,
        PDO $database,
        array $assetPaths,
        string $dumpHash,
    ): array
    {
        $counts = [];
        $userMap = $this->importUsers($staging, $database, $assetPaths, $counts);
        $courseRows = iterator_to_array($this->rows($staging, 'courses'), false);
        $moduleRows = iterator_to_array($this->rows($staging, 'course_modules'), false);
        $itemRows = iterator_to_array($this->rows($staging, 'module_items'), false);
        $courseMap = $this->importCourses($database, $courseRows, $moduleRows, $itemRows, $assetPaths, $counts);
        $sectionMap = $this->importSections($database, $moduleRows, $courseMap, $assetPaths, $counts);
        $questionRows = iterator_to_array($this->rows($staging, 'quiz_questions'), false);
        $settingsRows = iterator_to_array($this->rows($staging, 'quiz_settings'), false);
        $itemMap = $this->importLessonsAndAssessments(
            $staging,
            $database,
            $itemRows,
            $sectionMap,
            $questionRows,
            $settingsRows,
            $assetPaths,
            $counts,
        );
        $this->importEnrollments($staging, $database, $userMap, $courseMap, $counts);
        $attemptMap = $this->importAttempts($staging, $database, $userMap, $itemMap, $counts);
        $this->importProgress($staging, $database, $userMap, $itemMap, $counts);
        $this->importCertificates($staging, $database, $userMap, $itemMap, $attemptMap, $counts);
        $this->importAnnouncementsAndMessages($staging, $database, $userMap, $counts);
        $this->archiveLegacyRows($staging, $database, $counts);

        $report = ['dump_sha256' => $dumpHash, 'counts' => $counts];
        $this->insert($database, 'legacy_import_runs', [
            'id' => (string) Str::uuid(),
            'dump_sha256' => $dumpHash,
            'report' => json_encode($report, JSON_THROW_ON_ERROR),
            'imported_at' => now()->toDateTimeString(),
            'created_at' => now()->toDateTimeString(),
            'updated_at' => now()->toDateTimeString(),
        ]);

        return $counts;
    }

    /**
     * @param  array<string, string>  $assetPaths
     * @param  array<string, int>  $counts
     * @return array<array-key, array<string, string|null>>
     */
    private function importUsers(PDO $staging, PDO $database, array $assetPaths, array &$counts): array
    {
        $users = [];
        $includedAdmins = [];
        foreach ($this->rows($staging, 'users') as $row) {
            $role = strtolower(trim((string) ($row['role'] ?? '')));
            if (in_array($role, ['teacher', 'course_designer'], true)) {
                $counts['excluded_users'] = ($counts['excluded_users'] ?? 0) + 1;

                continue;
            }
            if (! in_array($role, ['admin', 'student'], true)) {
                throw new RuntimeException('The SQL dump contains an unsupported user role.');
            }

            $id = $this->integer($row['id'] ?? null, 'user id');
            $createdAt = $this->timestamp($row['created_at'] ?? null) ?? now()->toDateTimeString();
            $status = strtolower(trim((string) ($row['status'] ?? 'active'))) ?: 'active';
            $sourceHash = trim((string) ($row['password_hash'] ?? ''));
            $hashInfo = password_get_info($sourceHash);
            $passwordDriver = (string) config('hashing.driver', 'bcrypt');
            $compatibleHash = $sourceHash !== '' && $hashInfo['algoName'] === $passwordDriver;
            $password = $compatibleHash ? $sourceHash : Hash::make(Str::random(64));
            $avatarPath = $this->assetPath($assetPaths, 'user_avatars', $row['avatar'] ?? null);
            $avatar = $avatarPath === null ? null : '/storage/'.$avatarPath;
            if ($avatar !== null && strlen($avatar) > 64) {
                throw new RuntimeException('A copied profile image path exceeds the supported user avatar column length.');
            }

            $this->insert($database, 'users', [
                'id' => $id,
                'name' => (string) ($row['name'] ?? ''),
                'email' => (string) ($row['email'] ?? ''),
                'student_no' => $row['student_no'] ?? null,
                'section' => $row['section'] ?? null,
                'password' => $password,
                'password_hash' => null,
                'role' => $role,
                'status' => $status,
                'created_at' => $createdAt,
                'updated_at' => $createdAt,
                'last_login_at' => $this->timestamp($row['last_login_at'] ?? null),
                'must_change_password' => $this->boolean($row['must_change_password'] ?? false) || ! $compatibleHash,
                'avatar' => $avatar,
                'last_name' => $row['last_name'] ?? null,
                'first_name' => $row['first_name'] ?? null,
                'middle_name' => $row['middle_name'] ?? null,
                'date_enrolled' => $this->timestamp($row['date_enrolled'] ?? null),
                'modality' => $row['modality'] ?? null,
                'class_id' => $row['class_id'] ?? null,
                'subject' => $row['subject'] ?? null,
                'schedule' => $row['schedule'] ?? null,
                'email_verified_at' => $status === 'active' ? $createdAt : null,
                'remember_token' => null,
            ]);

            $users[(string) $id] = $row + ['id' => (string) $id, 'role' => $role];
            if ($role === 'admin') {
                $includedAdmins[] = $id;
            }
            $counts['users'] = ($counts['users'] ?? 0) + 1;
        }
        $hasMaterialFiles = false;
        foreach (['module_items', 'item_blocks'] as $table) {
            foreach ($this->rows($staging, $table) as $row) {
                if (trim((string) ($row['file_path'] ?? '')) !== '') {
                    $hasMaterialFiles = true;
                    break 2;
                }
            }
        }
        if ($includedAdmins === [] && $hasMaterialFiles) {
            throw new RuntimeException('An imported admin account is required to own course materials.');
        }
        $this->courseMaterialUploader = $includedAdmins[0] ?? null;

        return $users;
    }

    private ?int $courseMaterialUploader = null;

    /**
     * @param  list<array<string, string|null>>  $courses
     * @param  list<array<string, string|null>>  $modules
     * @param  list<array<string, string|null>>  $items
     * @param  array<string, string>  $assetPaths
     * @param  array<string, int>  $counts
     * @return array<array-key, array<string, string|null>>
     */
    private function importCourses(
        PDO $database,
        array $courses,
        array $modules,
        array $items,
        array $assetPaths,
        array &$counts,
    ): array {
        $durationByCourse = $this->courseDurations($modules, $items);

        $courseMap = [];
        foreach ($courses as $row) {
            $id = $this->integer($row['id'] ?? null, 'course id');
            $sourceStatus = strtolower(trim((string) ($row['status'] ?? 'published')));
            $accessStatus = match ($sourceStatus) {
                'published', 'active', 'open' => 'open',
                'draft', 'unpublished', 'closed', 'archived' => 'closed',
                default => throw new RuntimeException('The SQL dump contains an unsupported course status.'),
            };
            $title = trim((string) ($row['title'] ?? ''));
            if ($title === '') {
                throw new RuntimeException('The SQL dump contains a course without a title.');
            }
            $cover = $row['cover_image'] ?: ($row['banner_path'] ?? null);
            $bannerPath = $this->assetPath($assetPaths, 'course_covers', $cover);
            $duration = $durationByCourse[(string) $id] ?? 0;
            if ($duration > 65535) {
                throw new RuntimeException('A course duration exceeds the supported schema range.');
            }
            $createdAt = $this->timestamp($row['created_at'] ?? null) ?? now()->toDateTimeString();
            $this->insert($database, 'courses', [
                'id' => $id,
                'learning_module_id' => null,
                'teacher_id' => null,
                'title' => $title,
                'slug' => 'legacy-course-'.$id,
                'summary' => trim((string) ($row['description'] ?? '')) ?: $title,
                'instructor' => 'Course team',
                'level' => substr((string) ($row['level'] ?? 'Beginner'), 0, 32),
                'duration_minutes' => $duration,
                'sequence' => $id,
                'banner_path' => $bannerPath,
                'access_status' => $accessStatus,
                'duration_mode' => 'ongoing',
                'starts_at' => null,
                'ends_at' => null,
                'completed_at' => null,
                'category' => $row['category'] ?? 'General',
                'description' => $row['description'] ?? null,
                'instructor_id' => $row['instructor_id'] ?? null,
                'duration' => $row['duration'] ?? 'Self-paced',
                'price' => $row['price'] ?? '0',
                'status' => $sourceStatus,
                'cover_image' => $bannerPath,
                'max_students' => $row['max_students'] ?? 50,
                'created_at' => $createdAt,
                'updated_at' => $createdAt,
            ]);
            $courseMap[(string) $id] = $row;
            $counts['courses'] = ($counts['courses'] ?? 0) + 1;
        }

        return $courseMap;
    }

    /**
     * @param  list<array<string, string|null>>  $modules
     * @param  array<array-key, array<string, string|null>>  $courseMap
     * @param  array<string, string>  $assetPaths
     * @param  array<string, int>  $counts
     * @return array<array-key, array{course_id: int, section_id: int, created_at: string}>
     */
    private function importSections(PDO $database, array $modules, array $courseMap, array $assetPaths, array &$counts): array
    {
        $sectionMap = [];
        foreach ($modules as $row) {
            $courseId = (string) ($row['course_id'] ?? '');
            if (! isset($courseMap[$courseId])) {
                continue;
            }
            $id = $this->integer($row['id'] ?? null, 'section id');
            $course = $courseMap[$courseId];
            $createdAt = $this->timestamp($course['created_at'] ?? null) ?? now()->toDateTimeString();
            $title = trim((string) ($row['title'] ?? '')) ?: 'Section '.$id;
            $banner = $this->assetPath($assetPaths, 'section_covers', $row['cover_image'] ?? null);
            $this->insert($database, 'course_sections', [
                'id' => $id,
                'course_id' => $this->integer($courseId, 'section course id'),
                'title' => $title,
                'slug' => (Str::slug($title) ?: 'section').'-'.$id,
                'description' => $row['description'] ?? null,
                'banner_path' => $banner,
                'sequence' => $this->integer($row['position'] ?? 0, 'section position'),
                'created_at' => $createdAt,
                'updated_at' => $createdAt,
            ]);
            $sectionMap[(string) $id] = [
                'course_id' => $this->integer($courseId, 'section course id'),
                'section_id' => $id,
                'created_at' => $createdAt,
            ];
            $counts['sections'] = ($counts['sections'] ?? 0) + 1;
        }

        return $sectionMap;
    }

    /**
     * @param  list<array<string, string|null>>  $items
     * @param  array<array-key, array{course_id: int, section_id: int, created_at: string}>  $sectionMap
     * @param  list<array<string, string|null>>  $questions
     * @param  list<array<string, string|null>>  $settings
     * @param  array<string, string>  $assetPaths
     * @param  array<string, int>  $counts
     * @return array<array-key, array<string, mixed>>
     */
    private function importLessonsAndAssessments(
        PDO $staging,
        PDO $database,
        array $items,
        array $sectionMap,
        array $questions,
        array $settings,
        array $assetPaths,
        array &$counts,
    ): array {
        $blocksByItem = $this->groupRowsBy($this->rows($staging, 'item_blocks'), 'item_id');
        foreach ($blocksByItem as &$blocks) {
            usort($blocks, fn (array $a, array $b): int => (int) ($a['position'] ?? 0) <=> (int) ($b['position'] ?? 0));
        }
        unset($blocks);

        $questionsByItem = $this->groupRowsBy($questions, 'item_id');
        foreach ($questionsByItem as &$itemQuestions) {
            usort($itemQuestions, fn (array $a, array $b): int => (int) ($a['position'] ?? 0) <=> (int) ($b['position'] ?? 0));
        }
        unset($itemQuestions);
        $settingsByItem = $this->indexRowsBy($settings, 'item_id');

        $itemMap = [];
        foreach ($items as $row) {
            $section = $sectionMap[(string) ($row['module_id'] ?? '')] ?? null;
            if ($section === null) {
                continue;
            }
            $itemId = $this->integer($row['id'] ?? null, 'item id');
            $kind = strtolower((string) ($row['kind'] ?? ''));
            $itemMap[(string) $itemId] = [
                'kind' => $kind,
                'section' => $section,
                'assessment_id' => null,
                'questions' => [],
            ];
            $this->importItemMaterials($database, $row, $blocksByItem[(string) $itemId] ?? [], $section, $assetPaths, $counts);

            if ($kind === 'quiz') {
                $mappedQuestions = $this->mapQuestions($questionsByItem[(string) $itemId] ?? []);
                $setting = $settingsByItem[(string) $itemId] ?? [];
                if ($mappedQuestions === null || $mappedQuestions === [] || ! $this->settingsSupported($setting)) {
                    $counts['quizzes_archived_unsupported'] = ($counts['quizzes_archived_unsupported'] ?? 0) + 1;

                    continue;
                }
                $title = trim((string) ($row['title'] ?? '')) ?: (string) ($setting['label'] ?? 'Quiz');
                $createdAt = $section['created_at'];
                $this->insert($database, 'assessments', [
                    'id' => $itemId,
                    'course_id' => $section['course_id'],
                    'course_section_id' => $section['section_id'],
                    'title' => mb_substr($title, 0, 190),
                    'slug' => 'legacy-quiz-'.$itemId,
                    'description' => $setting['description'] ?? null,
                    'position' => $this->integer($row['position'] ?? 0, 'quiz position'),
                    'pass_pct' => $this->integer($setting['pass_pct'] ?? 60, 'quiz pass percentage'),
                    'max_attempts' => $this->integer($setting['max_attempts'] ?? 0, 'quiz max attempts'),
                    'show_answers' => $this->boolean($setting['show_answers'] ?? true),
                    'due_at' => $this->timestamp($setting['due_at'] ?? null),
                    'block_late' => $this->boolean($setting['block_late'] ?? false),
                    'pool_size' => $this->integer($setting['pool_size'] ?? 0, 'quiz pool size'),
                    'certificate_enabled' => $this->boolean($setting['certificate_enabled'] ?? true),
                    'shuffle_questions' => $this->boolean($setting['shuffle_questions'] ?? true),
                    'shuffle_answers' => $this->boolean($setting['shuffle_answers'] ?? true),
                    'question_flow' => $setting['question_flow'] ?? 'continuous',
                    'allow_backtrack' => $this->boolean($setting['allow_backtrack'] ?? true),
                    'created_at' => $createdAt,
                    'updated_at' => $createdAt,
                ]);

                $questionMap = [];
                foreach ($mappedQuestions as $index => $question) {
                    $questionId = $this->integer($question['source']['id'] ?? null, 'question id');
                    $options = [];
                    foreach ($question['options'] as $optionIndex => $optionText) {
                        $options[] = ['key' => $this->answerKey($optionIndex), 'text' => $optionText];
                    }
                    $this->insert($database, 'assessment_questions', [
                        'id' => $questionId,
                        'assessment_id' => $itemId,
                        'position' => $this->integer($question['source']['position'] ?? $index, 'question position'),
                        'type' => 'mcq',
                        'question' => (string) $question['source']['question'],
                        'options' => json_encode($options, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE),
                        'answer_key' => $this->answerKey($question['correct_index']),
                        'points' => $this->integer($question['source']['points'] ?? 1, 'question points'),
                        'created_at' => $createdAt,
                        'updated_at' => $createdAt,
                    ]);
                    $questionMap[(string) $questionId] = $question;
                }
                $itemMap[(string) $itemId]['assessment_id'] = $itemId;
                $itemMap[(string) $itemId]['questions'] = $questionMap;
                $counts['assessments'] = ($counts['assessments'] ?? 0) + 1;

                continue;
            }

            if (! in_array($kind, ['document', 'item'], true)) {
                $counts['items_archived_unsupported'] = ($counts['items_archived_unsupported'] ?? 0) + 1;

                continue;
            }

            $content = RichContentSanitizer::sanitize((string) ($row['content'] ?? ''));
            foreach ($blocksByItem[(string) $itemId] ?? [] as $block) {
                $type = strtolower((string) ($block['type'] ?? ''));
                if (in_array($type, ['text', 'html'], true)) {
                    $content .= RichContentSanitizer::sanitize((string) ($block['content'] ?? ''));
                } elseif ($type === 'divider') {
                    $content .= '<hr>';
                }
            }
            $title = trim((string) ($row['title'] ?? '')) ?: 'Learning item '.$itemId;
            $duration = $this->integer($row['duration_minutes'] ?? 0, 'lesson duration');
            if ($duration > 65535) {
                throw new RuntimeException('A lesson duration exceeds the supported schema range.');
            }
            $this->insert($database, 'lessons', [
                'id' => $itemId,
                'course_id' => $section['course_id'],
                'course_section_id' => $section['section_id'],
                'title' => mb_substr($title, 0, 255),
                'slug' => (Str::slug($title) ?: 'lesson').'-'.$itemId,
                'summary' => trim((string) ($row['folder'] ?? '')) ?: $title,
                'content' => $content,
                'video_url' => null,
                'duration_minutes' => $duration,
                'sequence' => $this->integer($row['position'] ?? 0, 'lesson sequence'),
                'requires_completion' => true,
                'created_at' => $section['created_at'],
                'updated_at' => $section['created_at'],
            ]);
            $itemMap[(string) $itemId]['lesson_id'] = $itemId;
            $counts['lessons'] = ($counts['lessons'] ?? 0) + 1;
        }

        return $itemMap;
    }

    /**
     * @param  list<array<string, string|null>>  $questions
     * @return list<array{source: array<string, string|null>, options: list<string>, correct_index: int}>|null
     */
    private function mapQuestions(array $questions): ?array
    {
        if ($questions === []) {
            return null;
        }
        $mapped = [];
        foreach ($questions as $question) {
            if (strtolower((string) ($question['type'] ?? '')) !== 'mcq') {
                return null;
            }
            $options = json_decode((string) ($question['options'] ?? ''), true);
            $correct = json_decode((string) ($question['answer'] ?? ''), true);
            if (! is_array($options)
                || ! array_is_list($options)
                || count($options) < 2
                || count($options) > 20
            ) {
                return null;
            }
            $stringOptions = [];
            foreach ($options as $option) {
                if (! is_string($option)) {
                    return null;
                }
                $stringOptions[] = $option;
            }
            if (! is_array($correct)
                || ! array_is_list($correct)
                || count($correct) !== 1
                || ! is_int($correct[0] ?? null)
                || ! array_key_exists($correct[0], $options)
            ) {
                return null;
            }
            $mapped[] = [
                'source' => $question,
                'options' => $stringOptions,
                'correct_index' => $correct[0],
            ];
        }

        return $mapped;
    }

    /**
     * @param  array<string, string|null>  $settings
     */
    private function settingsSupported(array $settings): bool
    {
        if (strtolower((string) ($settings['question_flow'] ?? 'continuous')) !== 'continuous') {
            return false;
        }
        foreach ([
            'show_answers',
            'block_late',
            'certificate_enabled',
            'shuffle_questions',
            'shuffle_answers',
            'allow_backtrack',
        ] as $field) {
            if (! $this->isBooleanValue($settings[$field] ?? null)) {
                return false;
            }
        }
        foreach ([
            'pass_pct' => [0, 100],
            'max_attempts' => [0, 65535],
            'pool_size' => [0, 65535],
        ] as $field => [$minimum, $maximum]) {
            $value = $settings[$field] ?? null;
            if ($value === null || $value === '') {
                continue;
            }
            if (! is_numeric($value) || (int) $value < $minimum || (int) $value > $maximum || (string) (int) $value !== (string) $value) {
                return false;
            }
        }
        $dueAt = trim((string) ($settings['due_at'] ?? ''));

        return $dueAt === '' || $dueAt === '0000-00-00 00:00:00' || strtotime($dueAt) !== false;
    }

    private function isBooleanValue(mixed $value): bool
    {
        if ($value === null || is_bool($value) || is_int($value) && in_array($value, [0, 1], true)) {
            return true;
        }

        return in_array(strtolower((string) $value), ['0', '1', 'true', 'false', 'yes', 'no'], true);
    }

    /**
     * @param  array<string, string>  $assetPaths
     * @param  array{course_id: int, section_id: int, created_at: string}  $section
     * @param  array<string, int>  $counts
     * @param  array<string, string|null>  $item
     * @param  list<array<string, string|null>>  $blocks
     */
    private function importItemMaterials(
        PDO $database,
        array $item,
        array $blocks,
        array $section,
        array $assetPaths,
        array &$counts,
    ): void {
        $sources = [];
        if (trim((string) ($item['file_path'] ?? '')) !== '') {
            $sources[] = [
                'category' => 'module_item_files',
                'path' => $item['file_path'],
                'title' => $item['file_name'] ?? null,
            ];
        }
        foreach ($blocks as $block) {
            if (trim((string) ($block['file_path'] ?? '')) !== '') {
                $sources[] = [
                    'category' => 'item_block_files',
                    'path' => $block['file_path'],
                    'title' => $block['file_name'] ?? null,
                ];
            }
        }
        foreach ($sources as $source) {
            $path = $this->assetPath($assetPaths, $source['category'], $source['path']);
            if ($path === null) {
                continue;
            }
            $diskPath = $this->currentStorageRoot.DIRECTORY_SEPARATOR.'private'.DIRECTORY_SEPARATOR
                .str_replace('/', DIRECTORY_SEPARATOR, $path);
            $mimeType = mime_content_type($diskPath);
            $fileTitle = trim((string) $source['title']);
            if ($fileTitle === '') {
                $fileTitle = basename(str_replace('\\', '/', (string) $source['path']));
            }
            $this->insert($database, 'course_materials', [
                'course_id' => $section['course_id'],
                'course_section_id' => $section['section_id'],
                'uploaded_by' => $this->courseMaterialUploader,
                'title' => mb_substr($fileTitle, 0, 255),
                'path' => $path,
                'mime_type' => is_string($mimeType) ? mb_substr($mimeType, 0, 127) : 'application/octet-stream',
                'size' => filesize($diskPath) ?: 0,
                'created_at' => $section['created_at'],
                'updated_at' => $section['created_at'],
            ]);
            $counts['course_materials'] = ($counts['course_materials'] ?? 0) + 1;
        }
    }

    /**
     * @param  array<array-key, array<string, string|null>>  $userMap
     * @param  array<array-key, array<string, string|null>>  $courseMap
     * @param  array<string, int>  $counts
     * @return array<array-key, bool>
     */
    private function importEnrollments(PDO $staging, PDO $database, array $userMap, array $courseMap, array &$counts): array
    {
        $enrollmentMap = [];
        foreach ($this->rows($staging, 'enrollments') as $row) {
            $userId = (string) ($row['user_id'] ?? '');
            $courseId = (string) ($row['course_id'] ?? '');
            if (! isset($userMap[$userId], $courseMap[$courseId])) {
                $counts['enrollments_archived_unmapped'] = ($counts['enrollments_archived_unmapped'] ?? 0) + 1;

                continue;
            }
            $status = strtolower(trim((string) ($row['status'] ?? 'active')));
            if (! in_array($status, ['active', 'completed'], true)) {
                $counts['enrollments_archived_unsupported'] = ($counts['enrollments_archived_unsupported'] ?? 0) + 1;

                continue;
            }
            $progress = $this->integer($row['progress'] ?? 0, 'enrollment progress');
            if ($progress > 100) {
                throw new RuntimeException('An enrollment progress value exceeds 100 percent.');
            }
            $pair = $userId.'|'.$courseId;
            if (isset($enrollmentMap[$pair])) {
                throw new RuntimeException('The SQL dump contains duplicate user-course enrollments.');
            }
            $enrolledAt = $this->timestamp($row['enrolled_at'] ?? null)
                ?? $this->timestamp($row['date_enrolled'] ?? null)
                ?? now()->toDateTimeString();
            $this->insert($database, 'course_enrollments', [
                'id' => $this->integer($row['id'] ?? null, 'enrollment id'),
                'course_id' => $this->integer($courseId, 'enrollment course id'),
                'user_id' => $this->integer($userId, 'enrollment user id'),
                'enrolled_at' => $enrolledAt,
                'progress' => $progress,
                'status' => $status,
                'date_enrolled' => $this->timestamp($row['date_enrolled'] ?? null),
                'modality' => $row['modality'] ?? null,
                'class_id' => $row['class_id'] ?? null,
                'subject' => $row['subject'] ?? null,
                'section' => $row['section'] ?? null,
                'schedule' => $row['schedule'] ?? null,
                'created_at' => $enrolledAt,
                'updated_at' => $enrolledAt,
            ]);
            $enrollmentMap[$pair] = true;
            $counts['enrollments'] = ($counts['enrollments'] ?? 0) + 1;
        }

        return $enrollmentMap;
    }

    /**
     * @param  array<array-key, array<string, string|null>>  $userMap
     * @param  array<array-key, array<string, mixed>>  $itemMap
     * @param  array<string, int>  $counts
     * @return array<array-key, bool>
     */
    private function importAttempts(PDO $staging, PDO $database, array $userMap, array $itemMap, array &$counts): array
    {
        $attemptMap = [];
        foreach ($this->rows($staging, 'quiz_attempts') as $row) {
            $itemId = (string) ($row['item_id'] ?? '');
            $userId = (string) ($row['user_id'] ?? '');
            $item = $itemMap[$itemId] ?? null;
            if ($item === null || $item['assessment_id'] === null || ! isset($userMap[$userId])) {
                $counts['attempts_archived_unmapped'] = ($counts['attempts_archived_unmapped'] ?? 0) + 1;

                continue;
            }
            $mappedAnswers = $this->mapAttemptAnswers($row, $item['questions']);
            if ($mappedAnswers === null) {
                $counts['attempts_archived_unmappable'] = ($counts['attempts_archived_unmappable'] ?? 0) + 1;

                continue;
            }
            $score = $this->integer($row['score'] ?? null, 'attempt score');
            $total = $this->integer($row['total'] ?? null, 'attempt total');
            if ($score !== $mappedAnswers['score'] || $total !== $mappedAnswers['total']) {
                $counts['attempts_archived_score_mismatch'] = ($counts['attempts_archived_score_mismatch'] ?? 0) + 1;

                continue;
            }
            $percentage = is_numeric($row['pct'] ?? null) ? (float) $row['pct'] : -1;
            $expectedPercentage = $total > 0 ? round($score * 100 / $total, 2) : 0;
            if (
                $percentage < 0
                || $percentage > 100
                || abs($percentage - $expectedPercentage) >= 0.005
            ) {
                $counts['attempts_archived_percentage_mismatch'] = ($counts['attempts_archived_percentage_mismatch'] ?? 0) + 1;

                continue;
            }
            $submittedAt = $this->timestamp($row['submitted_at'] ?? null);
            if ($submittedAt === null) {
                $counts['attempts_archived_unmappable'] = ($counts['attempts_archived_unmappable'] ?? 0) + 1;

                continue;
            }
            $attemptId = $this->integer($row['id'] ?? null, 'attempt id');
            $this->insert($database, 'assessment_attempts', [
                'id' => $attemptId,
                'assessment_id' => $item['assessment_id'],
                'user_id' => $this->integer($userId, 'attempt user id'),
                'score' => $score,
                'total' => $total,
                'pct' => $percentage,
                'passed' => $this->boolean($row['passed'] ?? false),
                'answers' => json_encode($mappedAnswers['answers'], JSON_THROW_ON_ERROR),
                'submitted_at' => $submittedAt,
                'is_late' => $this->boolean($row['is_late'] ?? false),
                'created_at' => $submittedAt,
                'updated_at' => $submittedAt,
            ]);
            $attemptMap[(string) $attemptId] = true;
            $counts['assessment_attempts'] = ($counts['assessment_attempts'] ?? 0) + 1;
        }

        return $attemptMap;
    }

    /**
     * @param  array<string, string|null>  $row
     * @param  array<array-key, array{source: array<string, string|null>, options: list<string>, correct_index: int}>  $itemQuestions
     * @return array{answers: array<string, string>, score: int, total: int}|null
     */
    private function mapAttemptAnswers(array $row, array $itemQuestions): ?array
    {
        $answers = json_decode((string) ($row['answers'] ?? ''), true);
        if (! is_array($answers) || array_is_list($answers) || count($answers) !== count($itemQuestions)) {
            return null;
        }

        $mapped = [];
        $score = 0;
        $total = 0;
        foreach ($itemQuestions as $questionId => $question) {
            if (! array_key_exists((string) $questionId, $answers)) {
                return null;
            }
            $value = $answers[(string) $questionId];
            if (is_array($value)) {
                if (count($value) !== 1) {
                    return null;
                }
                $value = array_values($value)[0];
            }

            $optionIndex = null;
            if (is_int($value) || (is_string($value) && preg_match('/^\d+$/', $value) === 1)) {
                $candidate = (int) $value;
                if (array_key_exists($candidate, $question['options'])) {
                    $optionIndex = $candidate;
                }
            } elseif (is_string($value)) {
                $candidate = array_search($value, $question['options'], true);
                if (is_int($candidate)) {
                    $optionIndex = $candidate;
                }
            }
            if (! is_int($optionIndex)) {
                return null;
            }

            $points = $this->integer($question['source']['points'] ?? 1, 'question points');
            $total += $points;
            if ($optionIndex === $question['correct_index']) {
                $score += $points;
            }
            $mapped[(string) $questionId] = $this->answerKey($optionIndex);
        }

        return ['answers' => $mapped, 'score' => $score, 'total' => $total];
    }

    /**
     * @param  array<array-key, array<string, string|null>>  $userMap
     * @param  array<string, array<string, mixed>>  $itemMap
     * @param  array<string, int>  $counts
     */
    private function importProgress(PDO $staging, PDO $database, array $userMap, array $itemMap, array &$counts): void
    {
        $timers = [];
        foreach ($this->rows($staging, 'item_timers') as $timer) {
            $timers[(string) ($timer['user_id'] ?? '').'|'.(string) ($timer['item_id'] ?? '')] = $timer;
        }
        foreach ($this->rows($staging, 'item_completions') as $completion) {
            $key = (string) ($completion['user_id'] ?? '').'|'.(string) ($completion['item_id'] ?? '');
            $timer = $timers[$key] ?? [];
            $this->saveProgress($database, $key, $completion, $timer, $userMap, $itemMap, $counts);
            unset($timers[$key]);
        }
        foreach ($timers as $key => $timer) {
            $this->saveProgress($database, $key, [], $timer, $userMap, $itemMap, $counts);
        }
    }

    /**
     * @param  array<string, string|null>  $completion
     * @param  array<string, string|null>  $timer
     * @param  array<array-key, array<string, string|null>>  $userMap
     * @param  array<string, array<string, mixed>>  $itemMap
     * @param  array<string, int>  $counts
     */
    private function saveProgress(
        PDO $database,
        string $key,
        array $completion,
        array $timer,
        array $userMap,
        array $itemMap,
        array &$counts,
    ): void {
        [$userId, $itemId] = explode('|', $key, 2);
        $item = $itemMap[$itemId] ?? null;
        if (! isset($userMap[$userId], $item['lesson_id'])) {
            $counts['progress_archived_unmapped'] = ($counts['progress_archived_unmapped'] ?? 0) + 1;

            return;
        }
        $startedAt = $this->timestamp($timer['started_at'] ?? null);
        $completedAt = $this->timestamp($completion['completed_at'] ?? null);
        $date = $completedAt ?? $startedAt ?? now()->toDateTimeString();
        $this->insert($database, 'lesson_progress', [
            'user_id' => $this->integer($userId, 'progress user id'),
            'lesson_id' => $item['lesson_id'],
            'started_at' => $startedAt,
            'completed_at' => $completedAt,
            'elapsed_seconds' => $this->integer($timer['elapsed_seconds'] ?? 0, 'elapsed seconds'),
            'timer_active' => false,
            'timer_last_active_at' => null,
            'created_at' => $date,
            'updated_at' => $date,
        ]);
        $counts['lesson_progress'] = ($counts['lesson_progress'] ?? 0) + 1;
    }

    /**
     * @param  array<string, array<string, mixed>>  $userMap
     * @param  array<string, array<string, mixed>>  $itemMap
     * @param  array<string, bool>  $attemptMap
     * @param  array<string, int>  $counts
     */
    private function importCertificates(
        PDO $staging,
        PDO $database,
        array $userMap,
        array $itemMap,
        array $attemptMap,
        array &$counts,
    ): void {
        $certificates = iterator_to_array($this->rows($staging, 'quiz_certificates'), false);
        $pairCounts = [];
        foreach ($certificates as $row) {
            $key = (string) ($row['item_id'] ?? '').'|'.(string) ($row['user_id'] ?? '');
            $pairCounts[$key] = ($pairCounts[$key] ?? 0) + 1;
        }
        foreach ($certificates as $row) {
            $itemId = (string) ($row['item_id'] ?? '');
            $userId = (string) ($row['user_id'] ?? '');
            $item = $itemMap[$itemId] ?? null;
            if ($item === null || $item['assessment_id'] === null || ! isset($userMap[$userId])) {
                $counts['certificates_archived_unmapped'] = ($counts['certificates_archived_unmapped'] ?? 0) + 1;

                continue;
            }
            if (($pairCounts[$itemId.'|'.$userId] ?? 0) !== 1) {
                $counts['certificates_archived_duplicate_pair'] = ($counts['certificates_archived_duplicate_pair'] ?? 0) + 1;

                continue;
            }
            $attemptId = (string) ($row['attempt_id'] ?? '');
            $issuedAt = $this->timestamp($row['issued_at'] ?? null)
                ?? $this->timestamp($row['created_at'] ?? null)
                ?? now()->toDateTimeString();
            $this->insert($database, 'assessment_certificates', [
                'id' => $this->integer($row['id'] ?? null, 'certificate id'),
                'assessment_id' => $item['assessment_id'],
                'user_id' => $this->integer($userId, 'certificate user id'),
                'attempt_id' => isset($attemptMap[$attemptId]) ? $this->integer($attemptId, 'certificate attempt id') : null,
                'certificate_code' => (string) Str::uuid(),
                'status' => mb_substr((string) ($row['status'] ?? 'issued'), 0, 20),
                'issued_at' => $issuedAt,
                'created_at' => $issuedAt,
                'updated_at' => $issuedAt,
            ]);
            $counts['assessment_certificates'] = ($counts['assessment_certificates'] ?? 0) + 1;
        }
    }

    /**
     * @param  array<string, array<string, mixed>>  $userMap
     * @param  array<string, int>  $counts
     */
    private function importAnnouncementsAndMessages(PDO $staging, PDO $database, array $userMap, array &$counts): void
    {
        foreach ($this->rows($staging, 'announcements') as $row) {
            $createdAt = $this->timestamp($row['created_at'] ?? null) ?? now()->toDateTimeString();
            $authorId = (string) ($row['author_id'] ?? '');
            $this->insert($database, 'app_announcements', [
                'id' => $this->integer($row['id'] ?? null, 'announcement id'),
                'author_id' => isset($userMap[$authorId]) ? $this->integer($authorId, 'announcement author id') : null,
                'title' => mb_substr((string) ($row['title'] ?? ''), 0, 200),
                'body' => RichContentSanitizer::sanitize((string) ($row['body'] ?? '')),
                'published_at' => $createdAt,
                'created_at' => $createdAt,
                'updated_at' => $createdAt,
            ]);
            $counts['announcements'] = ($counts['announcements'] ?? 0) + 1;
        }

        foreach ($this->rows($staging, 'messages') as $row) {
            $sender = (string) ($row['sender_id'] ?? '');
            $recipient = (string) ($row['recipient_id'] ?? '');
            if (! isset($userMap[$sender], $userMap[$recipient])) {
                $counts['messages_archived_unmapped'] = ($counts['messages_archived_unmapped'] ?? 0) + 1;

                continue;
            }
            $createdAt = $this->timestamp($row['created_at'] ?? null) ?? now()->toDateTimeString();
            $this->insert($database, 'direct_messages', [
                'id' => $this->integer($row['id'] ?? null, 'message id'),
                'sender_id' => $this->integer($sender, 'message sender id'),
                'recipient_id' => $this->integer($recipient, 'message recipient id'),
                'body' => (string) ($row['body'] ?? ''),
                'read_at' => $this->timestamp($row['read_at'] ?? null),
                'created_at' => $createdAt,
                'updated_at' => $createdAt,
            ]);
            $counts['direct_messages'] = ($counts['direct_messages'] ?? 0) + 1;
        }
    }

    /**
     * @param  array<string, int>  $counts
     */
    private function archiveLegacyRows(PDO $staging, PDO $database, array &$counts): void
    {
        foreach (self::ARCHIVE_TABLES as $table) {
            foreach ($this->rows($staging, $table) as $row) {
                $this->insert($database, $table, $row);
                $counts['archived_'.$table] = ($counts['archived_'.$table] ?? 0) + 1;
            }
        }
    }

    /**
     * @return Generator<array<string, string|null>>
     */
    private function rows(PDO $staging, string $table): Generator
    {
        $query = $this->prepareStatement($staging, 'SELECT row_json FROM legacy_rows WHERE table_name = :table ORDER BY rowid');
        $query->execute(['table' => $table]);
        while (($json = $query->fetchColumn()) !== false) {
            $row = json_decode((string) $json, true, flags: JSON_THROW_ON_ERROR);
            if (! is_array($row)) {
                throw new RuntimeException('The in-memory SQL dump staging data is invalid.');
            }

            yield $row;
        }
    }

    /**
     * @param  list<array<string, string|null>>  $modules
     * @param  list<array<string, string|null>>  $items
     * @return array<array-key, int>
     */
    private function courseDurations(array $modules, array $items): array
    {
        $moduleCourseIds = [];
        foreach ($modules as $module) {
            $moduleCourseIds[(string) ($module['id'] ?? '')] = (string) ($module['course_id'] ?? '');
        }

        $durations = [];
        foreach ($items as $item) {
            $courseId = $moduleCourseIds[(string) ($item['module_id'] ?? '')] ?? null;
            if ($courseId !== null) {
                $current = $durations[$courseId] ?? 0;
                $additional = max(0, (int) ($item['duration_minutes'] ?? 0));
                $durations[$courseId] = $additional > 65536 - $current
                    ? 65536
                    : $current + $additional;
            }
        }

        return $durations;
    }

    /**
     * @param  iterable<array<string, string|null>>  $rows
     * @return array<array-key, list<array<string, string|null>>>
     */
    private function groupRowsBy(iterable $rows, string $key): array
    {
        $groups = [];
        foreach ($rows as $row) {
            $groups[(string) ($row[$key] ?? '')][] = $row;
        }

        return $groups;
    }

    /**
     * @param  iterable<array<string, string|null>>  $rows
     * @return array<array-key, array<string, string|null>>
     */
    private function indexRowsBy(iterable $rows, string $key): array
    {
        $indexed = [];
        foreach ($rows as $row) {
            $indexed[(string) ($row[$key] ?? '')] = $row;
        }

        return $indexed;
    }

    private function answerKey(int $index): string
    {
        if ($index < 0 || $index > 25) {
            throw new RuntimeException('An assessment answer index is outside the supported range.');
        }

        return chr(65 + $index);
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function insert(PDO $database, string $table, array $values): void
    {
        if (! preg_match('/^[a-z_]+$/', $table)) {
            throw new RuntimeException('An invalid target table was encountered.');
        }
        $columns = array_keys($values);
        foreach ($columns as $column) {
            if (! preg_match('/^[a-z][a-z0-9_]*$/i', $column)) {
                throw new RuntimeException("An invalid target column was encountered in {$table}.");
            }
        }
        $missing = array_values(array_diff($columns, $this->tableColumns($database, $table)));
        if ($missing !== []) {
            throw new RuntimeException("The SQLite clone is missing required columns in {$table}.");
        }

        $parameters = [];
        foreach ($columns as $index => $column) {
            $parameters[] = ':value'.$index;
        }
        $sql = 'INSERT INTO "'.$table.'" ("'.implode('", "', $columns).'") VALUES ('.implode(', ', $parameters).')';
        $statement = $this->prepareStatement($database, $sql);
        foreach (array_values($values) as $index => $value) {
            $statement->bindValue(':value'.$index, $value);
        }
        $statement->execute();
    }

    private function queryStatement(PDO $database, string $sql): PDOStatement
    {
        $statement = $database->query($sql);
        if ($statement === false) {
            throw new RuntimeException('A database query could not be prepared.');
        }

        return $statement;
    }

    private function prepareStatement(PDO $database, string $sql): PDOStatement
    {
        $statement = $database->prepare($sql);
        if ($statement === false) {
            throw new RuntimeException('A database statement could not be prepared.');
        }

        return $statement;
    }

    /**
     * @param  array<string, string>  $assetPaths
     */
    private function assetPath(array $assetPaths, string $category, ?string $sourcePath): ?string
    {
        $sourcePath = trim((string) $sourcePath);
        if ($sourcePath === '') {
            return null;
        }
        $key = $category.'|'.str_replace('\\', '/', $sourcePath);
        if (! isset($assetPaths[$key])) {
            throw new RuntimeException('A referenced media asset was not included in the validated copy plan.');
        }

        return $assetPaths[$key];
    }

    private function integer(mixed $value, string $field): int
    {
        if (! is_numeric($value) || (string) (int) $value !== (string) $value || (int) $value < 0) {
            throw new RuntimeException("The SQL dump contains an invalid {$field}.");
        }

        return (int) $value;
    }

    private function boolean(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }
        if ($value === null) {
            return false;
        }
        if (is_int($value) && in_array($value, [0, 1], true) || is_string($value) && preg_match('/^[01]$/', $value) === 1) {
            return (int) $value === 1;
        }

        $normalized = strtolower((string) $value);
        if (in_array($normalized, ['true', 'yes'], true)) {
            return true;
        }
        if (in_array($normalized, ['false', 'no'], true)) {
            return false;
        }

        throw new RuntimeException('The SQL dump contains an invalid boolean value.');
    }

    private function timestamp(mixed $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '' || $value === '0000-00-00 00:00:00') {
            return null;
        }
        $timestamp = strtotime($value);
        if ($timestamp === false) {
            throw new RuntimeException('The SQL dump contains an invalid timestamp.');
        }

        return date('Y-m-d H:i:s', $timestamp);
    }
}
