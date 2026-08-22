#!/bin/bash
# One-space control menu: initialize / add / amend content and run health
# checks against the sandbox, all from numbered prompts. No wp-admin
# clicking required for any of this — everything here is a wrapper around
# `wp` commands the project already ships.
set -uo pipefail

SANDBOX_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
cd "$SANDBOX_DIR"
WP="docker compose exec -T wpcli wp --allow-root"

say()  { printf '\n\033[1;36m==> %s\033[0m\n' "$1"; }
warn() { printf '\033[1;33m%s\033[0m\n' "$1"; }
pause() { read -r -p $'\nPress Enter to return to the menu...' _; }

ensure_running() {
	if ! docker info >/dev/null 2>&1; then
		warn "Docker isn't running. Start it with 'Start WordPress Demo.bat' first."
		exit 1
	fi
	if ! $WP core is-installed >/dev/null 2>&1; then
		warn "WordPress isn't up yet. Start it with 'Start WordPress Demo.bat' first."
		exit 1
	fi
}

action_initialize() {
	say "Create a brand-new site"
	echo "  1) Corporate / business site"
	echo "  2) Blog"
	echo "  3) Landing page"
	echo "  4) Online store (WooCommerce)"
	echo "  5) Membership site"
	read -r -p "Pick a type [1-5]: " t
	case "$t" in
		1) type=corporate ;;
		2) type=blog ;;
		3) type=landing ;;
		4) type=ecommerce ;;
		5) type=membership ;;
		*) warn "Not a valid choice."; return ;;
	esac
	read -r -p "Name it (letters/numbers/dashes, e.g. my-new-site): " domain
	if [ -z "$domain" ]; then warn "Name can't be empty."; return; fi
	say "Building your $type site — this takes a couple of minutes"
	echo "y" | $WP ai site-generate "$domain" --type="$type"
	say "Done. Refresh the live site in your browser to see it."
}

action_add() {
	say "Add a new post or page"
	read -r -p "Is this a (1) Post or (2) Page? [1-2]: " k
	case "$k" in
		1) ptype=post ;;
		2) ptype=page ;;
		*) warn "Not a valid choice."; return ;;
	esac
	read -r -p "Title: " title
	if [ -z "$title" ]; then warn "Title can't be empty."; return; fi
	read -r -p "Content (plain text, one line — you can format it later): " content
	read -r -p "Publish it now? (y/n): " pub
	status="draft"; [ "$pub" = "y" ] && status="publish"
	newid=$($WP post create --post_type="$ptype" --post_title="$title" --post_content="$content" --post_status="$status" --porcelain)
	say "Created $ptype #$newid ($status)."
}

action_amend() {
	say "Recent posts & pages"
	$WP post list --post_type=post,page --posts_per_page=15 --fields=ID,post_title,post_status,post_type --format=table
	read -r -p $'\nID to edit: ' id
	if [ -z "$id" ]; then warn "Cancelled."; return; fi
	if ! $WP post get "$id" >/dev/null 2>&1; then warn "No post/page with that ID."; return; fi
	echo "  1) Change the title"
	echo "  2) Replace the content"
	echo "  3) Publish it"
	echo "  4) Unpublish it (move to draft)"
	read -r -p "Pick an action [1-4]: " a
	case "$a" in
		1) read -r -p "New title: " v; $WP post update "$id" --post_title="$v" ;;
		2) read -r -p "New content: " v; $WP post update "$id" --post_content="$v" ;;
		3) $WP post update "$id" --post_status=publish ;;
		4) $WP post update "$id" --post_status=draft ;;
		*) warn "Not a valid choice."; return ;;
	esac
	say "Updated."
}

action_perf() {
	say "Performance check"
	local site_url
	site_url=$($WP option get siteurl)
	$WP perf audit "$site_url"
}

action_security() {
	say "Security check + hardening pass"
	$WP ai optimize --security
}

action_status() {
	say "Live URL + login"
	if [ -f .tunnel.log ]; then
		url=$(grep -o 'https://[a-zA-Z0-9-]*\.trycloudflare\.com' .tunnel.log 2>/dev/null | tail -1)
		[ -n "$url" ] && echo "Live URL: $url" || echo "No live URL yet — run 'Start WordPress Demo.bat'."
	fi
	if [ -f .dashboard-admin-password ]; then
		echo "Admin login: admin / $(cat .dashboard-admin-password)"
	fi
	echo "Full dashboard: Desktop > WordPress Demo Dashboard.html"
}

while true; do
	clear
	echo "========================================"
	echo "  WordPress Control Menu"
	echo "========================================"
	echo " 1) Create a brand-new site   (initialize)"
	echo " 2) Add a post or page        (add)"
	echo " 3) Edit an existing one      (amend)"
	echo " 4) Performance check"
	echo " 5) Security check"
	echo " 6) Show live URL + login"
	echo " 7) Quit"
	echo "========================================"
	read -r -p "Pick a number: " choice
	case "$choice" in
		1) ensure_running && action_initialize; pause ;;
		2) ensure_running && action_add; pause ;;
		3) ensure_running && action_amend; pause ;;
		4) ensure_running && action_perf; pause ;;
		5) ensure_running && action_security; pause ;;
		6) action_status; pause ;;
		7) exit 0 ;;
		*) warn "Not a valid choice." ; pause ;;
	esac
done
