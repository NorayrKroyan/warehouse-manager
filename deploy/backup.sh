#!/usr/bin/env bash
set -euo pipefail
APP_DIR="/var/www/universal-inventory"
BACKUP_DIR="/var/backups/universal-inventory"
STAMP="$(date +%Y-%m-%d_%H-%M-%S)"
mkdir -p "$BACKUP_DIR"

set -a
source <(grep -E '^(DB_DATABASE|DB_USERNAME|DB_PASSWORD)=' "$APP_DIR/backend/.env" | sed 's/^/export /')
set +a

MYSQL_PWD="$DB_PASSWORD" mysqldump --single-transaction --quick --lock-tables=false -u "$DB_USERNAME" "$DB_DATABASE" | gzip > "$BACKUP_DIR/database_${STAMP}.sql.gz"
tar -czf "$BACKUP_DIR/documents_${STAMP}.tar.gz" -C "$APP_DIR/backend/storage/app/public" invoices
find "$BACKUP_DIR" -type f -mtime +14 -delete

echo "Backup created: $STAMP"
