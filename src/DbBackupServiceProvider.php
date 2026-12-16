<?php

declare(strict_types=1);

namespace AsimCreative\DbBackup;

use AsimCreative\DbBackup\Console\BackupCommand;
use AsimCreative\DbBackup\Console\CleanBackupsCommand;
use AsimCreative\DbBackup\Console\ListBackupsCommand;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;

final class DbBackupServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/db-backup.php', 'db-backup');

        $this->app->singleton(BackupManager::class, static fn (Application $app): BackupManager => new BackupManager(
            $app->make('config'),
            $app->make('filesystem'),
            $app->make('events'),
        ));
    }

    public function boot(): void
    {
        if (! $this->app->runningInConsole()) {
            return;
        }

        $this->publishes([
            __DIR__.'/../config/db-backup.php' => $this->app->configPath('db-backup.php'),
        ], 'db-backup-config');

        $this->commands([
            BackupCommand::class,
            ListBackupsCommand::class,
            CleanBackupsCommand::class,
        ]);
    }
}
