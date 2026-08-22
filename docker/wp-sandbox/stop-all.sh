#!/bin/bash
# Stops the tunnel and the containers without deleting any data — the
# next start-all.sh run comes back up fast, nothing gets re-provisioned.
set -uo pipefail

SANDBOX_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
cd "$SANDBOX_DIR"

echo "Stopping the Cloudflare tunnel..."
taskkill //F //IM cloudflared.exe >/dev/null 2>&1 || true

echo "Stopping containers (data preserved — nothing deleted)..."
docker compose stop

echo "Done. Run start-all.sh (or double-click Start WordPress Demo.bat) to bring it back."
