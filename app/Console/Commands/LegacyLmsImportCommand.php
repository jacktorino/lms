<?php

namespace App\Console\Commands;

use App\Support\LegacyLmsImporter;
use Illuminate\Console\Command;
use PDOException;
use RuntimeException;

class LegacyLmsImportCommand extends Command
{
    protected $signature = 'legacy:import
        {dump : Path to the legacy SQL dump}
        {--clone-db= : Path to an isolated SQLite clone of the Laravel database}
        {--assets= : Root directory containing all referenced legacy media}
        {--storage-root= : Isolated clone storage/app directory for copied media}
        {--backup= : New backup file path required for --commit}
        {--confirm-isolated-clone : Confirm the target is an isolated local SQLite clone}
        {--commit : Write to the clone after all preflight checks pass}';

    protected $description = 'Import a legacy LMS dump into an explicitly supplied isolated SQLite clone';

    public function handle(LegacyLmsImporter $importer): int
    {
        if (! app()->environment('local')) {
            $this->error('This command is limited to the local environment.');

            return self::FAILURE;
        }
        if (! $this->option('confirm-isolated-clone')) {
            $this->error('Pass --confirm-isolated-clone after verifying the target is an isolated local clone.');

            return self::FAILURE;
        }

        $dumpPath = realpath((string) $this->argument('dump'));
        $clonePath = realpath((string) $this->option('clone-db'));
        if ($dumpPath === false || ! is_file($dumpPath)) {
            $this->error('The SQL dump file was not found.');

            return self::FAILURE;
        }
        if ($clonePath === false || ! is_file($clonePath) || $dumpPath === $clonePath) {
            $this->error('Provide an existing SQLite clone file separate from the SQL dump.');

            return self::FAILURE;
        }
        if ($this->isConfiguredDatabase($clonePath)) {
            $this->error('The target matches a configured SQLite database; refusing to import.');

            return self::FAILURE;
        }
        if ($this->option('commit') && ! $this->option('backup')) {
            $this->error('Pass --backup with a new path before using --commit.');

            return self::FAILURE;
        }

        $backupPath = null;
        if ($this->option('backup') !== null) {
            $backupParent = realpath(dirname((string) $this->option('backup')));
            if ($backupParent === false) {
                $this->error('The backup directory must already exist.');

                return self::FAILURE;
            }
            $backupPath = $backupParent.DIRECTORY_SEPARATOR.basename((string) $this->option('backup'));
            if (file_exists($backupPath) || $backupPath === $clonePath || $backupPath === $dumpPath) {
                $this->error('The backup path must be new and separate from the clone and dump.');

                return self::FAILURE;
            }
        }

        $assetRoot = null;
        if ($this->option('assets') !== null) {
            $assetRoot = realpath((string) $this->option('assets'));
            if ($assetRoot === false || ! is_dir($assetRoot)) {
                $this->error('The media root must be an existing directory.');

                return self::FAILURE;
            }
        }

        $storageRoot = null;
        if ($this->option('storage-root') !== null) {
            $storageRoot = realpath((string) $this->option('storage-root'));
            if ($storageRoot === false || ! is_dir($storageRoot) || $this->isConfiguredStorage($storageRoot)) {
                $this->error('The media destination must be an existing isolated storage/app directory.');

                return self::FAILURE;
            }
        }
        if ($this->option('commit') && $storageRoot === null) {
            $this->error('Pass --storage-root with the isolated clone storage/app directory before using --commit.');

            return self::FAILURE;
        }

        try {
            $report = $importer->run(
                $dumpPath,
                $clonePath,
                $assetRoot,
                $storageRoot,
                $backupPath,
                (bool) $this->option('commit'),
            );
        } catch (RuntimeException|PDOException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->line(json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

        return self::SUCCESS;
    }

    private function isConfiguredDatabase(string $clonePath): bool
    {
        foreach (config('database.connections', []) as $connection) {
            if (($connection['driver'] ?? null) !== 'sqlite') {
                continue;
            }
            $configuredPath = $connection['database'] ?? null;
            $configuredUrl = $connection['url'] ?? null;
            if (is_string($configuredUrl) && str_starts_with(strtolower($configuredUrl), 'sqlite:')) {
                $urlPath = parse_url($configuredUrl, PHP_URL_PATH);
                if (is_string($urlPath) && $urlPath !== '') {
                    $configuredPath = preg_replace('/^\/([A-Za-z]:[\\\\\/])/', '$1', $urlPath);
                }
            }
            if (! is_string($configuredPath) || $configuredPath === ':memory:' || $configuredPath === '') {
                continue;
            }
            if (! str_starts_with($configuredPath, DIRECTORY_SEPARATOR) && ! preg_match('/^[A-Za-z]:[\\\\\/]/', $configuredPath)) {
                $configuredPath = base_path($configuredPath);
            }
            $configuredPath = realpath($configuredPath);
            if ($configuredPath !== false && strcasecmp($configuredPath, $clonePath) === 0) {
                return true;
            }
        }

        return false;
    }

    private function isConfiguredStorage(string $storageRoot): bool
    {
        $configuredRoots = [
            storage_path('app'),
            config('filesystems.disks.local.root'),
            config('filesystems.disks.public.root'),
        ];
        $providedRoot = realpath($storageRoot);
        if ($providedRoot === false) {
            return true;
        }
        $providedPrefix = rtrim(strtolower($providedRoot), '\\/').DIRECTORY_SEPARATOR;
        foreach ($configuredRoots as $configuredRoot) {
            if (! is_string($configuredRoot)) {
                continue;
            }
            $resolvedRoot = realpath($configuredRoot);
            if ($resolvedRoot === false) {
                continue;
            }
            $configuredPrefix = rtrim(strtolower($resolvedRoot), '\\/').DIRECTORY_SEPARATOR;
            $provided = strtolower($providedRoot);
            if (
                $provided === strtolower($resolvedRoot)
                || str_starts_with($provided, $configuredPrefix)
                || str_starts_with(strtolower($resolvedRoot), $providedPrefix)
            ) {
                return true;
            }
        }

        return false;
    }
}
