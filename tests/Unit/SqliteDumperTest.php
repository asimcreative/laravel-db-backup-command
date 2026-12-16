<?php

declare(strict_types=1);

namespace AsimCreative\DbBackup\Tests\Unit;

use AsimCreative\DbBackup\Dumpers\SqliteDumper;
use AsimCreative\DbBackup\Exceptions\BackupFailed;
use PHPUnit\Framework\TestCase;

final class SqliteDumperTest extends TestCase
{
    public function test_cli_command_and_extensions(): void
    {
        $this->assertSame(['sqlite3', '/data/app.sqlite', '.dump'], (new SqliteDumper('cli'))->buildCommand('/data/app.sqlite'));
        $this->assertSame('sql', (new SqliteDumper('cli'))->extension());
        $this->assertSame('sqlite', (new SqliteDumper)->extension());
    }

    public function test_unknown_strategy_is_rejected(): void
    {
        $this->expectException(BackupFailed::class);

        new SqliteDumper('rsync');
    }

    public function test_in_memory_databases_are_rejected(): void
    {
        $this->expectExceptionMessage('in-memory');

        (new SqliteDumper)->dump(['database' => ':memory:'], 'out.sqlite');
    }

    public function test_missing_files_are_rejected(): void
    {
        $this->expectExceptionMessage('does not exist');

        (new SqliteDumper)->dump(['database' => __DIR__.'/missing.sqlite'], 'out.sqlite');
    }
}
