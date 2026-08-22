#!/bin/sh
# Provisions the disposable wp-sandbox instance: installs WordPress core,
# activates the theme + plugins, creates a low-privilege Author user (used
# to prove the RunCommandStep injection fix against a real WP instance,
# since Authors — not just Admins — can trigger on_save_post workflows),
# and issues an Application Password for the REST client demo.
#
# Credentials are written to .sandbox-credentials (gitignored) — this is a
# throwaway local Docker instance with no internet exposure, not a real
# secret, but we still don't commit it.
set -e

cd "$(dirname "$0")"

WP="docker compose exec -T wpcli wp --allow-root"

echo "Waiting for WordPress to accept core install..."
until $WP core is-installed >/dev/null 2>&1 || $WP core install \
  --url="http://localhost:8085" \
  --title="WP Sandbox (production-readiness verification)" \
  --admin_user="admin" \
  --admin_password="SandboxAdmin!2026" \
  --admin_email="admin@example.test" \
  --skip-email >/dev/null 2>&1; do
  sleep 3
done

$WP core install \
  --url="http://localhost:8085" \
  --title="WP Sandbox (production-readiness verification)" \
  --admin_user="admin" \
  --admin_password="SandboxAdmin!2026" \
  --admin_email="admin@example.test" \
  --skip-email 2>&1 | grep -v "already installed" || true

echo "Setting a real permalink structure and flushing rewrite rules (required for /wp-json/ routing — plain permalinks leave WP unable to route REST requests and it silently falls back to rendering the homepage instead of 404ing, which is confusing to debug)..."
$WP rewrite structure '/%postname%/' --hard
$WP rewrite flush --hard

echo "Installing Advanced Custom Fields (required by the Case Study CPT's fields)..."
$WP plugin install advanced-custom-fields --activate 2>&1 | grep -v "already installed" || true

echo "Activating theme and plugins..."
$WP theme activate modern-wordpress-theme
$WP plugin activate ai-workflow-generator content-syndication template-factory security-hardening-suite

echo "Creating low-privilege Author user (proves the fix protects against non-admin input)..."
$WP user create author1 author1@example.test --role=author --user_pass="AuthorPass!2026" 2>&1 | grep -v "already registered" || true

echo "Issuing an Application Password for the admin user (REST client demo)..."
APP_PW=$($WP user application-password create admin "automation-client" --porcelain)

{
  echo "WP_SANDBOX_URL=http://localhost:8085"
  echo "WP_SANDBOX_ADMIN_USER=admin"
  echo "WP_SANDBOX_ADMIN_APP_PASSWORD=${APP_PW}"
  echo "WP_SANDBOX_AUTHOR_USER=author1"
  echo "WP_SANDBOX_AUTHOR_PASSWORD=AuthorPass!2026"
} > .sandbox-credentials

echo "Done. Credentials written to docker/wp-sandbox/.sandbox-credentials (gitignored)."
