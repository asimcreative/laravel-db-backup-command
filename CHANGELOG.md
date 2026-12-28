# Changelog

All notable changes to `asimcreative/laravel-db-backup-command` are documented in this file.

The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project uses [Semantic Versioning](https://semver.org/).

## Unreleased

### Fixed

- `db:backup` and `db:backup:list` showed a backup just under the next unit, such as 1,048,575 bytes, as `1,024.0 KB`. It now shows `1.0 MB`.

## 1.0.2 - 2026-12-21

### Fixed

- `db:backup:clean` now refuses `--daily`, `--weekly` and `--monthly` values that are not whole numbers (such as `1.5`, `1e2` or `0x1`) instead of silently rounding them and deleting backups with the wrong count.
- Connections configured with a database URL (`DB_URL`, the `url` key in `config/database.php`) are now backed up correctly. The URL was ignored, so the dump tool got the default host, user and database (for example `root` on `127.0.0.1`) and failed, or dumped another database.
- `db:backup:clean` and `db:backup` no longer say "Deleted" when the disk could not delete the old backups. On a disk with `'throw' => false` (the Laravel default) a refused delete was ignored, so old backups could pile up unnoticed. Both commands now print the reason and exit with a failure code; `db:backup` says that the new backup itself was saved.

## 1.0.1 - 2026-12-16

### Security

- Temporary dump files are now written to a fresh directory with mode 0700 inside the temp directory, under umask 0077, so the dump and its `.gz` are readable by the owner only (mode 0600) while a backup runs. Before, they were created in the shared temp directory with the default umask, which on many shared hosts made them world-readable. The directory is removed afterwards.

### Changed

- README: install from GitHub through a Composer VCS repository (the package is not on Packagist yet), removed the Packagist badges, and documented that encryption is not built in and that the MySQL/PostgreSQL dump tools are not run by the test suite.

## 1.0.0 - 2026-12-16

### Added

- `db:backup` command for MySQL (`mysqldump`), MariaDB (`mariadb-dump`), PostgreSQL (`pg_dump`) and SQLite (`VACUUM INTO` copy or `sqlite3 .dump`).
- Passwords kept out of the process list: a temporary option file for MySQL/MariaDB and `PGPASSWORD` for PostgreSQL.
- Streamed gzip compression through ext-zlib.
- Storage on any Laravel filesystem disk, with a configurable folder and filename prefix.
- Daily/weekly/monthly rotation that always keeps the newest backup and only touches files matching the backup name pattern.
- `db:backup:list` and `db:backup:clean` (with `--dry-run` and per-run `--daily`, `--weekly`, `--monthly`).
- `BackupSucceeded` and `BackupFailed` events and a failure mail notification to one or more addresses; the notification class is configurable.
- Configurable binaries, extra dump options, excluded tables, timeout and temp directory.
- Support for Laravel 12 and 13 on PHP 8.2+.
