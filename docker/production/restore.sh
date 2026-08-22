#!/usr/bin/env bash
# Restore the database from a Cloud Storage backup produced by backup.sh.
#
# Usage:
#   ./restore.sh                 # restore the most recent backup, with confirmation
#   ./restore.sh gs://bucket/db/db-20260804-030000.sql.gz
#   ./restore.sh --yes           # skip the confirmation prompt (e.g. scripted restore test)
set -euo pipefail
cd "$(dirname "$0")"

# shellcheck disable=SC1091
source .env

: "${GCS_BACKUP_BUCKET:?Set GCS_BACKUP_BUCKET in .env}"
: "${DB_ROOT_PASSWORD:?Set DB_ROOT_PASSWORD in .env}"
: "${DB_NAME:?Set DB_NAME in .env}"

AUTO_YES=0
OBJECT=""
for arg in "$@"; do
  case "$arg" in
    --yes) AUTO_YES=1 ;;
    gs://*) OBJECT="$arg" ;;
  esac
done

if [ -z "$OBJECT" ]; then
  OBJECT="$(gsutil ls "gs://${GCS_BACKUP_BUCKET}/db/*.sql.gz" 2>/dev/null | sort | tail -n 1)"
fi
if [ -z "$OBJECT" ]; then
  echo "[restore] no backup found in gs://${GCS_BACKUP_BUCKET}/db/" >&2
  exit 1
fi

echo "[restore] source: $OBJECT"
echo "[restore] target database: ${DB_NAME} (this OVERWRITES current data)"
if [ "$AUTO_YES" -ne 1 ]; then
  read -r -p "Type 'yes' to continue: " CONFIRM
  [ "$CONFIRM" = "yes" ] || { echo "[restore] aborted."; exit 1; }
fi

WORK_DIR="$(mktemp -d)"
trap 'rm -rf "$WORK_DIR"' EXIT
DUMP_GZ="$WORK_DIR/restore.sql.gz"

gsutil -q cp "$OBJECT" "$DUMP_GZ"
gunzip -f "$DUMP_GZ"

echo "[restore] importing into ${DB_NAME}..."
docker compose exec -T db sh -c "exec mysql -u root -p\"\$MYSQL_ROOT_PASSWORD\" '${DB_NAME}'" < "$WORK_DIR/restore.sql"

echo "[restore] done."
