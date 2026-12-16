<?php

declare(strict_types=1);

namespace AsimCreative\DbBackup\Console;

use AsimCreative\DbBackup\Backup;
use AsimCreative\DbBackup\BackupManager;
use Illuminate\Console\Command;

final class ListBackupsCommand extends Command
{
    protected $signature = 'db:backup:list
        {--connection= : Connection whose backups to list}
        {--disk= : Filesystem disk to read}';

    protected $description = 'List database backups on a disk, newest first';

    public function handle(BackupManager $manager): int
    {
        $connection = $this->stringOption('connection') ?? $manager->defaultConnection();
        $disk = $this->stringOption('disk') ?? $manager->defaultDisk();

        $backups = $manager->list($connection, $disk);

        if ($backups->isEmpty()) {
            $this->components->info("No backups of [{$connection}] on the [{$disk}] disk.");

            return self::SUCCESS;
        }

        $this->table(
            ['Backup', 'Created', 'Size'],
            $backups->map(static fn (Backup $backup): array => [
                $backup->path,
                $backup->createdAt->format('Y-m-d H:i:s'),
                $backup->humanSize(),
            ])->all(),
        );

        $total = new Backup($disk, '', $connection, $backups->first()->createdAt, (int) $backups->sum('size'));
        $this->components->twoColumnDetail(sprintf('%d backups', $backups->count()), $total->humanSize());

        return self::SUCCESS;
    }

    private function stringOption(string $name): ?string
    {
        $value = $this->option($name);

        return is_string($value) && $value !== '' ? $value : null;
    }
}
