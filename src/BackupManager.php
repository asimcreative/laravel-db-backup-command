<?php

declare(strict_types=1);

namespace AsimCreative\DbBackup;

use AsimCreative\DbBackup\Dumpers\DumperFactory;
use AsimCreative\DbBackup\Events\BackupFailed as BackupFailedEvent;
use AsimCreative\DbBackup\Events\BackupSucceeded;
use AsimCreative\DbBackup\Exceptions\BackupFailed;
use AsimCreative\DbBackup\Notifications\BackupFailedNotification;
use AsimCreative\DbBackup\Support\Gzip;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Contracts\Filesystem\Factory as FilesystemFactory;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Collection;
use Illuminate\Support\ConfigurationUrlParser;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Throwable;

final class BackupManager
{
    public function __construct(
        private readonly Config $config,
        private readonly FilesystemFactory $filesystem,
        private readonly Dispatcher $events,
    ) {}

    /**
     * Dump, compress and upload one connection.
     *
     * @throws BackupFailed
     */
    public function backup(?string $connection = null, ?string $disk = null, ?bool $gzip = null): Backup
    {
        $connection ??= $this->defaultConnection();
        $disk ??= $this->defaultDisk();
        $gzip ??= (bool) $this->option('gzip', true);

        $started = microtime(true);
        $temporary = [];
        $workspace = null;

        // Dumps hold the whole database: files created while backing up
        // (including those written by mysqldump / pg_dump, which inherit the
        // umask) must be readable by the owner only.
        $previousUmask = umask(0077);

        try {
            $settings = $this->connectionConfig($connection);
            $dumper = (new DumperFactory((array) $this->config->get('db-backup', [])))->for($connection, $settings);

            $workspace = $this->privateDirectory();
            $base = $workspace.DIRECTORY_SEPARATOR.'db-backup-'.Str::random(16);
            $dumpFile = $temporary[] = $base.'.'.$dumper->extension();
            $dumper->dump($settings, $dumpFile);
            @chmod($dumpFile, 0600);

            $upload = $dumpFile;

            if ($gzip) {
                $upload = $temporary[] = $dumpFile.'.gz';
                Gzip::compress($dumpFile, $upload);
                @chmod($upload, 0600);
            }

            $now = Date::now()->toImmutable();
            $path = $this->directory().Backup::filename($this->prefix(), $connection, $now, $dumper->extension(), $gzip);
            $this->upload($disk, $path, $upload);

            $backup = new Backup($disk, $path, $connection, $now, (int) filesize($upload));
        } catch (Throwable $e) {
            $this->failed($connection, $disk, $e);

            throw $e instanceof BackupFailed ? $e : BackupFailed::because($e->getMessage());
        } finally {
            foreach ($temporary as $file) {
                if (is_file($file)) {
                    @unlink($file);
                }
            }

            if ($workspace !== null && is_dir($workspace)) {
                @rmdir($workspace);
            }

            umask($previousUmask);
        }

        $this->events->dispatch(new BackupSucceeded($backup, microtime(true) - $started));

        return $backup;
    }

    /**
     * Backups of a connection on a disk, newest first.
     *
     * @return Collection<int, Backup>
     */
    public function list(?string $connection = null, ?string $disk = null): Collection
    {
        $connection ??= $this->defaultConnection();
        $disk ??= $this->defaultDisk();
        $storage = $this->disk($disk);
        $directory = rtrim($this->directory(), '/');

        if ($directory !== '' && ! $storage->directoryExists($directory)) {
            return new Collection;
        }

        return (new Collection($storage->files($directory)))
            ->map(fn (string $path): ?Backup => Backup::fromPath($disk, $path, $this->prefix(), $connection))
            ->filter()
            ->map(fn (Backup $backup): Backup => new Backup($disk, $backup->path, $connection, $backup->createdAt, $storage->size($backup->path)))
            ->sortByDesc(fn (Backup $backup): string => $backup->createdAt->format(Backup::DATE_FORMAT).$backup->path)
            ->values();
    }

    /**
     * Apply the rotation policy and delete the backups it does not keep.
     *
     * @return array{keep: list<Backup>, delete: list<Backup>}
     *
     * @throws BackupFailed When the disk could not delete every old backup
     */
    public function clean(?string $connection = null, ?string $disk = null, ?RotationPolicy $policy = null, bool $dryRun = false): array
    {
        $disk ??= $this->defaultDisk();
        $policy ??= $this->policy();

        $result = $policy->apply($this->list($connection, $disk));

        if (! $dryRun && $result['delete'] !== []) {
            $paths = array_map(static fn (Backup $backup): string => $backup->path, $result['delete']);

            // Disks with "throw" => false, the Laravel default, report a
            // failed delete only through the return value.
            if ($this->disk($disk)->delete($paths) === false) {
                throw BackupFailed::rotationFailed($disk);
            }
        }

        return $result;
    }

    public function policy(): RotationPolicy
    {
        return RotationPolicy::fromConfig((array) $this->option('keep', []));
    }

    public function defaultConnection(): string
    {
        $connection = $this->option('connection');

        return is_string($connection) && $connection !== ''
            ? $connection
            : (string) $this->config->get('database.default');
    }

    public function defaultDisk(): string
    {
        return (string) $this->option('disk', 'local');
    }

    public function shouldCleanAfterBackup(): bool
    {
        return (bool) $this->option('clean_after_backup', true);
    }

    /**
     * @return array<string, mixed>
     */
    private function connectionConfig(string $connection): array
    {
        $settings = $this->config->get("database.connections.{$connection}");

        if (! is_array($settings)) {
            throw BackupFailed::unknownConnection($connection);
        }

        // DB_URL ("url") wins over the single settings, as in Laravel's own
        // DatabaseManager. Otherwise the dump would use the default host.
        $settings = (new ConfigurationUrlParser)->parseConfiguration($settings);

        // Use the write host when read/write splitting is configured.
        if (isset($settings['write']) && is_array($settings['write'])) {
            $settings = array_merge($settings, $settings['write']);
        }

        return $settings;
    }

    private function upload(string $disk, string $path, string $file): void
    {
        $stream = fopen($file, 'rb');

        if ($stream === false) {
            throw BackupFailed::because("Could not read [{$file}].");
        }

        try {
            $written = $this->disk($disk)->writeStream($path, $stream);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }

        if ($written === false) {
            throw BackupFailed::uploadFailed($disk, $path);
        }
    }

    private function failed(string $connection, string $disk, Throwable $exception): void
    {
        $event = new BackupFailedEvent($connection, $disk, $exception);

        $this->events->dispatch($event);

        if (! $this->option('notifications.on_failure', true)) {
            return;
        }

        $to = $this->option('notifications.mail.to');
        $recipients = array_values(array_filter(array_map('trim', is_array($to) ? $to : explode(',', (string) $to))));

        if ($recipients === []) {
            return;
        }

        $class = $this->option('notifications.notification', BackupFailedNotification::class);

        try {
            Notification::route('mail', $recipients)->notify(new $class($event));
        } catch (Throwable $notificationError) {
            // A broken mail setup must not hide the backup error itself.
            if (app()->bound(ExceptionHandler::class)) {
                app(ExceptionHandler::class)->report($notificationError);
            }
        }
    }

    private function disk(string $disk): Filesystem
    {
        return $this->filesystem->disk($disk);
    }

    private function directory(): string
    {
        $path = trim(str_replace('\\', '/', (string) $this->option('path', '')), '/');

        return $path === '' ? '' : $path.'/';
    }

    private function prefix(): string
    {
        return (string) $this->option('prefix', '');
    }

    private function temporaryDirectory(): string
    {
        $directory = $this->option('temp_directory');
        $directory = is_string($directory) && $directory !== '' ? $directory : sys_get_temp_dir();

        if (! is_dir($directory) && ! @mkdir($directory, 0700, true) && ! is_dir($directory)) {
            throw BackupFailed::because("Temporary directory [{$directory}] cannot be created.");
        }

        return rtrim($directory, '/\\');
    }

    /**
     * A fresh directory only the current user can enter, so other accounts
     * on a shared server cannot read the dump while it is being written.
     */
    private function privateDirectory(): string
    {
        $directory = $this->temporaryDirectory().DIRECTORY_SEPARATOR.'db-backup-'.Str::random(16);

        if (! @mkdir($directory, 0700) && ! is_dir($directory)) {
            throw BackupFailed::because("Temporary directory [{$directory}] cannot be created.");
        }

        @chmod($directory, 0700);

        return $directory;
    }

    private function option(string $key, mixed $default = null): mixed
    {
        return $this->config->get("db-backup.{$key}", $default);
    }
}
