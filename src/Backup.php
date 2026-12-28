<?php

declare(strict_types=1);

namespace AsimCreative\DbBackup;

use Carbon\CarbonImmutable;
use DateTimeImmutable;
use DateTimeInterface;

/**
 * A backup file on a disk.
 */
final class Backup
{
    public const DATE_FORMAT = 'Y-m-d-His';

    public function __construct(
        public readonly string $disk,
        public readonly string $path,
        public readonly string $connection,
        public readonly CarbonImmutable $createdAt,
        public readonly ?int $size = null,
    ) {}

    /**
     * "{prefix}{connection}-{Y-m-d-His}.{extension}[.gz]"
     */
    public static function filename(string $prefix, string $connection, DateTimeInterface $date, string $extension, bool $gzip): string
    {
        return $prefix.$connection.'-'.$date->format(self::DATE_FORMAT).'.'.$extension.($gzip ? '.gz' : '');
    }

    /**
     * Parse a path written by filename(); null when it is not one of ours.
     */
    public static function fromPath(string $disk, string $path, string $prefix, string $connection, ?int $size = null): ?self
    {
        $pattern = '/^'.preg_quote($prefix.$connection, '/').'-(\d{4}-\d{2}-\d{2}-\d{6})\.(sql|sqlite)(\.gz)?$/';

        if (preg_match($pattern, basename($path), $matches) !== 1) {
            return null;
        }

        $date = DateTimeImmutable::createFromFormat('!'.self::DATE_FORMAT, $matches[1]);

        // Rejects overflowing values such as month 13.
        if ($date === false || $date->format(self::DATE_FORMAT) !== $matches[1]) {
            return null;
        }

        return new self($disk, $path, $connection, CarbonImmutable::instance($date), $size);
    }

    public function filenameOnly(): string
    {
        return basename($this->path);
    }

    public function isCompressed(): bool
    {
        return str_ends_with($this->path, '.gz');
    }

    public function humanSize(): string
    {
        if ($this->size === null) {
            return '-';
        }

        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $size = (float) $this->size;
        $unit = 0;

        while ($size >= 1024 && $unit < count($units) - 1) {
            $size /= 1024;
            $unit++;
        }

        // 1023.96 KB would print as 1,024.0 KB: move up to the next unit instead.
        if ($unit > 0 && $unit < count($units) - 1 && round($size, 1) >= 1024) {
            $size /= 1024;
            $unit++;
        }

        return $unit === 0 ? $this->size.' B' : number_format($size, 1).' '.$units[$unit];
    }
}
