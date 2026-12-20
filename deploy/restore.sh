#!/usr/bin/env bash
# Restores an archive written by backup.sh: the database and the uploaded files (both replaced).
# Usage: restore.sh BACKUP_DIR/expat-YYYYmmdd-HHMMSS.tar.gz   (same env variables as backup.sh)
# The current state is backed up first, so a wrong restore can be undone.
set -euo pipefail
: "${DB_CONNECTION:=mysql}" "${STORAGE_DIR:=storage/app}"
src=${1:-}; [ -f "$src" ] || { echo "usage: restore.sh ARCHIVE.tar.gz (file not found: ${src:-none})" >&2; exit 1; }
work=$(mktemp -d "${TMPDIR:-/tmp}/expat-bk.XXXXXX"); trap 'rm -rf "$work"' EXIT
tar -xzf "$src" -C "$work"
[ -d "$work/storage" ] || { echo "restore: $src has no storage folder" >&2; exit 1; }
echo "restore: safety backup of the current state: $(bash "$(dirname "$0")/backup.sh")"
case "$DB_CONNECTION" in
  mysql)
    [ -f "$work/db.sql" ] || { echo "restore: $src has no db.sql (made from another database type?)" >&2; exit 1; }
    MYSQL_PWD="${DB_PASSWORD:-}" mysql -h "${DB_HOST:-127.0.0.1}" -P "${DB_PORT:-3306}" -u "${DB_USERNAME:-root}" "$DB_DATABASE" < "$work/db.sql" ;;
  sqlite)
    [ -f "$work/db.sqlite" ] || { echo "restore: $src has no db.sqlite (made from another database type?)" >&2; exit 1; }
    cp "$work/db.sqlite" "$DB_DATABASE.restore" && mv "$work/db.sqlite" "$DB_DATABASE" && rm -f "$DB_DATABASE.restore" "$DB_DATABASE-wal" "$DB_DATABASE-shm" ;;
  *) echo "restore: unsupported DB_CONNECTION=$DB_CONNECTION" >&2; exit 1 ;;
esac
mkdir -p "$STORAGE_DIR"
find "$STORAGE_DIR" -mindepth 1 -maxdepth 1 -exec rm -rf {} +
cp -R "$work/storage/." "$STORAGE_DIR/"
echo "restore: done from $src"
