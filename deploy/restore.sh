#!/usr/bin/env bash
# Uji / jalankan restore dari hasil deploy/backup.sh.
# Pemakaian:
#   deploy/restore.sh <db-backup.sql.gz> <files-backup.tar.gz> [target-db]
# Peringatan: skrip ini MENIMPA database target dan folder storage/app/private/sops.

set -euo pipefail

if [ "$#" -lt 2 ]; then
    echo "Pemakaian: $0 <db-backup.sql.gz> <files-backup.tar.gz> [target-db]" >&2
    exit 1
fi

DB_BACKUP="$1"
FILES_BACKUP="$2"
DB_NAME="${3:-${DB_NAME:-sisop_restore_test}}"
APP_DIR="${APP_DIR:-/var/www/sisop}"
DB_USER="${DB_USER:-sisop}"
DB_PASSWORD="${DB_PASSWORD:-}"
DB_HOST="${DB_HOST:-127.0.0.1}"
DB_PORT="${DB_PORT:-3306}"

echo "Restore database ke ${DB_NAME}..."
gzip -dc "$DB_BACKUP" | MYSQL_PWD="$DB_PASSWORD" mysql \
    --host="$DB_HOST" --port="$DB_PORT" --user="$DB_USER" \
    --default-character-set=utf8mb4 "$DB_NAME"

echo "Restore berkas SOP ke ${APP_DIR}/storage/app/private/sops ..."
rm -rf "${APP_DIR}/storage/app/private/sops"
tar -xzf "$FILES_BACKUP" -C "${APP_DIR}/storage/app/private"
chown -R www-data:www-data "${APP_DIR}/storage/app/private/sops" 2>/dev/null || true

echo "Restore selesai. Verifikasi jumlah baris & berkas sebelum pemakaian produksi."
