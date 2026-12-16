<?php

declare(strict_types=1);

namespace AsimCreative\DbBackup\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Throwable;

final class BackupFailed
{
    use Dispatchable;

    public function __construct(
        public readonly string $connection,
        public readonly string $disk,
        public readonly Throwable $exception,
    ) {}
}
