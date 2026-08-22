#!/bin/bash
# One-command demo: stands up a real WordPress instance, proves the
# WordPressRestClient works against it over real HTTP with Application
# Password auth, and proves the command-injection fix (see
# docs/interview/INTERVIEW_NOTES.md) blocks a malicious payload against a real shell.
#
# Everything this script does is a real command against a real container
# -- nothing here is simulated for effect. Same commands documented in
# docs/production-readiness/VERIFICATION.md and docker/wp-sandbox/README.md, wired together.
set -euo pipefail

REPO_ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
SANDBOX_DIR="$REPO_ROOT/docker/wp-sandbox"
COMPOSE_FILE="$SANDBOX_DIR/docker-compose.yml"

say() { printf '\n\033[1;36m==> %s\033[0m\n' "$1"; }

say "Checking Docker is available"
docker info > /dev/null

say "Starting the WordPress + MySQL sandbox (docker/wp-sandbox)"
docker compose -f "$COMPOSE_FILE" up -d

say "Waiting for MySQL to report healthy"
until [ "$(docker inspect -f '{{.State.Health.Status}}' wp-sandbox-db-1 2>/dev/null)" = "healthy" ]; do
  sleep 2
done

say "Provisioning WordPress (idempotent -- safe to re-run)"
bash "$SANDBOX_DIR/setup.sh"

if [ ! -f "$SANDBOX_DIR/.sandbox-credentials" ]; then
  echo "ERROR: setup.sh did not produce .sandbox-credentials" >&2
  exit 1
fi
# shellcheck disable=SC1090
source "$SANDBOX_DIR/.sandbox-credentials"

say "Copying WordPressRestClient + demo script into the container"
docker cp "$REPO_ROOT/src/automation/Client/WordPressRestClient.php" wp-sandbox-wpcli-1:/tmp/WordPressRestClient.php
docker cp "$SANDBOX_DIR/rest-client-demo.php" wp-sandbox-wpcli-1:/tmp/rest-client-demo.php

say "Real end-to-end proof: WordPressRestClient against the live REST API"
# Using `docker exec` with the container name directly (not `docker
# compose exec -f ...`) so this line needs no host-side path argument --
# MSYS_NO_PATHCONV (needed to stop Git Bash on Windows from rewriting the
# container-side /tmp/... argument to a Windows path) would otherwise also
# mangle a -f <compose-file-path> on the same command line. No-op on real
# Linux/Mac shells either way.
MSYS_NO_PATHCONV=1 docker exec \
  -e WP_SANDBOX_ADMIN_USER="$WP_SANDBOX_ADMIN_USER" \
  -e WP_SANDBOX_ADMIN_APP_PASSWORD="$WP_SANDBOX_ADMIN_APP_PASSWORD" \
  wp-sandbox-wpcli-1 wp --allow-root eval-file /tmp/rest-client-demo.php

say "Real proof: the command-injection fix blocks a malicious payload against a real shell"
docker cp "$SANDBOX_DIR/prove-injection-fix.php" wp-sandbox-wpcli-1:/tmp/prove-injection-fix.php
MSYS_NO_PATHCONV=1 docker exec wp-sandbox-wpcli-1 wp --allow-root eval-file /tmp/prove-injection-fix.php

say "Done"
cat <<EOF

The site is live at:      http://localhost:8085
Admin dashboard:          http://localhost:8085/wp-admin
  user: $WP_SANDBOX_ADMIN_USER   (login password + Application Password in
                                  docker/wp-sandbox/.sandbox-credentials)

Full evidence trail:      docs/production-readiness/VERIFICATION.md
What this fixed and why:  docs/production-readiness/GAPS.md, docs/interview/INTERVIEW_NOTES.md
Tear down when done:      docker compose -f docker/wp-sandbox/docker-compose.yml down -v
EOF
