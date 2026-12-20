#!/usr/bin/env bash
# Backs up the database and the uploaded files into one dated archive, then removes archives older than KEEP_DAYS.
# Env (same names as Laravel): DB_CONNECTION (mysql|sqlite), DB_HOST, DB_PORT, DB_DATABASE (file path for sqlite),
# DB_USERNAME, DB_PASSWORD; STORAGE_DIR (storage/app), BACKUP_DIR (./backups), KEEP_DAYS (14).
# Prints the path of the archive it wrote.
set -euo pipefail
: "${DB_CONNECTION:=mysql}" "${STORAGE_DIR:=storage/app}" "${BACKUP_DIR:=./backups}" "${KEEP_DAYS:=14}"
[ -n "${DB_DATABASE:-}" ] || { echo "backup: DB_DATABASE is not set" >&2; exit 1; }
[ -d "$STORAGE_DIR" ] || { echo "backup: no storage folder $STORAGE_DIR" >&2; exit 1; }
mkdir -p "$BACKUP_DIR"
work=$(mktemp -d "${TMPDIR:-/tmp}/expat-bk.XXXXXX"); trap 'rm -rf "$work"' EXIT
case "$DB_CONNECTION" in
  mysql)
    MYSQL_PWD="${DB_PASSWORD:-}" mysqldump -h "${DB_HOST:-127.0.0.1}" -P "${DB_PORT:-3306}" -u "${DB_USERNAME:-root}" \
      --single-transaction --routines --no-tablespaces "$DB_DATABASE" > "$work/db.sql" ;;
  sqlite)
    [ -f "$DB_DATABASE" ] || { echo "backup: no sqlite file $DB_DATABASE" >&2; exit 1; }
    # sqlite3 .backup is consistent while the app writes; a plain copy is the fallback
    if command -v sqlite3 >/dev/null; then sqlite3 "$DB_DATABASE" ".backup '$work/db.sqlite'"; else cp "$DB_DATABASE" "$work/db.sqlite"; fi ;;
  *) echo "backup: unsupported DB_CONNECTION=$DB_CONNECTION" >&2; exit 1 ;;
esac
cp -R "$STORAGE_DIR" "$work/storage"
out="$BACKUP_DIR/expat-$(date +%Y%m%d-%H%M%S).tar.gz"
tar -czf "$out.part" -C "$work" . && mv "$out.part" "$out"
find "$BACKUP_DIR" -maxdepth 1 -name 'expat-*.tar.gz' -mtime +"$KEEP_DAYS" -exec rm -f {} +
echo "$out"
