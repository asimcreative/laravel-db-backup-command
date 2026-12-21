<?php

declare(strict_types=1);

namespace AsimCreative\DbBackup\Console;

use AsimCreative\DbBackup\BackupManager;
use Illuminate\Console\Command;
use Throwable;

final class BackupCommand extends Command
{
    protected $signature = 'db:backup
        {--connection= : Database connection to back up (default: db-backup.connection or the default connection)}
        {--disk= : Filesystem disk to store the backup on}
        {--no-gzip : Store the dump without compressing it}
        {--no-clean : Skip rotation after the backup}';

    protected $description = 'Dump the database with its native tool, compress it and store it on a filesystem disk';

    public function handle(BackupManager $manager): int
    {
        $connection = $this->stringOption('connection') ?? $manager->defaultConnection();
        $disk = $this->stringOption('disk') ?? $manager->defaultDisk();

        $this->components->info("Backing up the [{$connection}] connection to the [{$disk}] disk.");

        try {
            $backup = $manager->backup($connection, $disk, $this->option('no-gzip') ? false : null);
        } catch (Throwable $e) {
            $this->components->error('Backup failed: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->components->twoColumnDetail('Saved', $backup->path);
        $this->components->twoColumnDetail('Size', $backup->humanSize());

        if (! $this->option('no-clean') && $manager->shouldCleanAfterBackup()) {
            try {
                $result = $manager->clean($connection, $disk);
            } catch (Throwable $e) {
                $this->components->error('The backup was saved, but rotation failed: '.$e->getMessage());

                return self::FAILURE;
            }

            $this->components->twoColumnDetail('Old backups removed', (string) count($result['delete']));
        }

        $this->newLine();

        return self::SUCCESS;
    }

    private function stringOption(string $name): ?string
    {
        $value = $this->option($name);

        return is_string($value) && $value !== '' ? $value : null;
    }
}
