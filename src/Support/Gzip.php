<?php

declare(strict_types=1);

namespace AsimCreative\DbBackup\Support;

use AsimCreative\DbBackup\Exceptions\BackupFailed;

/**
 * Streamed gzip through ext-zlib, so large dumps never sit in memory and no
 * gzip binary is needed.
 */
final class Gzip
{
    private const CHUNK = 1048576;

    public static function compress(string $source, string $destination, int $level = 6): void
    {
        $in = fopen($source, 'rb');
        $out = gzopen($destination, 'wb'.max(1, min(9, $level)));

        if ($in === false || $out === false) {
            throw BackupFailed::because("Could not compress [{$source}].");
        }

        try {
            while (! feof($in)) {
                $chunk = fread($in, self::CHUNK);

                if ($chunk === false) {
                    throw BackupFailed::because("Could not read [{$source}].");
                }

                if ($chunk !== '' && gzwrite($out, $chunk) === false) {
                    throw BackupFailed::because("Could not write [{$destination}].");
                }
            }
        } finally {
            fclose($in);
            gzclose($out);
        }
    }

    public static function decompress(string $source, string $destination): void
    {
        $in = gzopen($source, 'rb');
        $out = fopen($destination, 'wb');

        if ($in === false || $out === false) {
            throw BackupFailed::because("Could not decompress [{$source}].");
        }

        try {
            while (! gzeof($in)) {
                fwrite($out, (string) gzread($in, self::CHUNK));
            }
        } finally {
            gzclose($in);
            fclose($out);
        }
    }
}
