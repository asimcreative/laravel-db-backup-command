# Changelog

All notable changes to `asimcreative/laravel-db-backup-command` are documented in this file.

The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project uses [Semantic Versioning](https://semver.org/).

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
