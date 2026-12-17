<?php

declare(strict_types=1);

namespace AsimCreative\DbBackup\Tests\Feature;

use AsimCreative\DbBackup\Support\Gzip;
use AsimCreative\DbBackup\Tests\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;

/**
 * Backs up a real MySQL and PostgreSQL server with the real mysqldump and
 * pg_dump, then restores the dump with the mysql / psql client and reads
 * the rows back. Each test is skipped unless its server is configured:
 *
 *   DB_BACKUP_TEST_MYSQL_HOST, _PORT, _DATABASE, _USERNAME, _PASSWORD
 *   DB_BACKUP_TEST_PGSQL_HOST, _PORT, _DATABASE, _USERNAME, _PASSWORD
 *
 * The database must exist; the tests create and drop a table called
 * db_backup_test_orders in it.
 */
final class RealServerBackupTest extends TestCase
{
    private const TABLE = 'db_backup_test_orders';

    private const CITIES = ['Karachi', 'Lahore', 'کوئٹہ'];

    private string $work;

    protected function setUp(): void
    {
        parent::setUp();

        $this->work = $this->temporaryDirectory();
        config()->set('db-backup.disk', 'backups');
        config()->set('db-backup.temp_directory', $this->work);
        Storage::fake('backups');
    }

    protected function tearDown(): void
    {
        foreach (['real_mysql', 'real_pgsql'] as $name) {
            if (config("database.connections.{$name}") !== null) {
                DB::connection($name)->getSchemaBuilder()->dropIfExists(self::TABLE);
                DB::purge($name);
            }
        }

        parent::tearDown();
    }

    public function test_mysql_dump_restores_on_a_real_server(): void
    {
        $connection = $this->configure('real_mysql', 'mysql', 'MYSQL', '3306', 'root');

        $sql = $this->backUpAndRead('real_mysql');
        $this->assertStringContainsString('CREATE TABLE `'.self::TABLE.'`', $sql);

        $this->restore('real_mysql', $sql, ['mysql',
            '--host='.$connection['host'],
            '--port='.$connection['port'],
            '--user='.$connection['username'],
            '--default-character-set=utf8mb4',
            $connection['database'],
        ], ['MYSQL_PWD' => $connection['password']]);

        $this->assertRestored('real_mysql');
    }

    public function test_postgres_dump_restores_on_a_real_server(): void
    {
        $connection = $this->configure('real_pgsql', 'pgsql', 'PGSQL', '5432', 'postgres');

        $sql = $this->backUpAndRead('real_pgsql');
        $this->assertStringContainsString('CREATE TABLE public.'.self::TABLE, $sql);

        $this->restore('real_pgsql', $sql, ['psql',
            '--host='.$connection['host'],
            '--port='.$connection['port'],
            '--username='.$connection['username'],
            '--dbname='.$connection['database'],
            '--no-password',
            '--quiet',
            '--set=ON_ERROR_STOP=1',
        ], ['PGPASSWORD' => $connection['password']]);

        $this->assertRestored('real_pgsql');
    }

    /**
     * Registers the connection from the environment and fills the test table.
     *
     * @return array{host: string, port: string, database: string, username: string, password: string}
     */
    private function configure(string $name, string $driver, string $prefix, string $port, string $user): array
    {
        $host = (string) getenv("DB_BACKUP_TEST_{$prefix}_HOST");

        if ($host === '') {
            $this->markTestSkipped("Set DB_BACKUP_TEST_{$prefix}_HOST to run this test against a real server.");
        }

        $connection = [
            'host' => $host,
            'port' => (string) (getenv("DB_BACKUP_TEST_{$prefix}_PORT") ?: $port),
            'database' => (string) (getenv("DB_BACKUP_TEST_{$prefix}_DATABASE") ?: 'db_backup_test'),
            'username' => (string) (getenv("DB_BACKUP_TEST_{$prefix}_USERNAME") ?: $user),
            'password' => (string) getenv("DB_BACKUP_TEST_{$prefix}_PASSWORD"),
        ];

        config()->set("database.connections.{$name}", $connection + [
            'driver' => $driver,
            'charset' => $driver === 'mysql' ? 'utf8mb4' : 'utf8',
            'prefix' => '',
        ]);

        $schema = DB::connection($name)->getSchemaBuilder();
        $schema->dropIfExists(self::TABLE);
        $schema->create(self::TABLE, static function ($table): void {
            $table->increments('id');
            $table->string('city');
            $table->integer('total');
        });

        foreach (self::CITIES as $i => $city) {
            DB::connection($name)->table(self::TABLE)->insert(['city' => $city, 'total' => ($i + 1) * 1000]);
        }

        return $connection;
    }

    /**
     * Runs db:backup, then returns the stored dump as plain SQL.
     */
    private function backUpAndRead(string $name): string
    {
        $this->artisan('db:backup', ['--connection' => $name])->assertSuccessful();

        $files = Storage::disk('backups')->allFiles();
        $this->assertCount(1, $files);
        $this->assertStringEndsWith('.sql.gz', $files[0]);

        $gz = $this->work.DIRECTORY_SEPARATOR.'restore.sql.gz';
        $plain = $this->work.DIRECTORY_SEPARATOR.'restore.sql';
        file_put_contents($gz, Storage::disk('backups')->get($files[0]));
        Gzip::decompress($gz, $plain);

        $sql = (string) file_get_contents($plain);
        unlink($gz);
        unlink($plain);

        return $sql;
    }

    /**
     * Drops the table, then feeds the dump to the database's own client.
     *
     * @param  array<int, string>  $command
     * @param  array<string, string>  $env
     */
    private function restore(string $name, string $sql, array $command, array $env): void
    {
        DB::connection($name)->getSchemaBuilder()->drop(self::TABLE);

        $result = Process::env($env)->input($sql)->timeout(120)->run($command);

        $this->assertTrue($result->successful(), $command[0].' failed: '.$result->errorOutput());
    }

    private function assertRestored(string $name): void
    {
        $rows = DB::connection($name)->table(self::TABLE)->orderBy('id')->get(['city', 'total']);

        $this->assertSame(self::CITIES, $rows->pluck('city')->all());
        $this->assertSame([1000, 2000, 3000], $rows->pluck('total')->map(static fn ($total): int => (int) $total)->all());
    }
}
