<?php

declare(strict_types=1);

namespace AsimCreative\DbBackup\Tests\Feature;

use AsimCreative\DbBackup\Tests\TestCase;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * The dump holds the whole database, so while it waits on the server it must
 * not be readable by other accounts (shared hosting).
 */
final class TemporaryFilePermissionsTest extends TestCase
{
    public function test_the_dump_is_written_to_a_private_directory_with_owner_only_permissions(): void
    {
        $work = $this->temporaryDirectory();
        $database = $work.DIRECTORY_SEPARATOR.'shop.sqlite';
        touch($database);

        config()->set('database.connections.shop', ['driver' => 'sqlite', 'database' => $database, 'prefix' => '']);
        config()->set('db-backup.connection', 'shop');
        config()->set('db-backup.disk', 'backups');
        config()->set('db-backup.temp_directory', $work);

        DB::connection('shop')->statement('CREATE TABLE orders (id INTEGER PRIMARY KEY, total INTEGER)');
        DB::connection('shop')->table('orders')->insert(['total' => 2500]);

        $fake = Storage::fake('backups');
        $seen = new \ArrayObject;

        $spy = new class($fake->getDriver(), $fake->getAdapter(), $fake->getConfig(), $seen) extends FilesystemAdapter
        {
            public function __construct($driver, $adapter, array $config, private \ArrayObject $seen)
            {
                parent::__construct($driver, $adapter, $config);
            }

            public function writeStream($path, $resource, array $options = [])
            {
                $file = stream_get_meta_data($resource)['uri'];
                clearstatcache();
                $this->seen['file'] = $file;
                $this->seen['file_mode'] = fileperms($file) & 0777;
                $this->seen['dir_mode'] = fileperms(dirname($file)) & 0777;

                return parent::writeStream($path, $resource, $options);
            }
        };

        Storage::set('backups', $spy);

        $this->manager()->backup();
        DB::purge('shop');

        $this->assertArrayHasKey('file', $seen);
        $directory = dirname($seen['file']);

        // A fresh sub-directory of the temp directory, not the shared temp directory itself.
        $this->assertNotSame(realpath($work), realpath($directory) ?: $directory);
        $this->assertSame(realpath($work), realpath(dirname($directory)));

        if (DIRECTORY_SEPARATOR === '/') {
            $this->assertSame(0700, $seen['dir_mode'], 'temp directory must be 0700');
            $this->assertSame(0600, $seen['file_mode'], 'temp dump must be 0600');
        }

        // Everything is removed afterwards, including the private directory.
        $this->assertSame(['shop.sqlite'], array_map('basename', glob($work.DIRECTORY_SEPARATOR.'*') ?: []));
    }
}
