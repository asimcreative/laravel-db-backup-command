<?php

declare(strict_types=1);

namespace AsimCreative\DbBackup\Dumpers;

/**
 * mysqldump / mariadb-dump.
 *
 * The password goes into a temporary option file passed with
 * --defaults-extra-file, so it never shows up in the process list.
 */
final class MySqlDumper extends CommandDumper
{
    public function extension(): string
    {
        return 'sql';
    }

    public function dump(array $connection, string $destination): void
    {
        $password = self::string($connection, 'password');
        $optionFile = $password === null ? null : $this->writeOptionFile($password);

        try {
            $this->run($this->buildCommand($connection, $destination, $optionFile), [], $destination);
        } finally {
            if ($optionFile !== null && is_file($optionFile)) {
                unlink($optionFile);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $connection
     * @return array<int, string>
     */
    public function buildCommand(array $connection, string $destination, ?string $optionFile = null): array
    {
        $database = (string) ($connection['database'] ?? '');

        // --defaults-extra-file must be the first option.
        $command = [$this->binary];

        if ($optionFile !== null) {
            $command[] = '--defaults-extra-file='.$optionFile;
        }

        if (($socket = self::string($connection, 'unix_socket')) !== null) {
            $command[] = '--socket='.$socket;
        } else {
            if (($host = self::string($connection, 'host')) !== null) {
                $command[] = '--host='.$host;
            }

            if (($port = self::string($connection, 'port')) !== null) {
                $command[] = '--port='.$port;
            }
        }

        if (($user = self::string($connection, 'username')) !== null) {
            $command[] = '--user='.$user;
        }

        if (($charset = self::string($connection, 'charset')) !== null) {
            $command[] = '--default-character-set='.$charset;
        }

        array_push($command, ...$this->options);

        foreach ($this->excludeTables as $table) {
            $command[] = '--ignore-table='.$database.'.'.$table;
        }

        $command[] = '--result-file='.$destination;
        $command[] = $database;

        return $command;
    }

    /**
     * Contents of the [client] option file for a password.
     */
    public static function optionFileContents(string $password): string
    {
        return "[client]\npassword=\"".addcslashes($password, "\\\"")."\"\n";
    }

    private function writeOptionFile(string $password): string
    {
        $file = tempnam(sys_get_temp_dir(), 'dbbackup-my');
        file_put_contents($file, self::optionFileContents($password));
        chmod($file, 0600);

        return $file;
    }
}
