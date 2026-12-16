<?php

declare(strict_types=1);

namespace AsimCreative\DbBackup\Dumpers;

use AsimCreative\DbBackup\Exceptions\BackupFailed;
use Illuminate\Support\Facades\Process;

/**
 * Base for dumpers that run a native tool. The tool is started with an
 * argument array, never through a shell, so values need no escaping.
 */
abstract class CommandDumper implements Dumper
{
    /**
     * @param  array<int, string>  $options  Extra arguments added to every dump
     * @param  array<int, string>  $excludeTables
     */
    public function __construct(
        protected readonly string $binary,
        protected readonly array $options = [],
        protected readonly array $excludeTables = [],
        protected readonly int $timeout = 3600,
    ) {}

    /**
     * @param  array<int, string>  $command
     * @param  array<string, string>  $environment
     */
    protected function run(array $command, array $environment, string $destination): void
    {
        $result = Process::timeout($this->timeout)
            ->env($environment)
            ->run($command);

        if ($result->failed()) {
            throw BackupFailed::dumpToolFailed(basename($this->binary), (int) $result->exitCode(), $result->errorOutput());
        }

        clearstatcache(true, $destination);

        if (! is_file($destination) || filesize($destination) === 0) {
            throw BackupFailed::emptyDump(basename($this->binary));
        }
    }

    /**
     * @param  array<string, mixed>  $connection
     */
    protected static function string(array $connection, string $key): ?string
    {
        $value = $connection[$key] ?? null;

        if (is_array($value)) {
            $value = $value[0] ?? null;
        }

        return is_scalar($value) && (string) $value !== '' ? (string) $value : null;
    }
}
