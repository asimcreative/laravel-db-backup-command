<?php

declare(strict_types=1);

namespace AsimCreative\DbBackup\Tests\Feature;

use AsimCreative\DbBackup\Events\BackupFailed;
use AsimCreative\DbBackup\Exceptions\BackupFailed as BackupFailedException;
use AsimCreative\DbBackup\Notifications\BackupFailedNotification;
use AsimCreative\DbBackup\Tests\TestCase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;

/**
 * MySQL and PostgreSQL through a faked process: the fake writes the file
 * the real tool would write, so the rest of the pipeline runs for real.
 */
final class DumpToolBackupTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config()->set('database.connections.mysql', [
            'driver' => 'mysql',
            'host' => '127.0.0.1',
            'port' => '3306',
            'database' => 'shop',
            'username' => 'forge',
            'password' => 'top-secret',
            'charset' => 'utf8mb4',
        ]);
        config()->set('database.connections.pgsql', [
            'driver' => 'pgsql',
            'host' => '127.0.0.1',
            'port' => '5432',
            'database' => 'shop',
            'username' => 'postgres',
            'password' => 'pg-secret',
        ]);
        config()->set('db-backup.disk', 'backups');
        config()->set('db-backup.notifications.mail.to', 'ops@example.com, admin@example.com');

        Storage::fake('backups');
        Carbon::setTestNow('2026-12-16 01:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_mysql_backup_runs_mysqldump_without_the_password_in_arguments(): void
    {
        $passwordFileContents = null;
        $optionFile = null;

        Process::fake(function (PendingProcess $process) use (&$passwordFileContents, &$optionFile) {
            $command = $process->command;
            $resultFile = substr((string) $this->argument($command, '--result-file='), strlen('--result-file='));
            $optionFile = substr((string) $this->argument($command, '--defaults-extra-file='), strlen('--defaults-extra-file='));

            $passwordFileContents = file_get_contents($optionFile);
            file_put_contents($resultFile, "CREATE TABLE orders (id int);\n");

            return Process::result();
        });

        $this->artisan('db:backup', ['--connection' => 'mysql'])->assertSuccessful();

        Process::assertRan(function (PendingProcess $process): bool {
            $command = $process->command;

            return $command[0] === 'mysqldump'
                && str_starts_with($command[1], '--defaults-extra-file=')
                && end($command) === 'shop'
                && ! str_contains(implode(' ', $command), 'top-secret');
        });

        $this->assertSame("[client]\npassword=\"top-secret\"\n", $passwordFileContents);
        $this->assertFileDoesNotExist($optionFile);

        $stored = Storage::disk('backups')->get('db-backups/mysql-2026-12-16-010000.sql.gz');
        $this->assertSame("CREATE TABLE orders (id int);\n", gzdecode($stored));
    }

    public function test_postgres_backup_passes_the_password_in_the_environment(): void
    {
        Process::fake(function (PendingProcess $process) {
            $file = substr((string) $this->argument($process->command, '--file='), strlen('--file='));
            file_put_contents($file, "-- PostgreSQL database dump\n");

            return Process::result();
        });

        $this->artisan('db:backup', ['--connection' => 'pgsql', '--no-gzip' => true])->assertSuccessful();

        Process::assertRan(fn (PendingProcess $process): bool => $process->command[0] === 'pg_dump'
            && $process->environment === ['PGPASSWORD' => 'pg-secret']);

        $this->assertSame("-- PostgreSQL database dump\n", Storage::disk('backups')->get('db-backups/pgsql-2026-12-16-010000.sql'));
    }

    public function test_a_database_url_overrides_the_single_settings_like_in_laravel(): void
    {
        // As in config/database.php: DB_URL is set, the other keys keep their defaults.
        config()->set('database.connections.mysql.url', 'mysql://app%40eu:p%23ss@db.example.com:3307/shop_live');

        $optionFile = null;

        Process::fake(function (PendingProcess $process) use (&$optionFile) {
            $optionFile = file_get_contents(substr((string) $this->argument($process->command, '--defaults-extra-file='), strlen('--defaults-extra-file=')));
            file_put_contents(substr((string) $this->argument($process->command, '--result-file='), strlen('--result-file=')), 'x');

            return Process::result();
        });

        $this->artisan('db:backup', ['--connection' => 'mysql'])->assertSuccessful();

        Process::assertRan(function (PendingProcess $process): bool {
            $command = $process->command;

            return in_array('--host=db.example.com', $command, true)
                && in_array('--port=3307', $command, true)
                && in_array('--user=app@eu', $command, true)
                && end($command) === 'shop_live';
        });

        $this->assertSame("[client]\npassword=\"p#ss\"\n", $optionFile);
    }

    public function test_a_failing_dump_tool_fails_the_command_and_notifies(): void
    {
        Notification::fake();
        Event::fake([BackupFailed::class]);
        Process::fake(['*' => Process::result(errorOutput: 'Access denied for user', exitCode: 2)]);

        $this->artisan('db:backup', ['--connection' => 'mysql'])
            ->expectsOutputToContain('mysqldump exited with code 2: Access denied for user')
            ->assertFailed();

        $this->assertCount(0, Storage::disk('backups')->allFiles());
        Event::assertDispatched(BackupFailed::class, fn (BackupFailed $e): bool => $e->connection === 'mysql' && $e->disk === 'backups');

        Notification::assertSentOnDemand(
            BackupFailedNotification::class,
            function (BackupFailedNotification $notification, array $channels, AnonymousNotifiable $notifiable): bool {
                $mail = $notification->toMail($notifiable);

                return $channels === ['mail']
                    && $notifiable->routes['mail'] === ['ops@example.com', 'admin@example.com']
                    && str_contains($mail->subject, 'Database backup failed')
                    && str_contains(implode(' ', $mail->introLines), 'Access denied');
            },
        );
    }

    public function test_a_tool_that_writes_nothing_is_a_failure(): void
    {
        Notification::fake();
        Process::fake();

        $this->expectException(BackupFailedException::class);
        $this->expectExceptionMessage('did not write a dump file');

        try {
            $this->manager()->backup('mysql');
        } finally {
            Notification::assertSentOnDemandTimes(BackupFailedNotification::class, 1);
        }
    }

    public function test_no_notification_without_recipients_or_when_turned_off(): void
    {
        Notification::fake();
        Process::fake(['*' => Process::result(exitCode: 1)]);

        config()->set('db-backup.notifications.mail.to', null);
        $this->artisan('db:backup', ['--connection' => 'mysql'])->assertFailed();

        config()->set('db-backup.notifications.mail.to', 'ops@example.com');
        config()->set('db-backup.notifications.on_failure', false);
        $this->artisan('db:backup', ['--connection' => 'mysql'])->assertFailed();

        Notification::assertNothingSent();
    }

    public function test_unknown_connections_and_drivers_fail(): void
    {
        Notification::fake();

        $this->artisan('db:backup', ['--connection' => 'nope'])
            ->expectsOutputToContain('Database connection [nope] is not configured.')
            ->assertFailed();

        config()->set('database.connections.legacy', ['driver' => 'sqlsrv', 'database' => 'x']);

        $this->artisan('db:backup', ['--connection' => 'legacy'])
            ->expectsOutputToContain('[sqlsrv] driver')
            ->assertFailed();

        Notification::assertSentOnDemandTimes(BackupFailedNotification::class, 2);
    }

    /**
     * @param  array<int, string>|string  $command
     */
    private function argument(array|string $command, string $prefix): ?string
    {
        foreach ((array) $command as $argument) {
            if (str_starts_with($argument, $prefix)) {
                return $argument;
            }
        }

        return null;
    }
}
