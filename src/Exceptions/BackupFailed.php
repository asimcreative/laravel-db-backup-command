<?php

declare(strict_types=1);

namespace AsimCreative\DbBackup\Exceptions;

use RuntimeException;

final class BackupFailed extends RuntimeException
{
    public static function unsupportedDriver(string $connection, string $driver): self
    {
        return new self("Connection [{$connection}] uses the [{$driver}] driver, which db:backup does not support. Supported drivers: mysql, mariadb, pgsql, sqlite.");
    }

    public static function unknownConnection(string $connection): self
    {
        return new self("Database connection [{$connection}] is not configured.");
    }

    public static function dumpToolFailed(string $tool, int $exitCode, string $error): self
    {
        $error = trim($error);

        return new self(sprintf('%s exited with code %d%s', $tool, $exitCode, $error === '' ? '.' : ': '.$error));
    }

    public static function emptyDump(string $tool): self
    {
        return new self("{$tool} finished but did not write a dump file.");
    }

    public static function uploadFailed(string $disk, string $path): self
    {
        return new self("Could not write [{$path}] to the [{$disk}] disk.");
    }

    public static function rotationFailed(string $disk): self
    {
        return new self("Could not delete every old backup on the [{$disk}] disk. Check that the disk allows deleting files.");
    }

    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
