<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use PDO;
use Tests\TestCase;

class LegacyLmsDryRunCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_reports_aggregates_using_an_explicit_read_only_clone(): void
    {
        $dumpPath = tempnam(sys_get_temp_dir(), 'legacy-dump-');
        $clonePath = tempnam(sys_get_temp_dir(), 'legacy-clone-');
        self::assertNotFalse($dumpPath);
        self::assertNotFalse($clonePath);

        try {
            file_put_contents($dumpPath, <<<'SQL'
                CREATE TABLE `course_teachers` (`course_id` int);
                INSERT INTO `users` (`id`, `name`, `email`, `student_no`, `role`, `password_hash`) VALUES
                (7, 'Learner One', 'same@example.test', 'S-7', 'student', 'private-password-hash'),
                (8, 'Learner Two', 'second@example.test', 'S-8', 'student', 'another-private-hash'),
                (9, 'Legacy Teacher', 'teacher@example.test', 'S-9', 'teacher', 'excluded-private-hash');
                INSERT INTO `courses` (`id`, `title`) VALUES (1, 'Course One');
                INSERT INTO `enrollments` (`id`, `user_id`, `course_id`) VALUES (1, 99, 1);
                SQL);

            $clone = new PDO('sqlite:'.$clonePath);
            $clone->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, email TEXT, student_no TEXT)');
            $clone->exec('CREATE TABLE courses (id INTEGER PRIMARY KEY)');
            $clone->exec("INSERT INTO users (id, email, student_no) VALUES (7, 'same@example.test', 'S-7')");
            $clone->exec("INSERT INTO users (id, email, student_no) VALUES (9, 'teacher@example.test', 'S-9')");
            $clone->exec('INSERT INTO courses (id) VALUES (1)');
            $this->app->detectEnvironment(static fn (): string => 'local');

            $exitCode = Artisan::call('legacy:dry-run', [
                'dump' => $dumpPath,
                '--clone-db' => $clonePath,
                '--confirm-isolated-clone' => true,
            ]);
            $output = Artisan::output();
            $report = json_decode($output, true, flags: JSON_THROW_ON_ERROR);

            self::assertSame(0, $exitCode);
            self::assertSame(3, $report['source_rows']['users']);
            self::assertSame(0, $report['source_rows']['course_teachers']);
            self::assertNotContains('course_teachers', $report['source_tables_missing']);
            self::assertSame(1, $report['excluded_source_users_by_role']['teacher']);
            self::assertSame(1, $report['conflicts_with_clone']['user_ids']);
            self::assertSame(1, $report['conflicts_with_clone']['course_ids']);
            self::assertSame(1, $report['conflicts_with_clone']['normalized_emails']);
            self::assertSame(1, $report['conflicts_with_clone']['student_numbers']);
            self::assertSame(1, $report['orphan_relationships']['enrollments.user_id']);
            self::assertStringNotContainsString('same@example.test', $output);
            self::assertStringNotContainsString('private-password-hash', $output);

            self::assertSame(2, (int) $clone->query('SELECT COUNT(*) FROM users')->fetchColumn());
            self::assertSame(1, (int) $clone->query('SELECT COUNT(*) FROM courses')->fetchColumn());
        } finally {
            if (isset($clone)) {
                $clone = null;
            }
            unlink($dumpPath);
            unlink($clonePath);
        }
    }
}
