<?php

declare(strict_types=1);

namespace AsimCreative\DbBackup\Dumpers;

/**
 * pg_dump in plain SQL format. The password is passed in the PGPASSWORD
 * environment variable of the child process only.
 */
final class PostgresDumper extends CommandDumper
{
    public function extension(): string
    {
        return 'sql';
    }

    public function dump(array $connection, string $destination): void
    {
        $this->run($this->buildCommand($connection, $destination), $this->environment($connection), $destination);
    }

    /**
     * @param  array<string, mixed>  $connection
     * @return array<int, string>
     */
    public function buildCommand(array $connection, string $destination): array
    {
        $command = [$this->binary];

        if (($host = self::string($connection, 'host')) !== null) {
            $command[] = '--host='.$host;
        }

        if (($port = self::string($connection, 'port')) !== null) {
            $command[] = '--port='.$port;
        }

        if (($user = self::string($connection, 'username')) !== null) {
            $command[] = '--username='.$user;
        }

        $command[] = '--no-password';

        array_push($command, ...$this->options);

        foreach ($this->excludeTables as $table) {
            $command[] = '--exclude-table='.$table;
        }

        $command[] = '--file='.$destination;
        $command[] = '--dbname='.(string) ($connection['database'] ?? '');

        return $command;
    }

    /**
     * @param  array<string, mixed>  $connection
     * @return array<string, string>
     */
    public function environment(array $connection): array
    {
        $environment = [];

        if (($password = self::string($connection, 'password')) !== null) {
            $environment['PGPASSWORD'] = $password;
        }

        if (($sslmode = self::string($connection, 'sslmode')) !== null) {
            $environment['PGSSLMODE'] = $sslmode;
        }

        return $environment;
    }
}
