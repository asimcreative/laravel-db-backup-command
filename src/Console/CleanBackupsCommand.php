<?php

declare(strict_types=1);

namespace AsimCreative\DbBackup\Console;

use AsimCreative\DbBackup\Backup;
use AsimCreative\DbBackup\BackupManager;
use AsimCreative\DbBackup\RotationPolicy;
use Illuminate\Console\Command;
use Throwable;

final class CleanBackupsCommand extends Command
{
    protected $signature = 'db:backup:clean
        {--connection= : Connection whose backups to rotate}
        {--disk= : Filesystem disk to clean}
        {--daily= : Keep the newest backup of this many days}
        {--weekly= : Keep the newest backup of this many weeks}
        {--monthly= : Keep the newest backup of this many months}
        {--dry-run : Show what would be deleted without deleting}';

    protected $description = 'Delete old database backups using the daily/weekly/monthly rotation';

    public function handle(BackupManager $manager): int
    {
        $connection = $this->stringOption('connection') ?? $manager->defaultConnection();
        $disk = $this->stringOption('disk') ?? $manager->defaultDisk();

        $default = $manager->policy();

        foreach (['daily', 'weekly', 'monthly'] as $bucket) {
            $value = $this->option($bucket);

            if ($value !== null && preg_match('/^\d+$/', (string) $value) !== 1) {
                $this->components->error("--{$bucket} must be zero or a positive whole number.");

                return self::INVALID;
            }
        }

        $policy = new RotationPolicy(
            $this->option('daily') !== null ? (int) $this->option('daily') : $default->daily,
            $this->option('weekly') !== null ? (int) $this->option('weekly') : $default->weekly,
            $this->option('monthly') !== null ? (int) $this->option('monthly') : $default->monthly,
        );

        $dryRun = (bool) $this->option('dry-run');

        try {
            $result = $manager->clean($connection, $disk, $policy, $dryRun);
        } catch (Throwable $e) {
            $this->components->error('Rotation failed: '.$e->getMessage());

            return self::FAILURE;
        }

        foreach ($result['delete'] as $backup) {
            $this->components->twoColumnDetail($backup->path, $dryRun ? '<fg=yellow>would delete</>' : '<fg=red>deleted</>');
        }

        $this->components->info(sprintf(
            '%s %d, kept %d (daily %d, weekly %d, monthly %d).',
            $dryRun ? 'Would delete' : 'Deleted',
            count($result['delete']),
            count($result['keep']),
            $policy->daily,
            $policy->weekly,
            $policy->monthly,
        ));

        return self::SUCCESS;
    }

    private function stringOption(string $name): ?string
    {
        $value = $this->option($name);

        return is_string($value) && $value !== '' ? $value : null;
    }
}
