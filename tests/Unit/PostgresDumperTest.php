<?php

declare(strict_types=1);

namespace AsimCreative\DbBackup\Tests\Unit;

use AsimCreative\DbBackup\Dumpers\PostgresDumper;
use PHPUnit\Framework\TestCase;

final class PostgresDumperTest extends TestCase
{
    private const CONNECTION = [
        'driver' => 'pgsql',
        'host' => 'db.example.com',
        'port' => 5432,
        'database' => 'shop',
        'username' => 'postgres',
        'password' => 'secret',
        'sslmode' => 'require',
    ];

    public function test_it_builds_a_full_command(): void
    {
        $dumper = new PostgresDumper('pg_dump', ['--no-owner', '--no-privileges'], ['sessions']);

        $this->assertSame([
            'pg_dump',
            '--host=db.example.com',
            '--port=5432',
            '--username=postgres',
            '--no-password',
            '--no-owner',
            '--no-privileges',
            '--exclude-table=sessions',
            '--file=/tmp/dump.sql',
            '--dbname=shop',
        ], $dumper->buildCommand(self::CONNECTION, '/tmp/dump.sql'));
    }

    public function test_password_and_ssl_mode_go_into_the_environment(): void
    {
        $dumper = new PostgresDumper('pg_dump');

        $this->assertSame(['PGPASSWORD' => 'secret', 'PGSSLMODE' => 'require'], $dumper->environment(self::CONNECTION));
        $this->assertSame([], $dumper->environment(['database' => 'shop']));

        foreach ($dumper->buildCommand(self::CONNECTION, 'out.sql') as $argument) {
            $this->assertStringNotContainsString('secret', $argument);
        }
    }

    public function test_minimal_config(): void
    {
        $this->assertSame(
            ['pg_dump', '--no-password', '--file=out.sql', '--dbname=app'],
            (new PostgresDumper('pg_dump'))->buildCommand(['database' => 'app'], 'out.sql'),
        );
    }
}
