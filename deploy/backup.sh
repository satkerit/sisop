#!/usr/bin/env bash
# Backup harian database + berkas SOP privat dengan retensi 30 hari.
# Contoh cron (user www-data / root): 15 1 * * * /var/www/sisop/deploy/backup.sh
#
# Variabel lingkungan yang dapat ditimpa:
#   APP_DIR (default /var/www/sisop)
#   BACKUP_DIR (default /var/backups/sisop)
#   RETENTION_DAYS (default 30)
#   DB_NAME, DB_USER, DB_PASSWORD, DB_HOST, DB_PORT

set -euo pipefail

APP_DIR="${APP_DIR:-/var/www/sisop}"
BACKUP_DIR="${BACKUP_DIR:-/var/backups/sisop}"
RETENTION_DAYS="${RETENTION_DAYS:-30}"
DB_NAME="${DB_NAME:-sisop}"
DB_USER="${DB_USER:-sisop}"
DB_PASSWORD="${DB_PASSWORD:-}"
DB_HOST="${DB_HOST:-127.0.0.1}"
DB_PORT="${DB_PORT:-3306}"

mkdir -p "$BACKUP_DIR/db" "$BACKUP_DIR/files"
chmod 700 "$BACKUP_DIR"

log() { echo "[$(date '+%Y-%m-%d %H:%M:%S')] $*"; }

STAMP="$(date '+%Y%m%d-%H%M%S')"
DB_DIR="${BACKUP_DIR}/db"
FILES_DIR="${BACKUP_DIR}/files"
LOG_FILE="${BACKUP_DIR}/backup.log"

# Backup database dengan snapshot konsisten (tanpa lock tabel).
DB_DUMP="${DB_DIR}/sisop-${STAMP}.sql.gz"
if MYSQL_PWD="$DB_PASSWORD" mysqldump \
    --host="$DB_HOST" --port="$DB_PORT" --user="$DB_USER" \
    --single-transaction --routines --triggers --events --quick --set-gtid-purged=OFF \
    "$DB_NAME" | gzip -9 > "$DB_DUMP"; then
    log "Database backup OK: $DB_DUMP" >> "$LOG_FILE"
else
    log "Database backup GAGAL" >> "$LOG_FILE"
    exit 1
fi

# Arsip berkas SOP privat.
if [ -d "$APP_DIR/storage/app/private/sops" ]; then
    FILES_ARCHIVE="${FILES_DIR}/sops-files-${STAMP}.tar.gz"
    tar -czf "$FILES_ARCHIVE" -C "$APP_DIR/storage/app/private" sops
    log "Files backup OK: $FILES_ARCHIVE" >> "$LOG_FILE"
else
    log "Folder berkas SOP tidak ditemukan, dilewati." >> "$LOG_FILE"
fi

# Retensi 30 hari.
find "$DB_DIR" -type f -name '*.sql.gz' -mtime +"$RETENTION_DAYS" -delete
find "$FILES_DIR" -type f -name '*.tar.gz' -mtime +"$RETENTION_DAYS" -delete
find "$BACKUP_DIR" -type f -name '*.log' -mtime +"$RETENTION_DAYS" -delete 2>/dev/null || true

log "Backup selesai. Retensi ${RETENTION_DAYS} hari." >> "$LOG_FILE"
