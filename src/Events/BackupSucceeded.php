<?php

declare(strict_types=1);

namespace AsimCreative\DbBackup\Events;

use AsimCreative\DbBackup\Backup;

final class BackupSucceeded
{
    public function __construct(
        public readonly Backup $backup,
        public readonly float $seconds,
    ) {}
}
