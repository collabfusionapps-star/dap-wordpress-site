#!/bin/bash
# One-command startup for the live demo: brings up Docker + WordPress,
# opens a public Cloudflare quick tunnel, writes a live dashboard to the
# Desktop with the current URL/credentials/quick-links, and opens it in
# the browser. Safe to re-run any time — every step here is idempotent.
set -uo pipefail

SANDBOX_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
CLOUDFLARED="/c/Program Files (x86)/cloudflared/cloudflared.exe"
DESKTOP="$(powershell.exe -NoProfile -Command "[Environment]::GetFolderPath('Desktop')" | tr -d '\r')"
DESKTOP="$(cygpath -u "$DESKTOP")"
DASHBOARD_HTML="$DESKTOP/WordPress Demo Dashboard.html"
TUNNEL_LOG="$SANDBOX_DIR/.tunnel.log"
PW_FILE="$SANDBOX_DIR/.dashboard-admin-password"

say() { printf '\n\033[1;36m==> %s\033[0m\n' "$1"; }

cd "$SANDBOX_DIR"

say "Checking Docker"
if ! docker info >/dev/null 2>&1; then
	say "Starting Docker Desktop (first launch can take a minute or two)"
	"/c/Program Files/Docker/Docker/Docker Desktop.exe" >/dev/null 2>&1 &
	disown
	i=0
	until docker info >/dev/null 2>&1; do
		i=$((i + 1))
		if [ "$i" -gt 60 ]; then
			echo "ERROR: Docker did not become ready in time. Open Docker Desktop manually and re-run this script." >&2
			exit 1
		fi
		sleep 3
	done
fi

say "Starting containers"
docker compose up -d

say "Waiting for MySQL to report healthy"
until [ "$(docker inspect -f '{{.State.Health.Status}}' wp-sandbox-db-1 2>/dev/null)" = "healthy" ]; do
	sleep 2
done

WP="docker compose exec -T wpcli wp --allow-root"

if ! $WP core is-installed >/dev/null 2>&1; then
	say "First run: provisioning WordPress (installs core, theme, plugins)"
	./setup.sh
else
	say "WordPress already provisioned — skipping setup.sh"
fi

say "Ensuring the admin password is set to your stable dashboard password"
if [ ! -f "$PW_FILE" ]; then
	openssl rand -base64 18 | tr -d '=+/' | cut -c1-20 >"$PW_FILE"
fi
ADMIN_PW="$(cat "$PW_FILE")"
$WP user update admin --user_pass="$ADMIN_PW" >/dev/null

say "Starting the public Cloudflare tunnel"
"$CLOUDFLARED" tunnel --url http://localhost:8085 >"$TUNNEL_LOG" 2>&1 &
disown
TUNNEL_URL=""
i=0
until [ -n "$TUNNEL_URL" ]; do
	TUNNEL_URL="$(grep -o 'https://[a-zA-Z0-9-]*\.trycloudflare\.com' "$TUNNEL_LOG" 2>/dev/null | head -1)"
	i=$((i + 1))
	if [ "$i" -gt 30 ]; then
		break
	fi
	sleep 1
done

if [ -z "$TUNNEL_URL" ]; then
	echo "WARNING: could not get a public tunnel URL in time — falling back to localhost only." >&2
	TUNNEL_URL="http://localhost:8085"
fi

GEN_TIME="$(date '+%Y-%m-%d %H:%M:%S')"

say "Writing dashboard to Desktop"
cat >"$DASHBOARD_HTML" <<HTML
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>WordPress Demo Dashboard</title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<style>
  :root { color-scheme: light dark; }
  body { font-family: -apple-system, Segoe UI, Roboto, Arial, sans-serif; max-width: 880px; margin: 40px auto; padding: 0 20px; line-height: 1.5; }
  h1 { font-size: 1.6rem; margin-bottom: 4px; }
  .sub { color: #888; margin-top: 0; font-size: 0.9rem; }
  .card { border: 1px solid rgba(128,128,128,0.3); border-radius: 10px; padding: 18px 20px; margin: 16px 0; }
  .card h2 { margin-top: 0; font-size: 1.05rem; }
  .row { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; margin: 8px 0; }
  code, .mono { font-family: Consolas, Menlo, monospace; background: rgba(128,128,128,0.15); padding: 2px 7px; border-radius: 5px; }
  a.btn { display: inline-block; background: #2563eb; color: white; text-decoration: none; padding: 8px 14px; border-radius: 7px; font-size: 0.9rem; }
  a.btn.secondary { background: rgba(128,128,128,0.25); color: inherit; }
  button.copy { border: 1px solid rgba(128,128,128,0.4); background: transparent; color: inherit; border-radius: 6px; padding: 4px 10px; cursor: pointer; font-size: 0.8rem; }
  .grid { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }
  pre { background: rgba(128,128,128,0.12); padding: 12px 14px; border-radius: 8px; overflow-x: auto; font-size: 0.85rem; }
  .warn { font-size: 0.85rem; color: #a15c00; }
</style>
</head>
<body>
<h1>WordPress Demo Dashboard</h1>
<p class="sub">Generated GEN_TIME_PLACEHOLDER &mdash; regenerated fresh every time you run the start script.</p>

<div class="card">
  <h2>Live site</h2>
  <div class="row"><span class="mono" id="liveurl">TUNNEL_URL_PLACEHOLDER</span>
    <button class="copy" onclick="copyText('liveurl')">Copy</button></div>
  <p class="warn">Only reachable while Docker + the tunnel are running on this PC. Restarting the script gives you a new URL.</p>
  <div class="row">
    <a class="btn" href="TUNNEL_URL_PLACEHOLDER/wp-admin" target="_blank">Open wp-admin &rarr;</a>
    <a class="btn secondary" href="TUNNEL_URL_PLACEHOLDER" target="_blank">View site &rarr;</a>
  </div>
</div>

<div class="card">
  <h2>Admin login</h2>
  <div class="row">User: <span class="mono">admin</span></div>
  <div class="row">Password: <span class="mono" id="pw">ADMIN_PW_PLACEHOLDER</span>
    <button class="copy" onclick="copyText('pw')">Copy</button></div>
</div>

<div class="card">
  <h2>Quick links (wp-admin)</h2>
  <div class="grid">
    <a class="btn secondary" href="TUNNEL_URL_PLACEHOLDER/wp-admin/admin.php?page=workflow-generator" target="_blank">AI Workflows</a>
    <a class="btn secondary" href="TUNNEL_URL_PLACEHOLDER/wp-admin/admin.php?page=workflow-generator-log" target="_blank">Workflow Run Log</a>
    <a class="btn secondary" href="TUNNEL_URL_PLACEHOLDER/wp-admin/admin.php?page=template-factory" target="_blank">Template Factory</a>
    <a class="btn secondary" href="TUNNEL_URL_PLACEHOLDER/wp-admin/admin.php?page=content-syndication" target="_blank">Content Syndication</a>
    <a class="btn secondary" href="TUNNEL_URL_PLACEHOLDER/wp-admin/tools.php?page=shs-settings" target="_blank">Security Suite</a>
    <a class="btn secondary" href="TUNNEL_URL_PLACEHOLDER/wp-admin/edit.php" target="_blank">Posts</a>
  </div>
</div>

<div class="card">
  <h2>Terminal cheat sheet</h2>
  <p>Prefix every command with this, run from <code>docker/wp-sandbox/</code>:</p>
  <pre>docker compose exec -T wpcli wp --allow-root &lt;command&gt;</pre>
  <pre>ai blueprint list                       # list blueprints
ai site-generate &lt;domain&gt; --type=&lt;type&gt; # full site pipeline
ai optimize --perf --security           # optimize THIS site now
ai schema / ai links / ai qa            # SEO tooling
perf audit | report | monitor | warmup  # performance module
factory template ... / factory page ... # template factory
workflow ... / workflow run &lt;id&gt;        # workflow engine
modern health-check                     # theme diagnostics</pre>
</div>

<div class="card">
  <h2>Managing this</h2>
  <p>Double-click <b>Start WordPress Demo.bat</b> any time to bring everything back up (fast after the first run &mdash; nothing gets re-provisioned unless needed). Double-click <b>Stop WordPress Demo.bat</b> to stop it &mdash; your data is kept, nothing is deleted.</p>
</div>

<script>
function copyText(id) {
  var t = document.getElementById(id).textContent;
  navigator.clipboard.writeText(t);
}
</script>
</body>
</html>
HTML

# Fill in the placeholders (kept as literal tokens above so the heredoc
# itself never has to fight bash variable expansion inside HTML/CSS/JS).
sed -i "s|TUNNEL_URL_PLACEHOLDER|$TUNNEL_URL|g; s|ADMIN_PW_PLACEHOLDER|$ADMIN_PW|g; s|GEN_TIME_PLACEHOLDER|$GEN_TIME|g" "$DASHBOARD_HTML"

say "Opening dashboard + wp-admin in your browser"
explorer.exe "$(cygpath -w "$DASHBOARD_HTML")" || true
sleep 1
explorer.exe "$TUNNEL_URL/wp-admin" || true

say "Done"
cat <<SUMMARY

Live site:   $TUNNEL_URL
Admin login: admin / $ADMIN_PW
Dashboard:   $DASHBOARD_HTML

SUMMARY
