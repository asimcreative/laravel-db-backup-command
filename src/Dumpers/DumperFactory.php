<?php

declare(strict_types=1);

namespace AsimCreative\DbBackup\Dumpers;

use AsimCreative\DbBackup\Exceptions\BackupFailed;

/**
 * Picks the dumper for a connection's driver.
 */
final class DumperFactory
{
    /**
     * @param  array<string, mixed>  $config  The db-backup config array
     */
    public function __construct(private readonly array $config) {}

    /**
     * @param  array<string, mixed>  $connection
     */
    public function for(string $name, array $connection): Dumper
    {
        $driver = (string) ($connection['driver'] ?? '');
        $timeout = (int) ($this->config['timeout'] ?? 3600);
        $exclude = array_values(array_map('strval', (array) ($this->config['exclude_tables'] ?? [])));

        return match ($driver) {
            'mysql', 'mariadb' => new MySqlDumper(
                $this->binary($driver, $driver === 'mariadb' ? 'mariadb-dump' : 'mysqldump'),
                $this->options($driver),
                $exclude,
                $timeout,
            ),
            'pgsql' => new PostgresDumper(
                $this->binary('pgsql', 'pg_dump'),
                $this->options('pgsql'),
                $exclude,
                $timeout,
            ),
            'sqlite' => new SqliteDumper(
                (string) ($this->config['dumpers']['sqlite']['strategy'] ?? SqliteDumper::STRATEGY_COPY),
                $this->binary('sqlite', 'sqlite3'),
                $timeout,
            ),
            default => throw BackupFailed::unsupportedDriver($name, $driver === '' ? 'unknown' : $driver),
        };
    }

    private function binary(string $driver, string $default): string
    {
        $binary = $this->config['dumpers'][$driver]['binary'] ?? null;

        return is_string($binary) && $binary !== '' ? $binary : $default;
    }

    /**
     * @return array<int, string>
     */
    private function options(string $driver): array
    {
        return array_values(array_map('strval', (array) ($this->config['dumpers'][$driver]['options'] ?? [])));
    }
}
