<?php

declare(strict_types=1);

namespace AsimCreative\DbBackup\Tests\Unit;

use AsimCreative\DbBackup\Backup;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

final class BackupTest extends TestCase
{
    public function test_filename_format(): void
    {
        $date = CarbonImmutable::parse('2026-12-16 03:04:05');

        $this->assertSame('mysql-2026-12-16-030405.sql.gz', Backup::filename('', 'mysql', $date, 'sql', true));
        $this->assertSame('shop_sqlite-2026-12-16-030405.sqlite', Backup::filename('shop_', 'sqlite', $date, 'sqlite', false));
    }

    public function test_it_parses_its_own_filenames(): void
    {
        $backup = Backup::fromPath('s3', 'db-backups/shop_mysql-2026-12-16-030405.sql.gz', 'shop_', 'mysql', 2048);

        $this->assertNotNull($backup);
        $this->assertSame('s3', $backup->disk);
        $this->assertSame('mysql', $backup->connection);
        $this->assertSame('2026-12-16 03:04:05', $backup->createdAt->format('Y-m-d H:i:s'));
        $this->assertTrue($backup->isCompressed());
        $this->assertSame('shop_mysql-2026-12-16-030405.sql.gz', $backup->filenameOnly());
        $this->assertSame('2.0 KB', $backup->humanSize());
    }

    public function test_it_ignores_files_that_are_not_backups_of_the_connection(): void
    {
        $this->assertNull(Backup::fromPath('local', 'mysql-2026-12-16-030405.sql.gz', '', 'pgsql'));
        $this->assertNull(Backup::fromPath('local', 'mysql-replica-2026-12-16-030405.sql.gz', '', 'mysql'));
        $this->assertNull(Backup::fromPath('local', 'mysql-2026-12-16.sql.gz', '', 'mysql'));
        $this->assertNull(Backup::fromPath('local', 'mysql-2026-12-16-030405.zip', '', 'mysql'));
        $this->assertNull(Backup::fromPath('local', 'mysql-2026-13-40-030405.sql', '', 'mysql'));
        $this->assertNull(Backup::fromPath('local', 'notes.txt', '', 'mysql'));
        $this->assertNotNull(Backup::fromPath('local', 'mysql-replica-2026-12-16-030405.sql', '', 'mysql-replica'));
    }

    public function test_human_size(): void
    {
        $date = CarbonImmutable::now();

        $this->assertSame('-', (new Backup('local', 'x', 'mysql', $date))->humanSize());
        $this->assertSame('512 B', (new Backup('local', 'x', 'mysql', $date, 512))->humanSize());
        $this->assertSame('1.5 MB', (new Backup('local', 'x', 'mysql', $date, 1572864))->humanSize());
        $this->assertSame('1.0 MB', (new Backup('local', 'x', 'mysql', $date, 1048575))->humanSize());
        $this->assertSame('1,023.9 KB', (new Backup('local', 'x', 'mysql', $date, 1048473))->humanSize());
    }
}
