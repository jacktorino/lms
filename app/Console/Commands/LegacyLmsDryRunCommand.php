<?php

namespace App\Console\Commands;

use App\Support\LegacySqlDumpReader;
use Illuminate\Console\Command;
use PDO;
use RuntimeException;

class LegacyLmsDryRunCommand extends Command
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

    private const REDACTED_SOURCE_COLUMNS = [
        'announcements' => ['body'],
        'graph_mailbox_connection' => ['access_token', 'refresh_token'],
        'item_blocks' => ['content'],
        'messages' => ['body'],
        'module_items' => ['content'],
        'quiz_attempts' => ['answers'],
        'quiz_questions' => ['answer', 'options'],
        'users' => ['password_hash'],
    ];

    protected $signature = 'legacy:dry-run
        {dump : Path to the legacy SQL dump}
        {--clone-db= : Path to an isolated SQLite clone of the Laravel database}
        {--assets= : Optional root directory containing legacy media files}
        {--confirm-isolated-clone : Confirm the SQLite file is an isolated local clone}';

    protected $description = 'Validate a legacy LMS dump against an isolated SQLite clone without writing data';

    /**
     * @var array<string, array{table: string, column: string, parent: string}>
     */
    private array $referenceSpecs = [
        'announcements.author_id' => ['table' => 'announcements', 'column' => 'author_id', 'parent' => 'users'],
        'course_modules.course_id' => ['table' => 'course_modules', 'column' => 'course_id', 'parent' => 'courses'],
        'course_teachers.course_id' => ['table' => 'course_teachers', 'column' => 'course_id', 'parent' => 'courses'],
        'course_teachers.teacher_id' => ['table' => 'course_teachers', 'column' => 'teacher_id', 'parent' => 'users'],
        'enrollments.user_id' => ['table' => 'enrollments', 'column' => 'user_id', 'parent' => 'users'],
        'enrollments.course_id' => ['table' => 'enrollments', 'column' => 'course_id', 'parent' => 'courses'],
        'item_blocks.item_id' => ['table' => 'item_blocks', 'column' => 'item_id', 'parent' => 'module_items'],
        'item_completions.user_id' => ['table' => 'item_completions', 'column' => 'user_id', 'parent' => 'users'],
        'item_completions.item_id' => ['table' => 'item_completions', 'column' => 'item_id', 'parent' => 'module_items'],
        'item_timers.user_id' => ['table' => 'item_timers', 'column' => 'user_id', 'parent' => 'users'],
        'item_timers.item_id' => ['table' => 'item_timers', 'column' => 'item_id', 'parent' => 'module_items'],
        'messages.sender_id' => ['table' => 'messages', 'column' => 'sender_id', 'parent' => 'users'],
        'messages.recipient_id' => ['table' => 'messages', 'column' => 'recipient_id', 'parent' => 'users'],
        'module_items.module_id' => ['table' => 'module_items', 'column' => 'module_id', 'parent' => 'course_modules'],
        'quiz_attempts.user_id' => ['table' => 'quiz_attempts', 'column' => 'user_id', 'parent' => 'users'],
        'quiz_attempts.item_id' => ['table' => 'quiz_attempts', 'column' => 'item_id', 'parent' => 'module_items'],
        'quiz_certificates.user_id' => ['table' => 'quiz_certificates', 'column' => 'user_id', 'parent' => 'users'],
        'quiz_certificates.item_id' => ['table' => 'quiz_certificates', 'column' => 'item_id', 'parent' => 'module_items'],
        'quiz_certificates.attempt_id' => ['table' => 'quiz_certificates', 'column' => 'attempt_id', 'parent' => 'quiz_attempts'],
        'quiz_questions.item_id' => ['table' => 'quiz_questions', 'column' => 'item_id', 'parent' => 'module_items'],
        'quiz_settings.item_id' => ['table' => 'quiz_settings', 'column' => 'item_id', 'parent' => 'module_items'],
    ];

    public function __construct(private readonly LegacySqlDumpReader $reader)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        if (! app()->environment('local')) {
            $this->error('This command is limited to the local environment.');

            return self::FAILURE;
        }
        if (! $this->option('confirm-isolated-clone')) {
            $this->error('Pass --confirm-isolated-clone after verifying the target is an isolated local clone.');

            return self::FAILURE;
        }

        $dumpPath = realpath($this->argument('dump'));
        $clonePath = realpath((string) $this->option('clone-db'));
        if ($dumpPath === false || ! is_file($dumpPath)) {
            $this->error('The SQL dump file was not found.');

            return self::FAILURE;
        }
        if ($clonePath === false || ! is_file($clonePath) || $dumpPath === $clonePath) {
            $this->error('Provide an existing SQLite clone file separate from the SQL dump.');

            return self::FAILURE;
        }

        $assetRoot = null;
        if ($this->option('assets') !== null) {
            $assetRoot = realpath((string) $this->option('assets'));
            if ($assetRoot === false || ! is_dir($assetRoot)) {
                $this->error('The optional media root must be an existing directory.');

                return self::FAILURE;
            }
        }

        $database = new PDO(
            'sqlite:'.$clonePath,
            options: [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::SQLITE_ATTR_OPEN_FLAGS => PDO::SQLITE_OPEN_READONLY,
            ],
        );
        $this->assertCloneSchema($database);

        $report = $this->inspectDump($dumpPath, $database, $assetRoot);
        $this->line(json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

        return self::SUCCESS;
    }

    /**
     * @return array<string, mixed>
     */
    private function inspectDump(string $path, PDO $database, ?string $assetRoot): array
    {
        $tableCounts = array_fill_keys($this->reader->tableNames($path), 0);
        $sourceIds = [];
        $sourceUsers = [];
        $sourceCourseIds = [];
        $references = [];
        $assetReferences = [];
        $sourceEmails = [];
        $sourceStudentNumbers = [];
        $duplicateSourceIds = [];
        $duplicateSourceEmails = 0;
        $duplicateSourceStudentNumbers = 0;
        $sourceUserRoles = [];
        $excludedSourceUserIds = [];
        $excludedSourceUsersByRole = [];
        $unsupportedSourceRoles = [];

        foreach ($this->reader->rows($path, self::REDACTED_SOURCE_COLUMNS) as $record) {
            $table = $record['table'];
            $row = $record['row'];
            $tableCounts[$table] = ($tableCounts[$table] ?? 0) + 1;

            if (isset($row['id']) && $row['id'] !== '') {
                $id = (string) $row['id'];
                if (isset($sourceIds[$table][$id])) {
                    $duplicateSourceIds[$table] = ($duplicateSourceIds[$table] ?? 0) + 1;
                }
                $sourceIds[$table][$id] = true;
                if ($table === 'courses') {
                    $sourceCourseIds[] = $id;
                }
            }

            if ($table === 'users') {
                $role = strtolower((string) ($row['role'] ?? ''));
                $sourceUserRoles[$role] = ($sourceUserRoles[$role] ?? 0) + 1;
                if (in_array($role, ['teacher', 'course_designer'], true)) {
                    if (isset($row['id'])) {
                        $excludedSourceUserIds[(string) $row['id']] = true;
                    }
                    $excludedSourceUsersByRole[$role] = ($excludedSourceUsersByRole[$role] ?? 0) + 1;
                    $this->addAssetReference($assetReferences, 'user_avatars', $row['avatar'] ?? null);

                    continue;
                }
                if (! in_array($role, ['admin', 'student'], true)) {
                    $unsupportedSourceRoles[$role === '' ? '(empty)' : $role] =
                        ($unsupportedSourceRoles[$role === '' ? '(empty)' : $role] ?? 0) + 1;
                    $this->addAssetReference($assetReferences, 'user_avatars', $row['avatar'] ?? null);

                    continue;
                }

                $email = $this->normalize($row['email'] ?? null);
                $studentNumber = $this->normalize($row['student_no'] ?? null);
                if ($email !== null) {
                    if (isset($sourceEmails[$email])) {
                        $duplicateSourceEmails++;
                    }
                    $sourceEmails[$email] = true;
                }
                if ($studentNumber !== null) {
                    if (isset($sourceStudentNumbers[$studentNumber])) {
                        $duplicateSourceStudentNumbers++;
                    }
                    $sourceStudentNumbers[$studentNumber] = true;
                }
                $sourceUsers[] = [
                    'id' => isset($row['id']) ? (string) $row['id'] : null,
                    'email' => $email,
                    'student_no' => $studentNumber,
                ];
                $this->addAssetReference($assetReferences, 'user_avatars', $row['avatar'] ?? null);
            } elseif ($table === 'courses') {
                $cover = $row['cover_image'] ?? null;
                $this->addAssetReference($assetReferences, 'course_covers', $cover ?: ($row['banner_path'] ?? null));
            } elseif ($table === 'module_items') {
                $this->addAssetReference($assetReferences, 'module_item_files', $row['file_path'] ?? null);
            } elseif ($table === 'item_blocks') {
                $this->addAssetReference($assetReferences, 'item_block_files', $row['file_path'] ?? null);
            }

            foreach ($this->referenceSpecs as $key => $spec) {
                if ($spec['table'] === $table && isset($row[$spec['column']]) && $row[$spec['column']] !== '') {
                    $references[$key][] = (string) $row[$spec['column']];
                }
            }
        }

        $missingSourceTables = array_values(array_diff(self::SOURCE_TABLES, array_keys($tableCounts)));
        $targetUsers = $database->query('SELECT id, email, student_no FROM users')->fetchAll(PDO::FETCH_ASSOC);
        $targetUserIds = [];
        $targetEmails = [];
        $targetStudentNumbers = [];
        foreach ($targetUsers as $targetUser) {
            $targetUserIds[(string) $targetUser['id']] = true;
            $email = $this->normalize($targetUser['email'] ?? null);
            $studentNumber = $this->normalize($targetUser['student_no'] ?? null);
            if ($email !== null) {
                $targetEmails[$email] = true;
            }
            if ($studentNumber !== null) {
                $targetStudentNumbers[$studentNumber] = true;
            }
        }
        $targetCourseIds = array_fill_keys(
            array_map('strval', $database->query('SELECT id FROM courses')->fetchAll(PDO::FETCH_COLUMN)),
            true,
        );

        $userIdConflicts = 0;
        $emailConflicts = 0;
        $studentNumberConflicts = 0;
        foreach ($sourceUsers as $sourceUser) {
            if ($sourceUser['id'] !== null && isset($targetUserIds[$sourceUser['id']])) {
                $userIdConflicts++;
            }
            if ($sourceUser['email'] !== null && isset($targetEmails[$sourceUser['email']])) {
                $emailConflicts++;
            }
            if ($sourceUser['student_no'] !== null && isset($targetStudentNumbers[$sourceUser['student_no']])) {
                $studentNumberConflicts++;
            }
        }

        $courseIdConflicts = 0;
        foreach ($sourceCourseIds as $courseId) {
            if (isset($targetCourseIds[$courseId])) {
                $courseIdConflicts++;
            }
        }

        $orphanReferences = [];
        foreach ($this->referenceSpecs as $key => $spec) {
            $parentIds = $sourceIds[$spec['parent']] ?? [];
            $orphans = 0;
            foreach ($references[$key] ?? [] as $reference) {
                if (! isset($parentIds[$reference])) {
                    $orphans++;
                }
            }
            if ($orphans > 0) {
                $orphanReferences[$key] = $orphans;
            }
        }
        $referencesToExcludedUsers = [];
        foreach ($this->referenceSpecs as $key => $spec) {
            if ($spec['parent'] !== 'users') {
                continue;
            }
            $excludedReferences = 0;
            foreach ($references[$key] ?? [] as $reference) {
                if (isset($excludedSourceUserIds[$reference])) {
                    $excludedReferences++;
                }
            }
            if ($excludedReferences > 0) {
                $referencesToExcludedUsers[$key] = $excludedReferences;
            }
        }

        return [
            'mode' => 'read-only dry run; no source or target rows written',
            'source_tables_missing' => $missingSourceTables,
            'source_rows' => $tableCounts,
            'source_user_roles' => $sourceUserRoles,
            'excluded_source_users_by_role' => $excludedSourceUsersByRole,
            'unsupported_source_roles' => $unsupportedSourceRoles,
            'references_to_excluded_users' => $referencesToExcludedUsers,
            'conflicts_with_clone' => [
                'user_ids' => $userIdConflicts,
                'course_ids' => $courseIdConflicts,
                'normalized_emails' => $emailConflicts,
                'student_numbers' => $studentNumberConflicts,
            ],
            'duplicate_source_values' => [
                'ids_by_table' => $duplicateSourceIds,
                'normalized_emails' => $duplicateSourceEmails,
                'student_numbers' => $duplicateSourceStudentNumbers,
            ],
            'orphan_relationships' => $orphanReferences,
            'relationships_checked' => count($this->referenceSpecs),
            'assets' => $this->inspectAssets($assetReferences, $assetRoot),
        ];
    }

    private function assertCloneSchema(PDO $database): void
    {
        $tables = array_flip($database->query(
            "SELECT name FROM sqlite_master WHERE type = 'table'",
        )->fetchAll(PDO::FETCH_COLUMN));
        if (! isset($tables['users'], $tables['courses'])) {
            throw new RuntimeException('The read-only SQLite clone must contain users and courses tables.');
        }

        $userColumns = array_column(
            $database->query("PRAGMA table_info('users')")->fetchAll(PDO::FETCH_ASSOC),
            'name',
        );
        $courseColumns = array_column(
            $database->query("PRAGMA table_info('courses')")->fetchAll(PDO::FETCH_ASSOC),
            'name',
        );
        foreach (['id', 'email', 'student_no'] as $requiredColumn) {
            if (! in_array($requiredColumn, $userColumns, true)) {
                throw new RuntimeException("The read-only clone is missing users.{$requiredColumn}.");
            }
        }
        if (! in_array('id', $courseColumns, true)) {
            throw new RuntimeException('The read-only clone is missing courses.id.');
        }
    }

    /**
     * @param  list<array{category: string, path: string}>  $references
     * @return array<string, mixed>
     */
    private function inspectAssets(array $references, ?string $assetRoot): array
    {
        if ($assetRoot === null) {
            return [
                'checked' => false,
                'references' => count($references),
                'missing_by_category' => [],
                'unsafe_paths' => 0,
                'external_paths' => 0,
            ];
        }

        $missing = [];
        $unsafe = 0;
        $external = 0;
        $root = rtrim($assetRoot, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR;
        foreach ($references as $reference) {
            $path = str_replace('\\', '/', trim($reference['path']));
            if (preg_match('/^[A-Za-z][A-Za-z0-9+.-]*:\/\//', $path)) {
                $external++;

                continue;
            }
            if (
                str_starts_with($path, '/')
                || preg_match('/^[A-Za-z]:/', $path)
                || in_array('..', explode('/', $path), true)
            ) {
                $unsafe++;

                continue;
            }

            $candidate = realpath($assetRoot.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $path));
            if (
                $candidate === false
                || ! is_file($candidate)
            ) {
                $missing[$reference['category']] = ($missing[$reference['category']] ?? 0) + 1;

                continue;
            }
            if (! str_starts_with(strtolower($candidate), strtolower($root))) {
                $unsafe++;
            }
        }

        return [
            'checked' => true,
            'references' => count($references),
            'missing_by_category' => $missing,
            'unsafe_paths' => $unsafe,
            'external_paths' => $external,
        ];
    }

    /**
     * @param  list<array{category: string, path: string}>  $references
     */
    private function addAssetReference(array &$references, string $category, ?string $path): void
    {
        if ($path !== null && trim($path) !== '') {
            $references[] = ['category' => $category, 'path' => $path];
        }
    }

    private function normalize(?string $value): ?string
    {
        $normalized = mb_strtolower(trim((string) $value));

        return $normalized === '' ? null : $normalized;
    }
}
