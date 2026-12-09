<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use PDO;
use PDOStatement;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

class LegacyLmsImportCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_imports_supported_records_and_archives_unsupported_content_on_a_clone(): void
    {
        $root = $this->temporaryDirectory();
        $dumpPath = $root.DIRECTORY_SEPARATOR.'legacy.sql';
        $clonePath = $root.DIRECTORY_SEPARATOR.'clone.sqlite';
        $backupPath = $root.DIRECTORY_SEPARATOR.'clone-backup.sqlite';
        $assetRoot = $root.DIRECTORY_SEPARATOR.'assets';
        $storageRoot = $root.DIRECTORY_SEPARATOR.'storage';
        mkdir($assetRoot.DIRECTORY_SEPARATOR.'docs', 0750, true);
        mkdir($storageRoot, 0750, true);
        file_put_contents($assetRoot.DIRECTORY_SEPARATOR.'docs'.DIRECTORY_SEPARATOR.'lesson.txt', 'lesson attachment');
        file_put_contents($dumpPath, $this->fixtureDump());
        $clone = $this->createClone($clonePath);
        $clone = null;
        $configuredUsers = DB::table('users')->count();
        $this->app->detectEnvironment(static fn (): string => 'local');

        try {
            $exitCode = Artisan::call('legacy:import', [
                'dump' => $dumpPath,
                '--clone-db' => $clonePath,
                '--assets' => $assetRoot,
                '--storage-root' => $storageRoot,
                '--backup' => $backupPath,
                '--confirm-isolated-clone' => true,
                '--commit' => true,
            ]);
            $output = Artisan::output();
            self::assertSame(0, $exitCode, $output);
            $report = json_decode($output, true, flags: JSON_THROW_ON_ERROR);

            self::assertTrue($report['committed']);
            self::assertTrue($report['can_import']);
            self::assertSame(2, $report['imported']['users']);
            self::assertSame(1, $report['imported']['lessons']);
            self::assertSame(1, $report['imported']['assessments']);
            self::assertSame(1, $report['imported']['assessment_attempts']);
            self::assertSame(1, $report['imported']['attempts_archived_percentage_mismatch']);
            self::assertSame(1, $report['imported']['quizzes_archived_unsupported']);
            self::assertSame(2, $report['imported']['archived_quiz_questions']);
            self::assertSame($configuredUsers, DB::table('users')->count());
            self::assertFileExists($backupPath);

            $clone = new PDO('sqlite:'.$clonePath, options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            self::assertSame(2, (int) $this->pdoStatement($clone, 'SELECT COUNT(*) FROM users')->fetchColumn());
            self::assertSame(1, (int) $this->pdoStatement($clone, 'SELECT COUNT(*) FROM course_enrollments WHERE progress = 35 AND status = "active"')->fetchColumn());
            self::assertSame(1, (int) $this->pdoStatement($clone, 'SELECT COUNT(*) FROM lesson_progress WHERE elapsed_seconds = 90 AND completed_at IS NOT NULL')->fetchColumn());
            self::assertSame(1, (int) $this->pdoStatement($clone, 'SELECT COUNT(*) FROM assessment_attempts WHERE score = 5 AND total = 5')->fetchColumn());
            self::assertSame(2, (int) $this->pdoStatement($clone, 'SELECT COUNT(*) FROM quiz_attempts')->fetchColumn());
            self::assertSame(1, (int) $this->pdoStatement($clone, 'SELECT COUNT(*) FROM direct_messages WHERE read_at IS NOT NULL')->fetchColumn());
            self::assertSame(1, (int) $this->pdoStatement($clone, 'SELECT COUNT(*) FROM assessments')->fetchColumn());
            self::assertSame(1, (int) $this->pdoStatement($clone, 'SELECT COUNT(*) FROM assessment_questions')->fetchColumn());
            self::assertSame(3, (int) $this->pdoStatement($clone, 'SELECT COUNT(*) FROM module_items')->fetchColumn());
            self::assertSame(1, (int) $this->pdoStatement($clone, 'SELECT COUNT(*) FROM legacy_import_runs')->fetchColumn());

            $lesson = $this->pdoStatement($clone, 'SELECT content FROM lessons WHERE id = 10')->fetchColumn();
            self::assertStringContainsString('block text', (string) $lesson);
            self::assertStringNotContainsString('<script>', (string) $lesson);
            $materialPath = (string) $this->pdoStatement($clone, 'SELECT path FROM course_materials')->fetchColumn();
            self::assertFileExists($storageRoot.DIRECTORY_SEPARATOR.'private'.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $materialPath));
        } finally {
            $clone = null;
            $this->removeDirectory($root);
        }
    }

    public function test_preflight_refuses_nonempty_clones_and_missing_assets_without_writing(): void
    {
        $root = $this->temporaryDirectory();
        $dumpPath = $root.DIRECTORY_SEPARATOR.'legacy.sql';
        $clonePath = $root.DIRECTORY_SEPARATOR.'clone.sqlite';
        $assetRoot = $root.DIRECTORY_SEPARATOR.'assets';
        $storageRoot = $root.DIRECTORY_SEPARATOR.'storage';
        mkdir($assetRoot, 0750, true);
        mkdir($storageRoot, 0750, true);
        file_put_contents($dumpPath, $this->fixtureDump());
        $clone = $this->createClone($clonePath);
        $clone->exec("INSERT INTO users (id, name, email, password, role, created_at, updated_at) VALUES (9, 'Existing', 'existing@example.test', 'hash', 'admin', CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)");
        $clone = null;
        $this->app->detectEnvironment(static fn (): string => 'local');

        try {
            $exitCode = Artisan::call('legacy:import', [
                'dump' => $dumpPath,
                '--clone-db' => $clonePath,
                '--assets' => $assetRoot,
                '--storage-root' => $storageRoot,
                '--confirm-isolated-clone' => true,
            ]);
            $report = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

            self::assertSame(0, $exitCode);
            self::assertFalse($report['can_import']);
            self::assertContains('users', $report['clone_non_empty_tables']);
            self::assertSame(1, $report['assets']['missing']);

            $clone = new PDO('sqlite:'.$clonePath);
            self::assertSame(1, (int) $this->pdoStatement($clone, 'SELECT COUNT(*) FROM users')->fetchColumn());
            self::assertSame(0, (int) $this->pdoStatement($clone, 'SELECT COUNT(*) FROM courses')->fetchColumn());
        } finally {
            $clone = null;
            $this->removeDirectory($root);
        }
    }

    public function test_it_refuses_a_clone_path_that_matches_a_configured_sqlite_database(): void
    {
        $root = $this->temporaryDirectory();
        $dumpPath = $root.DIRECTORY_SEPARATOR.'legacy.sql';
        $clonePath = $root.DIRECTORY_SEPARATOR.'clone.sqlite';
        file_put_contents($dumpPath, $this->fixtureDump());
        $clone = $this->createClone($clonePath);
        $clone = null;
        config(['database.connections.sqlite.database' => $clonePath]);
        $this->app->detectEnvironment(static fn (): string => 'local');

        try {
            $exitCode = Artisan::call('legacy:import', [
                'dump' => $dumpPath,
                '--clone-db' => $clonePath,
                '--confirm-isolated-clone' => true,
            ]);

            self::assertSame(1, $exitCode);
            self::assertStringContainsString('matches a configured SQLite database', Artisan::output());
            $clone = new PDO('sqlite:'.$clonePath);
            self::assertSame(0, (int) $this->pdoStatement($clone, 'SELECT COUNT(*) FROM users')->fetchColumn());
        } finally {
            $clone = null;
            $this->removeDirectory($root);
        }
    }

    public function test_a_database_failure_rolls_back_rows_and_removes_copied_media(): void
    {
        $root = $this->temporaryDirectory();
        $dumpPath = $root.DIRECTORY_SEPARATOR.'legacy.sql';
        $clonePath = $root.DIRECTORY_SEPARATOR.'clone.sqlite';
        $backupPath = $root.DIRECTORY_SEPARATOR.'clone-backup.sqlite';
        $assetRoot = $root.DIRECTORY_SEPARATOR.'assets';
        $storageRoot = $root.DIRECTORY_SEPARATOR.'storage';
        mkdir($assetRoot.DIRECTORY_SEPARATOR.'docs', 0750, true);
        mkdir($storageRoot, 0750, true);
        file_put_contents($assetRoot.DIRECTORY_SEPARATOR.'docs'.DIRECTORY_SEPARATOR.'lesson.txt', 'lesson attachment');
        file_put_contents($dumpPath, $this->fixtureDump());
        $clone = $this->createClone($clonePath);
        $clone->exec("CREATE TRIGGER fail_course_sections BEFORE INSERT ON course_sections BEGIN SELECT RAISE(ABORT, 'test transaction rollback'); END");
        $clone = null;
        $this->app->detectEnvironment(static fn (): string => 'local');

        try {
            $exitCode = Artisan::call('legacy:import', [
                'dump' => $dumpPath,
                '--clone-db' => $clonePath,
                '--assets' => $assetRoot,
                '--storage-root' => $storageRoot,
                '--backup' => $backupPath,
                '--confirm-isolated-clone' => true,
                '--commit' => true,
            ]);

            self::assertSame(1, $exitCode);
            self::assertStringContainsString('test transaction rollback', Artisan::output());
            $clone = new PDO('sqlite:'.$clonePath);
            self::assertSame(0, (int) $this->pdoStatement($clone, 'SELECT COUNT(*) FROM users')->fetchColumn());
            self::assertSame(0, (int) $this->pdoStatement($clone, 'SELECT COUNT(*) FROM courses')->fetchColumn());
            self::assertSame(0, (int) $this->pdoStatement($clone, 'SELECT COUNT(*) FROM legacy_import_runs')->fetchColumn());
            $copiedMedia = glob($storageRoot.DIRECTORY_SEPARATOR.'private'.DIRECTORY_SEPARATOR.'legacy-import'.DIRECTORY_SEPARATOR.'module-items'.DIRECTORY_SEPARATOR.'*');
            self::assertSame([], $copiedMedia);
            self::assertFileExists($backupPath);
        } finally {
            $clone = null;
            $this->removeDirectory($root);
        }
    }

    private function pdoStatement(PDO $pdo, string $sql): PDOStatement
    {
        $statement = $pdo->query($sql);
        self::assertNotFalse($statement);

        return $statement;
    }

    private function fixtureDump(): string
    {
        $tables = [
            'announcements', 'course_modules', 'course_teachers', 'courses', 'enrollments',
            'graph_mailbox_connection', 'item_blocks', 'item_completions', 'item_timers',
            'messages', 'module_items', 'quiz_attempts', 'quiz_certificates', 'quiz_questions',
            'quiz_settings', 'users',
        ];
        $creates = array_map(static fn (string $table): string => "CREATE TABLE `{$table}` (`id` INTEGER);", $tables);

        return implode("\n", $creates)."\n".<<<'SQL'
            INSERT INTO `users` (`id`, `name`, `email`, `student_no`, `password_hash`, `role`, `status`, `created_at`, `last_login_at`, `must_change_password`, `avatar`, `last_name`, `first_name`, `middle_name`, `date_enrolled`, `modality`, `class_id`, `subject`, `section`, `schedule`) VALUES
            (1, 'Admin', 'admin@example.test', NULL, NULL, 'admin', 'active', '2025-01-01 10:00:00', NULL, 0, NULL, NULL, 'Admin', NULL, NULL, NULL, NULL, NULL, NULL, NULL),
            (2, 'Student', 'student@example.test', 'S-2', NULL, 'student', 'active', '2025-01-02 10:00:00', NULL, 0, NULL, NULL, 'Student', NULL, NULL, 'self-paced', 'C-1', 'Math', 'A', 'Morning'),
            (3, 'Excluded Teacher', 'teacher@example.test', 'T-3', NULL, 'teacher', 'active', '2025-01-03 10:00:00', NULL, 0, NULL, NULL, 'Teacher', NULL, NULL, NULL, NULL, NULL, NULL, NULL);
            INSERT INTO `courses` (`id`, `title`, `category`, `description`, `instructor_id`, `duration`, `level`, `price`, `status`, `created_at`, `banner_path`, `cover_image`, `max_students`) VALUES
            (1, 'Course One', 'General', 'Course summary', NULL, 'Self-paced', 'Beginner', '0.00', 'published', '2025-01-01 10:00:00', NULL, NULL, 50);
            INSERT INTO `course_modules` (`id`, `course_id`, `position`, `title`, `description`, `cover_image`) VALUES
            (1, 1, 1, 'Section One', 'Section description', NULL);
            INSERT INTO `enrollments` (`id`, `user_id`, `course_id`, `progress`, `status`, `enrolled_at`, `date_enrolled`, `modality`, `class_id`, `subject`, `section`, `schedule`) VALUES
            (200, 2, 1, 35, 'active', '2025-01-04 10:00:00', '2025-01-04 10:00:00', 'self-paced', 'C-1', 'Math', 'A', 'Morning');
            INSERT INTO `module_items` (`id`, `module_id`, `folder`, `title`, `content`, `position`, `file_name`, `file_path`, `kind`, `duration_minutes`) VALUES
            (10, 1, 'Introduction', 'Lesson One', '<p>Lesson body</p>', 1, 'lesson.txt', 'docs/lesson.txt', 'document', 5),
            (11, 1, NULL, 'Quiz One', '', 2, NULL, NULL, 'quiz', 0),
            (12, 1, NULL, 'Multi Quiz', '', 3, NULL, NULL, 'quiz', 0);
            INSERT INTO `item_blocks` (`id`, `item_id`, `position`, `type`, `content`, `file_name`, `file_path`) VALUES
            (1, 10, 1, 'text', '<p>block text<script>unsafe()</script></p>', NULL, NULL),
            (2, 10, 2, 'divider', NULL, NULL, NULL);
            INSERT INTO `item_completions` (`user_id`, `item_id`, `completed_at`) VALUES
            (2, 10, '2025-01-05 10:00:00');
            INSERT INTO `item_timers` (`user_id`, `item_id`, `started_at`, `elapsed_seconds`, `last_ping`) VALUES
            (2, 10, '2025-01-05 09:00:00', 90, '2025-01-05 09:02:00');
            INSERT INTO `quiz_questions` (`id`, `item_id`, `position`, `type`, `question`, `options`, `answer`, `points`) VALUES
            (100, 11, 1, 'mcq', 'Question One', '["Alpha","Beta"]', '[1]', 5),
            (101, 12, 1, 'multi', 'Question Two', '["Alpha","Beta"]', '[0,1]', 5);
            INSERT INTO `quiz_settings` (`item_id`, `label`, `description`, `pass_pct`, `max_attempts`, `show_answers`, `due_at`, `block_late`, `pool_size`, `certificate_enabled`, `shuffle_questions`, `shuffle_answers`, `question_flow`, `allow_backtrack`) VALUES
            (11, 'Quiz One', NULL, 60, 0, 1, NULL, 0, 0, 1, 0, 0, 'continuous', 1);
            INSERT INTO `quiz_attempts` (`id`, `item_id`, `user_id`, `score`, `total`, `pct`, `passed`, `answers`, `submitted_at`, `is_late`) VALUES
            (500, 11, 2, 5, 5, 100.00, 1, '{"100":"Beta"}', '2025-01-06 10:00:00', 0),
            (501, 11, 2, 5, 5, 90.00, 1, '{"100":"Beta"}', '2025-01-07 10:00:00', 0);
            INSERT INTO `quiz_certificates` (`id`, `item_id`, `user_id`, `attempt_id`, `status`, `issued_at`, `created_at`) VALUES
            (600, 11, 2, 500, 'issued', '2025-01-06 10:00:00', '2025-01-06 10:00:00');
            INSERT INTO `announcements` (`id`, `title`, `body`, `author_id`, `created_at`) VALUES
            (700, 'Announcement', '<p>Welcome</p>', 1, '2025-01-07 10:00:00');
            INSERT INTO `messages` (`id`, `sender_id`, `recipient_id`, `body`, `created_at`, `read_at`) VALUES
            (800, 1, 2, 'Hello', '2025-01-08 10:00:00', '2025-01-08 10:01:00');
            SQL;
    }

    private function createClone(string $path): PDO
    {
        $clone = new PDO('sqlite:'.$path, options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $clone->exec('PRAGMA foreign_keys = ON');
        $schema = DB::select(
            "SELECT sql FROM sqlite_master WHERE type IN ('table', 'index') AND sql IS NOT NULL AND name NOT LIKE 'sqlite_%' ORDER BY CASE type WHEN 'table' THEN 0 ELSE 1 END",
        );
        foreach ($schema as $statement) {
            $clone->exec($statement->sql);
        }

        return $clone;
    }

    private function temporaryDirectory(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'legacy-import-');
        self::assertNotFalse($path);
        unlink($path);
        mkdir($path, 0750, true);

        return $path;
    }

    private function removeDirectory(string $path): void
    {
        if (! is_dir($path)) {
            return;
        }
        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($path, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($files as $file) {
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
        rmdir($path);
    }
}
