# Laravel DB Backup Command: php artisan db:backup for MySQL, PostgreSQL and SQLite

Laravel DB Backup Command is a free, open-source package for Laravel 12 and 13 that backs up your database with one artisan command: `php artisan db:backup` dumps MySQL, MariaDB, PostgreSQL or SQLite with the native dump tool, gzips it, stores it on any filesystem disk (local, S3, FTP, SFTP, Spaces, R2) and rotates old backups with a daily/weekly/monthly policy, with an email when a backup fails. It is built by [Muhammad Asim Saleem](https://www.asimsaleem.dev).

[![CI](https://github.com/asimcreative/laravel-db-backup-command/actions/workflows/ci.yml/badge.svg)](https://github.com/asimcreative/laravel-db-backup-command/actions/workflows/ci.yml) [![Latest Version](https://img.shields.io/packagist/v/asimcreative/laravel-db-backup-command.svg)](https://packagist.org/packages/asimcreative/laravel-db-backup-command) [![Total Downloads](https://img.shields.io/packagist/dt/asimcreative/laravel-db-backup-command.svg)](https://packagist.org/packages/asimcreative/laravel-db-backup-command) [![PHP 8.2+](https://img.shields.io/badge/PHP-8.2%2B-777BB4?style=flat-square&logo=php&logoColor=white)](https://www.php.net) [![Laravel](https://img.shields.io/badge/laravel-12.x%20%7C%2013.x-FF2D20?style=flat-square&logo=laravel&logoColor=white)](https://laravel.com) [![License: MIT](https://img.shields.io/badge/license-MIT-blue.svg?style=flat-square)](LICENSE)

```bash
composer require asimcreative/laravel-db-backup-command
```

```bash
php artisan db:backup                       # dump, gzip, upload, rotate
php artisan db:backup:list                  # what is on the disk
php artisan db:backup:clean --dry-run       # what rotation would delete
```

## Features

- `db:backup` for **MySQL** (`mysqldump`), **MariaDB** (`mariadb-dump`), **PostgreSQL** (`pg_dump`) and **SQLite** (`VACUUM INTO` snapshot or `sqlite3 .dump`)
- Passwords never appear in the process list: an option file for MySQL, `PGPASSWORD` for PostgreSQL
- Streamed gzip through PHP's zlib, so no `gzip` binary is needed and large dumps never sit in memory
- Stores on **any Laravel filesystem disk**, with a folder and filename prefix
- Grandfather-father-son rotation: keep the newest backup of the last N days, weeks and months
- `db:backup:list` and `db:backup:clean` (with `--dry-run`); only files that match the backup name pattern are ever deleted
- Failure email to one or more addresses, plus `BackupSucceeded` / `BackupFailed` events for your own alerts
- Excluded tables, extra dump options, custom binary paths, timeouts
- Works on Linux, macOS and Windows servers; Laravel 12 and 13, PHP 8.2+

## Requirements

- PHP 8.2+ with `ext-zlib`
- The dump tool for your database on the server's `PATH` (or a full path in the config):
  - MySQL: `mysqldump` (`apt install mysql-client` / `default-mysql-client`)
  - MariaDB: `mariadb-dump` (`apt install mariadb-client`)
  - PostgreSQL: `pg_dump` (`apt install postgresql-client`), ideally the same major version as the server
  - SQLite: nothing for the default `copy` strategy; `sqlite3` for the `cli` strategy

## Installation

```bash
composer require asimcreative/laravel-db-backup-command
```

Optionally publish the config file:

```bash
php artisan vendor:publish --tag=db-backup-config
```

Run a first backup:

```bash
php artisan db:backup
```

## Scheduling

In `routes/console.php`:

```php
use Illuminate\Support\Facades\Schedule;

Schedule::command('db:backup')->dailyAt('02:00')->onOneServer();
```

`db:backup` rotates old backups after each successful run, so one scheduled command is enough. Set `DB_BACKUP_CLEAN=false` to run `db:backup:clean` on its own schedule instead.

## Configuration

`.env` covers the common settings:

```dotenv
DB_BACKUP_DISK=s3
DB_BACKUP_PATH=db-backups
DB_BACKUP_KEEP_DAILY=7
DB_BACKUP_KEEP_WEEKLY=4
DB_BACKUP_KEEP_MONTHLY=6
DB_BACKUP_MAIL_TO=ops@example.com,admin@example.com
```

`config/db-backup.php`:

```php
return [
    'connection' => env('DB_BACKUP_CONNECTION'),          // null = default connection
    'disk' => env('DB_BACKUP_DISK', 'local'),
    'path' => env('DB_BACKUP_PATH', 'db-backups'),
    'prefix' => env('DB_BACKUP_PREFIX', ''),
    'gzip' => (bool) env('DB_BACKUP_GZIP', true),
    'timeout' => (int) env('DB_BACKUP_TIMEOUT', 3600),
    'temp_directory' => env('DB_BACKUP_TEMP_DIRECTORY'),   // null = system temp dir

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
            'strategy' => env('DB_BACKUP_SQLITE_STRATEGY', 'copy'),   // copy | cli
            'binary' => env('DB_BACKUP_SQLITE3', 'sqlite3'),
        ],
    ],

    'exclude_tables' => [],            // e.g. ['sessions', 'cache', 'jobs']

    'keep' => ['daily' => 7, 'weekly' => 4, 'monthly' => 6],
    'clean_after_backup' => (bool) env('DB_BACKUP_CLEAN', true),

    'notifications' => [
        'on_failure' => (bool) env('DB_BACKUP_NOTIFY', true),
        'mail' => ['to' => env('DB_BACKUP_MAIL_TO')],
        'notification' => AsimCreative\DbBackup\Notifications\BackupFailedNotification::class,
    ],
];
```

### File names

Backups are stored as `{path}/{prefix}{connection}-{Y-m-d-His}.{sql|sqlite}[.gz]`, for example:

```
db-backups/mysql-2026-12-16-020000.sql.gz
db-backups/shop_pgsql-2026-12-16-020000.sql.gz
db-backups/sqlite-2026-12-16-020000.sqlite.gz
```

The timestamp uses the app timezone. `db:backup:list` and `db:backup:clean` only look at files in `path` that match this pattern for the connection, so other files in the same folder are safe.

## Commands

### db:backup

```bash
php artisan db:backup
php artisan db:backup --connection=pgsql --disk=s3
php artisan db:backup --no-gzip
php artisan db:backup --no-clean
```

The command exits with a non-zero code when the backup or the rotation after it fails, so the scheduler and your monitoring see the failure.

### db:backup:list

```bash
php artisan db:backup:list --disk=s3
```

```
  Backup                                       Created               Size
  db-backups/mysql-2026-12-16-020000.sql.gz    2026-12-16 02:00:00   18.4 MB
  db-backups/mysql-2026-12-15-020000.sql.gz    2026-12-15 02:00:00   18.2 MB
```

### db:backup:clean

```bash
php artisan db:backup:clean
php artisan db:backup:clean --daily=14 --weekly=8 --monthly=12
php artisan db:backup:clean --dry-run
```

How rotation works: for each of the last N **days** that have a backup, the newest backup of that day is kept. The same is done for the last N ISO **weeks** and the last N **months**, and the newest backup overall is always kept. Everything else is deleted. With the defaults (7/4/6) and one backup a night you end up with about 15 files covering half a year. A bucket set to `0` is skipped.

## Failure notifications

When a backup fails the package:

1. dispatches `AsimCreative\DbBackup\Events\BackupFailed` (connection, disk and exception),
2. sends `BackupFailedNotification` by mail to every address in `DB_BACKUP_MAIL_TO`, if set,
3. prints the error and exits with a failure code.

To use Slack, Telegram or anything else, point `notifications.notification` at your own class. It receives the `BackupFailed` event in its constructor:

```php
use AsimCreative\DbBackup\Notifications\BackupFailedNotification;

class BackupFailedOnSlack extends BackupFailedNotification
{
    public function via(object $notifiable): array
    {
        return ['mail', 'slack'];
    }

    // public function toSlack(object $notifiable) { ... }
}
```

Or listen to the events:

```php
Event::listen(BackupSucceeded::class, fn (BackupSucceeded $e) => Log::info("Backup {$e->backup->path} ({$e->backup->humanSize()}) in {$e->seconds}s"));
```

## Using it from code

```php
use AsimCreative\DbBackup\BackupManager;

$manager = app(BackupManager::class);

$backup = $manager->backup('mysql', 's3');   // AsimCreative\DbBackup\Backup
$backup->path;                              // "db-backups/mysql-2026-12-16-020000.sql.gz"
$backup->size;                              // bytes

$manager->list('mysql', 's3');              // Collection<Backup>, newest first
$manager->clean('mysql', 's3', dryRun: true);   // ['keep' => [...], 'delete' => [...]]
```

## Restoring

```bash
# MySQL / MariaDB
gunzip < mysql-2026-12-16-020000.sql.gz | mysql -u forge -p shop

# PostgreSQL
gunzip < pgsql-2026-12-16-020000.sql.gz | psql -U postgres -d shop

# SQLite (copy strategy): the file is a complete database
gunzip -c sqlite-2026-12-16-020000.sqlite.gz > database/database.sqlite
```

## FAQ

### Is Laravel DB Backup Command free?

Yes. It is open source under the MIT License and installs from Packagist with `composer require asimcreative/laravel-db-backup-command`.

### Which Laravel and PHP versions are supported?

Laravel 12 and 13 on PHP 8.2 or newer with `ext-zlib`. CI runs the tests on PHP 8.2, 8.3 and 8.4 with Laravel 12, on PHP 8.3 and 8.4 with Laravel 13, once with the lowest allowed dependency versions, and against real MySQL 8.4 and PostgreSQL 18 servers.

### How is this different from spatie/laravel-backup?

Spatie's package backs up files as well as databases into a zip archive and also monitors backup health. This package only backs up the database: one gzipped dump per run, stored on any filesystem disk, with its own rotation and a failure email. Pick Spatie's package if you also need file backups.

### Is the password visible in `ps` while the dump runs?

No. MySQL and MariaDB get it from a temporary option file (mode 0600, deleted afterwards) passed with `--defaults-extra-file`. PostgreSQL gets it in the `PGPASSWORD` environment variable of the child process. Tools are started with an argument list, never through a shell.

### Who can read the dump while it is being made?

Only the account that runs the command. The dump and its `.gz` are written to a fresh directory with mode 0700 inside the temp directory, the files are created with umask 0077 (mode 0600, and the dump tools inherit that umask), and the directory is removed when the backup finishes or fails. On Windows these Unix modes do not apply; the files inherit the temp folder's ACL.

### Are backups encrypted?

No, encryption is not built in. The stored file is a plain (gzipped) dump, so anyone who can read the disk can read your data. Use a disk with server-side encryption (for example an S3 bucket with SSE enabled), restrict who can access the disk, or encrypt the stored files with your own tooling.

### Does a MySQL dump lock my tables?

The default options include `--single-transaction`, which takes a consistent snapshot of InnoDB tables without locking them. MyISAM tables are still locked while they are read.

### Shared hosting without `mysqldump`?

The command needs the dump tool. On cPanel hosts it is usually available at `/usr/bin/mysqldump`; set `DB_BACKUP_MYSQLDUMP` to the full path if `PATH` differs for cron jobs.

### How do I back up two databases?

Schedule the command once per connection: `db:backup --connection=mysql` and `db:backup --connection=analytics`. Rotation is per connection.

### Can I keep backups on a different server?

Yes, that is what the disk option is for. Add an `s3`, `ftp` or `sftp` disk in `config/filesystems.php` and set `DB_BACKUP_DISK`.

### Why a `.sqlite` file and not SQL for SQLite?

`VACUUM INTO` writes a consistent, compacted copy of the database even while the app writes to it, with no extra tools. If you prefer plain SQL, set `DB_BACKUP_SQLITE_STRATEGY=cli` and install `sqlite3`.

## Testing

```bash
composer install
composer test
```

The SQLite path runs for real: a database is dumped with `VACUUM INTO`, gzipped, stored on a fake disk, restored and read back. The MySQL and PostgreSQL paths are covered by command-building unit tests and by feature tests with a faked process that writes the dump file, so the rest of the pipeline (option file, gzip, upload, rotation, notifications) runs for real. `tests/Feature/RealServerBackupTest.php` also backs up a real MySQL and PostgreSQL server with the real `mysqldump` and `pg_dump`, restores the dump with the `mysql` / `psql` client and reads the rows back. It is skipped unless you point it at a server; CI runs it against MySQL 8.4 and PostgreSQL 18 on every push. MariaDB's `mariadb-dump` is not run by the tests.

```bash
DB_BACKUP_TEST_MYSQL_HOST=127.0.0.1 DB_BACKUP_TEST_MYSQL_PASSWORD=secret \
DB_BACKUP_TEST_PGSQL_HOST=127.0.0.1 DB_BACKUP_TEST_PGSQL_PASSWORD=secret composer test
```

Each server needs a `db_backup_test` database (or set `DB_BACKUP_TEST_MYSQL_DATABASE` / `DB_BACKUP_TEST_PGSQL_DATABASE`); `_PORT` and `_USERNAME` default to 3306/`root` and 5432/`postgres`.

## Changelog

See [CHANGELOG.md](CHANGELOG.md).

## License

The MIT License (MIT). See [LICENSE](LICENSE).

Built by [Asim Saleem](https://www.asimsaleem.dev).
