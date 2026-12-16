<?php

declare(strict_types=1);

namespace AsimCreative\DbBackup\Tests;

use AsimCreative\DbBackup\BackupManager;
use AsimCreative\DbBackup\DbBackupServiceProvider;
use Illuminate\Foundation\Application;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    /**
     * @param  Application  $app
     * @return array<int, class-string>
     */
    protected function getPackageProviders($app): array
    {
        return [DbBackupServiceProvider::class];
    }

    protected function manager(): BackupManager
    {
        return $this->app->make(BackupManager::class);
    }

    /**
     * A fresh directory under the system temp folder, removed after the test.
     */
    protected function temporaryDirectory(): string
    {
        $directory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'db-backup-tests-'.bin2hex(random_bytes(6));
        mkdir($directory, 0700, true);

        $this->beforeApplicationDestroyed(static function () use ($directory): void {
            foreach (glob($directory.DIRECTORY_SEPARATOR.'*') ?: [] as $file) {
                @unlink($file);
            }

            @rmdir($directory);
        });

        return $directory;
    }
}
