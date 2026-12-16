<?php

declare(strict_types=1);

namespace AsimCreative\DbBackup\Tests\Unit;

use AsimCreative\DbBackup\Dumpers\DumperFactory;
use AsimCreative\DbBackup\Dumpers\MySqlDumper;
use AsimCreative\DbBackup\Dumpers\PostgresDumper;
use AsimCreative\DbBackup\Dumpers\SqliteDumper;
use AsimCreative\DbBackup\Exceptions\BackupFailed;
use PHPUnit\Framework\TestCase;

final class DumperFactoryTest extends TestCase
{
    public function test_it_maps_drivers_to_dumpers(): void
    {
        $factory = new DumperFactory([]);

        $this->assertInstanceOf(MySqlDumper::class, $factory->for('mysql', ['driver' => 'mysql']));
        $this->assertInstanceOf(MySqlDumper::class, $factory->for('mariadb', ['driver' => 'mariadb']));
        $this->assertInstanceOf(PostgresDumper::class, $factory->for('pgsql', ['driver' => 'pgsql']));
        $this->assertInstanceOf(SqliteDumper::class, $factory->for('sqlite', ['driver' => 'sqlite']));
    }

    public function test_binaries_options_and_excluded_tables_come_from_config(): void
    {
        $factory = new DumperFactory([
            'exclude_tables' => ['jobs'],
            'dumpers' => [
                'mysql' => ['binary' => '/opt/mysql/bin/mysqldump', 'options' => ['--skip-comments']],
                'pgsql' => ['binary' => '/usr/lib/postgresql/17/bin/pg_dump', 'options' => []],
            ],
        ]);

        $mysql = $factory->for('mysql', ['driver' => 'mysql'])->buildCommand(['database' => 'app'], 'out.sql');
        $this->assertSame(['/opt/mysql/bin/mysqldump', '--skip-comments', '--ignore-table=app.jobs', '--result-file=out.sql', 'app'], $mysql);

        $pgsql = $factory->for('pgsql', ['driver' => 'pgsql'])->buildCommand(['database' => 'app'], 'out.sql');
        $this->assertSame('/usr/lib/postgresql/17/bin/pg_dump', $pgsql[0]);
        $this->assertContains('--exclude-table=jobs', $pgsql);
    }

    public function test_mariadb_defaults_to_mariadb_dump(): void
    {
        $command = (new DumperFactory([]))->for('mariadb', ['driver' => 'mariadb'])->buildCommand(['database' => 'app'], 'out.sql');

        $this->assertSame('mariadb-dump', $command[0]);
    }

    public function test_sqlite_strategy_comes_from_config(): void
    {
        $dumper = (new DumperFactory(['dumpers' => ['sqlite' => ['strategy' => 'cli']]]))->for('sqlite', ['driver' => 'sqlite']);

        $this->assertSame('sql', $dumper->extension());
    }

    public function test_unsupported_drivers_throw(): void
    {
        $this->expectException(BackupFailed::class);
        $this->expectExceptionMessage('[sqlsrv] driver');

        (new DumperFactory([]))->for('legacy', ['driver' => 'sqlsrv']);
    }
}
