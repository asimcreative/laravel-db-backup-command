<?php

declare(strict_types=1);

namespace AsimCreative\DbBackup\Dumpers;

use AsimCreative\DbBackup\Exceptions\BackupFailed;
use Illuminate\Support\Facades\Process;
use PDO;
use Throwable;

/**
 * SQLite backups.
 *
 * "copy" (default): VACUUM INTO through PDO writes a consistent, compacted
 * copy of the database file, even while the app is writing to it. Needs
 * SQLite 3.27+ and no extra tools.
 *
 * "cli": runs "sqlite3 database .dump" and stores plain SQL.
 */
final class SqliteDumper implements Dumper
{
    public const STRATEGY_COPY = 'copy';

    public const STRATEGY_CLI = 'cli';

    public function __construct(
        private readonly string $strategy = self::STRATEGY_COPY,
        private readonly string $binary = 'sqlite3',
        private readonly int $timeout = 3600,
    ) {
        if (! in_array($strategy, [self::STRATEGY_COPY, self::STRATEGY_CLI], true)) {
            throw BackupFailed::because("Unknown SQLite backup strategy [{$strategy}]. Use \"copy\" or \"cli\".");
        }
    }

    public function extension(): string
    {
        return $this->strategy === self::STRATEGY_CLI ? 'sql' : 'sqlite';
    }

    public function dump(array $connection, string $destination): void
    {
        $database = $this->databasePath($connection);

        if ($this->strategy === self::STRATEGY_CLI) {
            $this->dumpWithCli($database, $destination);
        } else {
            $this->copy($database, $destination);
        }

        clearstatcache(true, $destination);

        if (! is_file($destination) || filesize($destination) === 0) {
            throw BackupFailed::emptyDump($this->strategy === self::STRATEGY_CLI ? basename($this->binary) : 'VACUUM INTO');
        }
    }

    /**
     * @return array<int, string>
     */
    public function buildCommand(string $database): array
    {
        return [$this->binary, $database, '.dump'];
    }

    /**
     * @param  array<string, mixed>  $connection
     */
    private function databasePath(array $connection): string
    {
        $database = (string) ($connection['database'] ?? '');

        if ($database === '' || $database === ':memory:' || str_contains($database, 'mode=memory')) {
            throw BackupFailed::because('An in-memory SQLite database cannot be backed up.');
        }

        if (! is_file($database)) {
            throw BackupFailed::because("SQLite database file [{$database}] does not exist.");
        }

        return $database;
    }

    private function copy(string $database, string $destination): void
    {
        if (is_file($destination)) {
            unlink($destination);
        }

        try {
            $pdo = new PDO('sqlite:'.$database, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            $pdo->exec('VACUUM INTO '.$pdo->quote($destination));
        } catch (Throwable $e) {
            throw BackupFailed::because('SQLite VACUUM INTO failed: '.$e->getMessage());
        } finally {
            $pdo = null;
        }
    }

    private function dumpWithCli(string $database, string $destination): void
    {
        $handle = fopen($destination, 'wb');

        if ($handle === false) {
            throw BackupFailed::because("Cannot write to [{$destination}].");
        }

        try {
            $result = Process::timeout($this->timeout)->run(
                $this->buildCommand($database),
                static function (string $type, string $output) use ($handle): void {
                    if ($type === 'out') {
                        fwrite($handle, $output);
                    }
                },
            );
        } finally {
            fclose($handle);
        }

        if ($result->failed()) {
            throw BackupFailed::dumpToolFailed(basename($this->binary), (int) $result->exitCode(), $result->errorOutput());
        }
    }
}
