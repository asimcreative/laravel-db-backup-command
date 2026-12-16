<?php

declare(strict_types=1);

namespace AsimCreative\DbBackup\Events;

use Throwable;

final class BackupFailed
{
    public function __construct(
        public readonly string $connection,
        public readonly string $disk,
        public readonly Throwable $exception,
    ) {}
}
