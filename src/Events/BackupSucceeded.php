<?php

declare(strict_types=1);

namespace AsimCreative\DbBackup\Events;

use AsimCreative\DbBackup\Backup;
use Illuminate\Foundation\Events\Dispatchable;

final class BackupSucceeded
{
    use Dispatchable;

    public function __construct(
        public readonly Backup $backup,
        public readonly float $seconds,
    ) {}
}
