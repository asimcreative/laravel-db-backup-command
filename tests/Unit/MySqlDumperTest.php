<?php

declare(strict_types=1);

namespace AsimCreative\DbBackup\Tests\Unit;

use AsimCreative\DbBackup\Dumpers\MySqlDumper;
use PHPUnit\Framework\TestCase;

final class MySqlDumperTest extends TestCase
{
    private const CONNECTION = [
        'driver' => 'mysql',
        'host' => '127.0.0.1',
        'port' => '3306',
        'database' => 'shop',
        'username' => 'forge',
        'password' => 'p@ss"word',
        'charset' => 'utf8mb4',
        'unix_socket' => '',
    ];

    public function test_it_builds_a_full_command(): void
    {
        $dumper = new MySqlDumper('mysqldump', ['--single-transaction', '--quick'], ['sessions', 'cache']);

        $this->assertSame([
            'mysqldump',
            '--defaults-extra-file=/tmp/my.cnf',
            '--host=127.0.0.1',
            '--port=3306',
            '--user=forge',
            '--default-character-set=utf8mb4',
            '--single-transaction',
            '--quick',
            '--ignore-table=shop.sessions',
            '--ignore-table=shop.cache',
            '--result-file=/tmp/dump.sql',
            'shop',
        ], $dumper->buildCommand(self::CONNECTION, '/tmp/dump.sql', '/tmp/my.cnf'));
    }

    public function test_the_password_is_never_an_argument(): void
    {
        $command = (new MySqlDumper('mysqldump'))->buildCommand(self::CONNECTION, '/tmp/dump.sql', '/tmp/my.cnf');

        foreach ($command as $argument) {
            $this->assertStringNotContainsString('p@ss', $argument);
        }
    }

    public function test_a_socket_replaces_host_and_port(): void
    {
        $connection = ['unix_socket' => '/var/run/mysqld/mysqld.sock'] + self::CONNECTION;

        $command = (new MySqlDumper('mysqldump'))->buildCommand($connection, 'out.sql');

        $this->assertContains('--socket=/var/run/mysqld/mysqld.sock', $command);
        $this->assertNotContains('--host=127.0.0.1', $command);
        $this->assertNotContains('--port=3306', $command);
    }

    public function test_without_an_option_file_and_with_minimal_config(): void
    {
        $command = (new MySqlDumper('/usr/bin/mariadb-dump'))->buildCommand(['database' => 'app'], 'out.sql');

        $this->assertSame(['/usr/bin/mariadb-dump', '--result-file=out.sql', 'app'], $command);
    }

    public function test_read_write_host_arrays_use_the_first_host(): void
    {
        $connection = ['host' => ['10.0.0.1', '10.0.0.2']] + self::CONNECTION;

        $this->assertContains('--host=10.0.0.1', (new MySqlDumper('mysqldump'))->buildCommand($connection, 'out.sql'));
    }

    public function test_option_file_escapes_quotes_and_backslashes(): void
    {
        $this->assertSame("[client]\npassword=\"a\\\"b\\\\c\"\n", MySqlDumper::optionFileContents('a"b\\c'));
    }

    public function test_extension_is_sql(): void
    {
        $this->assertSame('sql', (new MySqlDumper('mysqldump'))->extension());
    }
}
