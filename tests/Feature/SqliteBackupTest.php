<?php

declare(strict_types=1);

namespace AsimCreative\DbBackup\Tests\Feature;

use AsimCreative\DbBackup\Events\BackupSucceeded;
use AsimCreative\DbBackup\Support\Gzip;
use AsimCreative\DbBackup\Tests\TestCase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use PDO;

/**
 * Runs the whole pipeline for real: SQLite file -> VACUUM INTO -> gzip ->
 * filesystem disk -> restore and read back.
 */
final class SqliteBackupTest extends TestCase
{
    private string $work;

    protected function setUp(): void
    {
        parent::setUp();

        $this->work = $this->temporaryDirectory();
        $database = $this->work.DIRECTORY_SEPARATOR.'shop.sqlite';
        touch($database);

        config()->set('database.connections.shop', [
            'driver' => 'sqlite',
            'database' => $database,
            'prefix' => '',
            'foreign_key_constraints' => true,
        ]);
        config()->set('db-backup.connection', 'shop');
        config()->set('db-backup.disk', 'backups');
        config()->set('db-backup.temp_directory', $this->work);

        Storage::fake('backups');

        DB::connection('shop')->statement('CREATE TABLE orders (id INTEGER PRIMARY KEY, city TEXT, total INTEGER)');
        DB::connection('shop')->table('orders')->insert([
            ['city' => 'Karachi', 'total' => 2500],
            ['city' => 'Lahore', 'total' => 1800],
            ['city' => 'Quetta', 'total' => 990],
        ]);

        Carbon::setTestNow('2026-12-16 02:30:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        DB::purge('shop');

        parent::tearDown();
    }

    public function test_db_backup_stores_a_restorable_gzipped_copy(): void
    {
        Event::fake([BackupSucceeded::class]);

        $this->artisan('db:backup')
            ->expectsOutputToContain('Backing up the [shop] connection to the [backups] disk')
            ->assertSuccessful();

        $path = 'db-backups/shop-2026-12-16-023000.sqlite.gz';
        Storage::disk('backups')->assertExists($path);

        $this->assertSame(['Karachi', 'Lahore', 'Quetta'], $this->restoredCities($path));
        Event::assertDispatched(BackupSucceeded::class, fn (BackupSucceeded $e): bool => $e->backup->path === $path && $e->backup->size > 0);

        // Nothing is left behind in the temp directory except the database itself.
        $this->assertSame(['shop.sqlite'], array_map('basename', glob($this->work.DIRECTORY_SEPARATOR.'*') ?: []));
    }

    public function test_no_gzip_stores_the_raw_database_file(): void
    {
        $this->artisan('db:backup', ['--no-gzip' => true])->assertSuccessful();

        $path = 'db-backups/shop-2026-12-16-023000.sqlite';
        Storage::disk('backups')->assertExists($path);

        $copy = $this->work.DIRECTORY_SEPARATOR.'copy.sqlite';
        file_put_contents($copy, Storage::disk('backups')->get($path));

        $this->assertSame(3, (int) (new PDO('sqlite:'.$copy))->query('SELECT COUNT(*) FROM orders')->fetchColumn());
    }

    public function test_options_choose_the_connection_and_disk(): void
    {
        config()->set('db-backup.connection', null);
        config()->set('db-backup.prefix', 'nightly_');
        config()->set('db-backup.path', '/');
        Storage::fake('offsite');

        $this->artisan('db:backup', ['--connection' => 'shop', '--disk' => 'offsite'])->assertSuccessful();

        Storage::disk('offsite')->assertExists('nightly_shop-2026-12-16-023000.sqlite.gz');
        $this->assertCount(0, Storage::disk('backups')->allFiles());
    }

    public function test_the_manager_returns_the_backup(): void
    {
        $backup = $this->manager()->backup();

        $this->assertSame('backups', $backup->disk);
        $this->assertSame('shop', $backup->connection);
        $this->assertSame('2026-12-16 02:30:00', $backup->createdAt->format('Y-m-d H:i:s'));
        $this->assertSame(Storage::disk('backups')->size($backup->path), $backup->size);
    }

    /**
     * @return list<string>
     */
    private function restoredCities(string $path): array
    {
        $gz = $this->work.DIRECTORY_SEPARATOR.'restore.sqlite.gz';
        $restored = $this->work.DIRECTORY_SEPARATOR.'restore.sqlite';

        file_put_contents($gz, Storage::disk('backups')->get($path));
        Gzip::decompress($gz, $restored);

        $pdo = new PDO('sqlite:'.$restored);
        $cities = $pdo->query('SELECT city FROM orders ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
        $pdo = null;

        @unlink($gz);
        @unlink($restored);

        return $cities;
    }
}
