#!/usr/bin/env bash
# Daily DB backup: mysqldump -> gzip -> Cloud Storage (free-tier bucket).
# Intended to run from a VM cron job, cwd-independent:
#   0 3 * * * /path/to/docker/production/backup.sh >> /var/log/wp-backup.log 2>&1
set -euo pipefail
cd "$(dirname "$0")"

# shellcheck disable=SC1091
source .env

: "${GCS_BACKUP_BUCKET:?Set GCS_BACKUP_BUCKET in .env}"
: "${DB_ROOT_PASSWORD:?Set DB_ROOT_PASSWORD in .env}"
: "${DB_NAME:?Set DB_NAME in .env}"

RETENTION_DAYS="${BACKUP_RETENTION_DAYS:-14}"
TIMESTAMP="$(date +%Y%m%d-%H%M%S)"
WORK_DIR="$(mktemp -d)"
trap 'rm -rf "$WORK_DIR"' EXIT
DUMP_FILE="$WORK_DIR/db-${TIMESTAMP}.sql.gz"

echo "[backup] dumping ${DB_NAME}..."
docker compose exec -T db sh -c "exec mysqldump -u root -p\"\$MYSQL_ROOT_PASSWORD\" --single-transaction --quick '${DB_NAME}'" \
  | gzip > "$DUMP_FILE"

echo "[backup] uploading to gs://${GCS_BACKUP_BUCKET}/db/$(basename "$DUMP_FILE")"
gsutil -q cp "$DUMP_FILE" "gs://${GCS_BACKUP_BUCKET}/db/$(basename "$DUMP_FILE")"

echo "[backup] pruning backups older than ${RETENTION_DAYS} days"
CUTOFF_TS=$(( $(date +%s) - RETENTION_DAYS * 86400 ))
gsutil ls -l "gs://${GCS_BACKUP_BUCKET}/db/*.sql.gz" 2>/dev/null | grep -v '^TOTAL:' | while read -r size ts_str obj; do
  [ -z "$obj" ] && continue
  obj_ts=$(date -d "$ts_str" +%s 2>/dev/null || echo 0)
  if [ "$obj_ts" -gt 0 ] && [ "$obj_ts" -lt "$CUTOFF_TS" ]; then
    echo "[backup] removing old backup: $obj"
    gsutil -q rm "$obj"
  fi
done

echo "[backup] done: gs://${GCS_BACKUP_BUCKET}/db/$(basename "$DUMP_FILE")"
