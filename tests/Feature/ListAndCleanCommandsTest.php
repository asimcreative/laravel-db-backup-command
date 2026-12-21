<?php

declare(strict_types=1);

namespace AsimCreative\DbBackup\Tests\Feature;

use AsimCreative\DbBackup\Tests\TestCase;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

final class ListAndCleanCommandsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config()->set('database.default', 'mysql');
        config()->set('db-backup.disk', 'backups');
        config()->set('db-backup.keep', ['daily' => 3, 'weekly' => 0, 'monthly' => 0]);

        Storage::fake('backups');

        foreach (['2026-12-16-010000', '2026-12-15-010000', '2026-12-14-010000', '2026-12-13-010000', '2026-12-12-010000'] as $date) {
            Storage::disk('backups')->put("db-backups/mysql-{$date}.sql.gz", str_repeat('x', 1024));
        }

        // Not ours: other connection, other naming, other folder.
        Storage::disk('backups')->put('db-backups/pgsql-2026-12-01-010000.sql.gz', 'x');
        Storage::disk('backups')->put('db-backups/readme.txt', 'x');
        Storage::disk('backups')->put('mysql-2026-11-01-010000.sql.gz', 'x');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_list_shows_backups_of_the_connection_newest_first(): void
    {
        $this->artisan('db:backup:list')
            ->expectsTable(['Backup', 'Created', 'Size'], [
                ['db-backups/mysql-2026-12-16-010000.sql.gz', '2026-12-16 01:00:00', '1.0 KB'],
                ['db-backups/mysql-2026-12-15-010000.sql.gz', '2026-12-15 01:00:00', '1.0 KB'],
                ['db-backups/mysql-2026-12-14-010000.sql.gz', '2026-12-14 01:00:00', '1.0 KB'],
                ['db-backups/mysql-2026-12-13-010000.sql.gz', '2026-12-13 01:00:00', '1.0 KB'],
                ['db-backups/mysql-2026-12-12-010000.sql.gz', '2026-12-12 01:00:00', '1.0 KB'],
            ])
            ->expectsOutputToContain('5 backups')
            ->assertSuccessful();
    }

    public function test_list_with_nothing_found(): void
    {
        $this->artisan('db:backup:list', ['--connection' => 'sqlite'])
            ->expectsOutputToContain('No backups of [sqlite] on the [backups] disk.')
            ->assertSuccessful();

        Storage::fake('empty');

        $this->artisan('db:backup:list', ['--disk' => 'empty'])
            ->expectsOutputToContain('No backups of [mysql] on the [empty] disk.')
            ->assertSuccessful();
    }

    public function test_clean_dry_run_deletes_nothing(): void
    {
        $this->artisan('db:backup:clean', ['--dry-run' => true])
            ->expectsOutputToContain('Would delete 2, kept 3 (daily 3, weekly 0, monthly 0).')
            ->assertSuccessful();

        $this->assertCount(8, Storage::disk('backups')->allFiles());
    }

    public function test_clean_applies_rotation_and_leaves_other_files_alone(): void
    {
        $this->artisan('db:backup:clean')
            ->expectsOutputToContain('Deleted 2, kept 3')
            ->assertSuccessful();

        Storage::disk('backups')->assertMissing('db-backups/mysql-2026-12-13-010000.sql.gz');
        Storage::disk('backups')->assertMissing('db-backups/mysql-2026-12-12-010000.sql.gz');
        Storage::disk('backups')->assertExists('db-backups/mysql-2026-12-14-010000.sql.gz');
        Storage::disk('backups')->assertExists('db-backups/pgsql-2026-12-01-010000.sql.gz');
        Storage::disk('backups')->assertExists('db-backups/readme.txt');
        Storage::disk('backups')->assertExists('mysql-2026-11-01-010000.sql.gz');
    }

    public function test_clean_options_override_config(): void
    {
        $this->artisan('db:backup:clean', ['--daily' => 1])
            ->expectsOutputToContain('Deleted 4, kept 1 (daily 1, weekly 0, monthly 0).')
            ->assertSuccessful();

        $this->artisan('db:backup:clean', ['--weekly' => 'many'])->assertFailed();
    }

    public function test_clean_refuses_counts_that_are_not_whole_numbers(): void
    {
        foreach (['1.5', '-1', '1e2', ' 2', '0x1'] as $value) {
            $this->artisan('db:backup:clean', ['--daily' => $value])
                ->expectsOutputToContain('--daily must be zero or a positive whole number.')
                ->assertExitCode(2);
        }

        $this->assertCount(8, Storage::disk('backups')->allFiles(), 'Nothing may be deleted.');
    }

    public function test_backup_cleans_afterwards_unless_told_not_to(): void
    {
        $work = $this->temporaryDirectory();
        $database = $work.DIRECTORY_SEPARATOR.'app.sqlite';
        touch($database);
        (new \PDO('sqlite:'.$database))->exec('CREATE TABLE t (id INTEGER)');

        config()->set('database.connections.mysql', ['driver' => 'sqlite', 'database' => $database]);
        config()->set('db-backup.temp_directory', $work);
        Carbon::setTestNow('2026-12-17 01:00:00');

        $this->artisan('db:backup', ['--no-clean' => true])->assertSuccessful();
        $this->assertCount(6, $this->manager()->list());

        Carbon::setTestNow('2026-12-18 01:00:00');
        $this->artisan('db:backup')
            ->expectsOutputToContain('Old backups removed')
            ->assertSuccessful();

        $this->assertSame(
            ['2026-12-18', '2026-12-17', '2026-12-16'],
            $this->manager()->list()->map(fn ($backup) => $backup->createdAt->format('Y-m-d'))->all(),
        );
    }

    public function test_a_failed_delete_is_reported_and_not_counted_as_deleted(): void
    {
        $this->useDiskThatCannotDelete();

        $this->artisan('db:backup:clean')
            ->expectsOutputToContain('Rotation failed: Could not delete every old backup on the [backups] disk.')
            ->doesntExpectOutputToContain('Deleted 2')
            ->assertFailed();

        $this->artisan('db:backup:clean', ['--dry-run' => true])->assertSuccessful();
    }

    public function test_backup_says_that_the_backup_was_saved_when_only_rotation_fails(): void
    {
        $work = $this->temporaryDirectory();
        $database = $work.DIRECTORY_SEPARATOR.'app.sqlite';
        touch($database);
        (new \PDO('sqlite:'.$database))->exec('CREATE TABLE t (id INTEGER)');

        config()->set('database.connections.mysql', ['driver' => 'sqlite', 'database' => $database]);
        config()->set('db-backup.temp_directory', $work);
        Carbon::setTestNow('2026-12-17 01:00:00');
        $this->useDiskThatCannotDelete();

        $this->artisan('db:backup')
            ->expectsOutputToContain('The backup was saved, but rotation failed')
            ->assertFailed();

        Storage::disk('backups')->assertExists('db-backups/mysql-2026-12-17-010000.sqlite.gz');
    }

    /**
     * Like a bucket whose credentials may write but not delete, on a disk
     * with "throw" => false.
     */
    private function useDiskThatCannotDelete(): void
    {
        $disk = Storage::disk('backups');

        Storage::set('backups', new class($disk->getDriver(), $disk->getAdapter(), $disk->getConfig()) extends FilesystemAdapter
        {
            public function delete($paths): bool
            {
                return false;
            }
        });
    }
}
