<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Database connection
    |--------------------------------------------------------------------------
    |
    | Connection from config/database.php to back up. null uses the default
    | connection. Override per run with --connection.
    |
    */

    'connection' => env('DB_BACKUP_CONNECTION'),

    /*
    |--------------------------------------------------------------------------
    | Destination
    |--------------------------------------------------------------------------
    |
    | Any disk from config/filesystems.php: local, s3, ftp, sftp... Files are
    | named "{prefix}{connection}-{Y-m-d-His}.{ext}[.gz]" inside "path".
    |
    */

    'disk' => env('DB_BACKUP_DISK', 'local'),

    'path' => env('DB_BACKUP_PATH', 'db-backups'),

    'prefix' => env('DB_BACKUP_PREFIX', ''),

    'gzip' => (bool) env('DB_BACKUP_GZIP', true),

    // Seconds the dump tool may run before it is stopped.
    'timeout' => (int) env('DB_BACKUP_TIMEOUT', 3600),

    // Where the dump is written before it is compressed and uploaded.
    // null uses the system temp directory.
    'temp_directory' => env('DB_BACKUP_TEMP_DIRECTORY'),

    /*
    |--------------------------------------------------------------------------
    | Dump tools
    |--------------------------------------------------------------------------
    |
    | Binary names or full paths. "options" are added to every dump and
    | "exclude_tables" skips the data and structure of those tables.
    |
    | SQLite: the "copy" strategy takes a consistent snapshot with
    | VACUUM INTO through PDO and needs no extra tools. "cli" runs
    | "sqlite3 database .dump" and stores plain SQL.
    |
    */

    'dumpers' => [
        'mysql' => [
            'binary' => env('DB_BACKUP_MYSQLDUMP', 'mysqldump'),
            'options' => ['--single-transaction', '--quick', '--routines', '--triggers', '--no-tablespaces'],
        ],
        'mariadb' => [
            'binary' => env('DB_BACKUP_MARIADB_DUMP', 'mariadb-dump'),
            'options' => ['--single-transaction', '--quick', '--routines', '--triggers', '--no-tablespaces'],
        ],
        'pgsql' => [
            'binary' => env('DB_BACKUP_PG_DUMP', 'pg_dump'),
            'options' => ['--no-owner', '--no-privileges'],
        ],
        'sqlite' => [
            'strategy' => env('DB_BACKUP_SQLITE_STRATEGY', 'copy'),
            'binary' => env('DB_BACKUP_SQLITE3', 'sqlite3'),
        ],
    ],

    'exclude_tables' => [
        // 'sessions', 'cache', 'jobs',
    ],

    /*
    |--------------------------------------------------------------------------
    | Rotation
    |--------------------------------------------------------------------------
    |
    | db:backup:clean (and db:backup, when clean_after_backup is on) keeps the
    | newest backup of each of the last N days, ISO weeks and months that have
    | a backup. The newest backup is always kept. Set a value to 0 to skip
    | that bucket. Only files that match the backup name pattern of the
    | connection are ever deleted.
    |
    */

    'keep' => [
        'daily' => (int) env('DB_BACKUP_KEEP_DAILY', 7),
        'weekly' => (int) env('DB_BACKUP_KEEP_WEEKLY', 4),
        'monthly' => (int) env('DB_BACKUP_KEEP_MONTHLY', 6),
    ],

    'clean_after_backup' => (bool) env('DB_BACKUP_CLEAN', true),

    /*
    |--------------------------------------------------------------------------
    | Failure notifications
    |--------------------------------------------------------------------------
    |
    | When a backup fails a BackupFailed event is dispatched and, if any
    | route is set, a BackupFailedNotification is sent on demand.
    |
    */

    'notifications' => [
        'on_failure' => (bool) env('DB_BACKUP_NOTIFY', true),

        // One address or a comma separated list.
        'mail' => [
            'to' => env('DB_BACKUP_MAIL_TO'),
        ],

        // Swap in your own notification class (for Slack, Telegram...). It
        // receives the BackupFailed event in its constructor.
        'notification' => AsimCreative\DbBackup\Notifications\BackupFailedNotification::class,
    ],

];
