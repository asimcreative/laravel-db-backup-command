<?php

declare(strict_types=1);

namespace AsimCreative\DbBackup\Dumpers;

interface Dumper
{
    /**
     * File extension of the dump before compression ("sql" or "sqlite").
     */
    public function extension(): string;

    /**
     * Write a dump of the connection to $destination.
     *
     * @param  array<string, mixed>  $connection  Connection config from config/database.php
     *
     * @throws \AsimCreative\DbBackup\Exceptions\BackupFailed
     */
    public function dump(array $connection, string $destination): void;
}
