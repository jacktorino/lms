<?php

namespace Tests\Unit;

use App\Support\LegacySqlDumpReader;
use PHPUnit\Framework\TestCase;

class LegacySqlDumpReaderTest extends TestCase
{
    public function test_it_reads_insert_rows_and_redacts_sensitive_columns(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'legacy-sql-');
        self::assertNotFalse($path);

        try {
            file_put_contents($path, <<<'SQL'
                INSERT INTO `users` (`id`, `name`, `email`, `password_hash`) VALUES
                (1, 'Learner, One', 'one@example.test', 'private-hash'),
                (2, 'It\'s Learner Two', 'two@example.test', NULL);
                SQL);

            $rows = iterator_to_array(
                (new LegacySqlDumpReader)->rows($path, ['users' => ['password_hash']]),
            );

            self::assertCount(2, $rows);
            self::assertSame('users', $rows[0]['table']);
            self::assertSame('Learner, One', $rows[0]['row']['name']);
            self::assertNull($rows[0]['row']['password_hash']);
            self::assertSame("It's Learner Two", $rows[1]['row']['name']);
            self::assertNull($rows[1]['row']['password_hash']);
        } finally {
            unlink($path);
        }
    }
}
