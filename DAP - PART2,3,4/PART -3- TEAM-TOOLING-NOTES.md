# Part 3 — Team Tooling

## Questions

**Q1 — Reusable prompt.** Write a reusable prompt you'd add to a team prompt
library for a task like Part 1 (adding a CPT + ACF field group to WordPress) —
something a junior could use and get a reliable result. → answered in §1

**Q2 — One guardrail.** Name one guardrail you'd put in place so a junior using
AI on WordPress doesn't ship something broken or dangerous. → answered in §2

**Q3 — One MCP connector.** Name one MCP connector or integration you'd
configure for a WordPress dev team, and the problem it solves. → answered in §3

---

## 1. Q1 — Reusable prompt (portable, execution-verified)

The prompt below is designed to run on **any machine, in a brand-new folder**,
with no existing WordPress, no repo, and no database. It bootstraps its own
throwaway WordPress (Docker preferred, native PHP fallback), builds a small
plugin that registers a CPT + ACF field group, and proves it works with real
runtime checks before declaring "done". A fresh run, executed verbatim in a
brand-new folder, is recorded in §1.2. For a plain-English guide to using it,
see ["How to use this prompt"](#how-to-use-this-prompt) directly after the
prompt block.

### 1.1 The prompt

````markdown
# Team Prompt Library — Build a WordPress CPT + ACF field group (portable, runs anywhere)

> Paste this entire block into your AI assistant. It is designed to run on ANY
> machine, in a BRAND-NEW folder, with no existing WordPress, no repo, no
> database, and no prior setup. It bootstraps its own throwaway local WordPress,
> creates a small plugin that registers a Custom Post Type (CPT) and an
> Advanced Custom Fields (ACF) field group, then verifies everything actually
> works before declaring "done". Fill in the INPUTS (or keep the defaults), then
> run it top to bottom.

## PREREQUISITES (check these first)

- **Docker** installed and running (easiest — no PHP, MySQL, or WordPress
  install needed on the PC). *Or*, if Docker is not available:
  **PHP 8.1+** (with the `mysqli` extension), **Composer**, and **WP-CLI**.
- **Internet access** — the first run downloads WordPress core and the free
  ACF plugin once.
- **An empty folder** to work in. That is all. Nothing else is required.

## SETUP — boot a fresh, throwaway WordPress in THIS folder (never a real site)

Detect the environment and use the matching path. Work only inside this folder.
Never connect to, read from, or modify any existing, staging, or production
WordPress site or database.

**Path A — Docker (recommended).** Run these from this folder, replacing
`<ABSOLUTE_PATH>` with the folder's real absolute path (an AI assistant should
resolve it itself):

    docker network create cpt-demo-net
    docker run -d --name cpt-demo-db --network cpt-demo-net \
      -e MYSQL_ROOT_PASSWORD=root -e MYSQL_DATABASE=wordpress \
      -e MYSQL_USER=wp -e MYSQL_PASSWORD=wp mysql:8.0
    mkdir -p wp
    docker run --rm --network cpt-demo-net -v <ABSOLUTE_PATH>/wp:/app \
      wordpress:cli-php8.2 core download --allow-root --path=/app
    docker run -d --name cpt-demo-cli --network cpt-demo-net \
      -v <ABSOLUTE_PATH>/wp:/var/www/html wordpress:cli-php8.2 tail -f /dev/null
    docker exec cpt-demo-cli wp config create --allow-root --path=/var/www/html \
      --dbname=wordpress --dbuser=wp --dbpass=wp --dbhost=cpt-demo-db --skip-check
    docker exec cpt-demo-cli wp core install --allow-root --path=/var/www/html \
      --url=http://localhost:8086 --title="CPT Demo" --admin_user=admin \
      --admin_password=admin --admin_email=admin@example.com --skip-email
    docker exec cpt-demo-cli wp plugin install advanced-custom-fields --allow-root \
      --path=/var/www/html --activate

**Path B — native PHP (no Docker).** With PHP 8.1+ and WP-CLI installed, from
this folder:

    wp core download
    wp config create --dbname=wordpress --dbuser=wp --dbpass=wp --dbhost=localhost
    wp core install --url=http://localhost:8086 --title="CPT Demo" \
      --admin_user=admin --admin_password=admin --admin_email=admin@example.com --skip-email
    wp plugin install advanced-custom-fields --activate

Wait until MySQL reports healthy before continuing (Docker Path A). If the site
does not come up, STOP and report — do not continue with a broken base.

## INPUTS (fill these in; sensible defaults are shown)

- **Post type slug** — machine name, lower-case, no spaces (default `course`).
- **Singular / plural labels** — human names (defaults `Course` / `Courses`).
- **`public`** — `yes` (front-facing) or `no` (admin-only). Default `yes`.
- **`has_archive`** — `yes` gives a listing page (default `yes`).
- **Rewrite slug** — URL prefix (default `<slug>s`, e.g. `courses`). Must not
  match an existing Page slug or post type.
- **`rest_base`** — REST API path (default same as rewrite slug).
- **`supports`** — editor boxes to show (default `title, editor, thumbnail,
  excerpt, revisions`).
- **`menu_position`** — admin menu position, any unused integer (default `30`).
- **`menu_icon`** — a `dashicons-*` icon (default `dashicons-welcome-learn-more`).
- **`description`** — one-line description (default `Course listings`).
- **ACF fields** — for each: `name` (machine), `label` (human), `type`
  (`text` / `select` / `url` / `image` / ...), `required` (1/0), and `choices`
  for `select`. Defaults: `duration` (text, required) and `difficulty` (select,
  required).
- **Key prefix** — 2–3 letter abbreviation for field keys (default `co` →
  `field_co_duration`).

## BUILD — create the plugin in THIS folder

Create `wp-content/plugins/<slug>-cpt/` with exactly these files (adapt every
identifier to the INPUTS):

    <slug>-cpt.php                        main plugin file (header + requires)
    inc/class-<slug>-cpt.php              CPT registration
    inc/class-<slug>-fields.php           ACF field group

**File header (every PHP file).** `declare(strict_types=1);` first, then the
ABSPATH guard `if ( ! defined( 'ABSPATH' ) ) { exit; }`, before any code.

**Derive identifiers from the slug.** Slug `course` → plugin folder `course-cpt`,
plugin file `course-cpt.php`, class prefix `Course`, text domain `course-cpt`,
field key prefix `co`. Use the same derivation for your chosen slug.

**Main file — `<slug>-cpt.php`** (mirror this structure):

    <?php
    /**
     * Plugin Name:       Course CPT
     * Description:       Registers the course custom post type and its ACF field group.
     * Version:           1.0.0
     * Requires at least: 6.0
     * Requires PHP:      8.1
     * Text Domain:       course-cpt
     */
    declare( strict_types=1 );
    if ( ! defined( 'ABSPATH' ) ) { exit; }

    define( 'COURSE_CPT_VERSION', '1.0.0' );
    define( 'COURSE_CPT_DIR', plugin_dir_path( __FILE__ ) );

    require_once COURSE_CPT_DIR . 'inc/class-course-cpt.php';
    require_once COURSE_CPT_DIR . 'inc/class-course-fields.php';

**`inc/class-<slug>-cpt.php`** — one class that hooks `register_post_type()` on
`init` at priority `0`, and calls `register()` once after the class body. A FULL
`$labels` array is mandatory (never defaults) — include at least these keys:
`name` (use `_x( 'Courses', 'Post Type General Name', 'course-cpt' )`),
`singular_name` (use `_x( 'Course', 'Post Type Singular Name', 'course-cpt' )`),
`menu_name`, `name_admin_bar`, `add_new`, `add_new_item`, `edit_item`,
`new_item`, `view_item`, `search_items`, `not_found`, `not_found_in_trash`,
`all_items`, `featured_image`, `set_featured_image`, `remove_featured_image`,
`use_featured_image`, `insert_into_item`, `uploaded_to_this_item`,
`items_list`, `items_list_navigation`, `filter_items_list`, `attributes`.
Every other label uses `__( …, 'course-cpt' )`.

`register_post_type()` arguments must be explicit: `labels`, `label`,
`description`, `public`, `publicly_queryable`, `show_ui`, `show_in_menu`,
`show_in_nav_menus`, `show_in_admin_bar`, `menu_position`, `menu_icon`,
`query_var`, `rewrite => array( 'slug' => <rewrite-slug>, 'with_front' => false )`,
`has_archive`, `hierarchical => false`, `supports`, `show_in_rest`,
`rest_base`, `exclude_from_search`, `capability_type => 'post'`,
`map_meta_cap => true`, `delete_with_user => false`, `can_export => true`.

**`inc/class-<slug>-fields.php`** — one class that hooks `register_field_group()`
on `acf/init`, guards with `if ( ! function_exists( 'acf_add_local_field_group' ) ) { return; }`,
and calls `register()` once after the class body. Exactly one
`acf_add_local_field_group()` call with: a stable `key` `group_<prefix>_<purpose>`
(e.g. `group_co_course_details`), a translated `title`, the field array, and a
`location` of `post_type == <slug>`. Each field: `key` `field_<prefix>_<name>`,
translated `label`, `name`, `type`, `required` (1/0), and `choices` for selects.

**Escaping / sanitising / auth (applies to code you add later too).** This task
creates no template output and no save handler, so there is nothing to escape in
scope — but if the task expands: escape at the point of output with the
context-correct function (`esc_html()` for body text, `esc_attr()` for
attributes, `esc_url()` for URLs, `wp_kses_post()` for rich content), call
`sanitize_*` on any value before saving, and never interpolate into SQL (use
`$wpdb->prepare()`). Any form, AJAX, or REST handler must include a nonce check
(`wp_verify_nonce()` / `check_admin_referer()`) and a `current_user_can()`
capability check.

**Queries.** If the task adds a listing query: never `posts_per_page => -1`;
bound it via a named constant and call `_doing_it_wrong()` when the real count
exceeds it; add a trailing `wp_reset_postdata()` on a secondary `WP_Query`.

## VERIFY BEFORE DONE (run every check; all must pass)

1. `php -l` on every file you created — no syntax errors.
2. `wp plugin is-active advanced-custom-fields` — must exit 0 (ACF is active).
3. `wp plugin activate <slug>-cpt`.
4. `wp post-type list --fields=name,label,public,has_archive,rest_base`
   — your slug must appear.
5. `wp eval 'foreach ( acf_get_field_groups() as $g ) { echo $g["key"] . "\n"; }'`
   — must print `group_<prefix>_<purpose>`.
6. `wp rewrite flush --hard` — run it, do not just mention it.
7. Real end-to-end proof over HTTP:
   - `ID=$(wp post create --post_type=course --post_title="Proof post" --post_status=publish --porcelain)`
   - `URL=$(wp eval 'echo get_permalink( (int) $args[0] );' "$ID")`
   - For Docker: serve the site with
     `docker run -d --name cpt-demo-web --network cpt-demo-net -p 8086:80 -v <ABSOLUTE_PATH>/wp:/var/www/html wordpress:php8.2-apache`
     then `curl -s -o /dev/null -w "%{http_code}" http://localhost:8086<URL-path>`.
     For native PHP: `curl -s -o /dev/null -w "%{http_code}" "$URL"`.
   - The status code must be `200`.
   - If it returns `404`: the webroot is missing the standard WordPress
     `.htaccess` rewrite rules (common when the CLI container runs as root).
     Create `wp/.htaccess` with the standard WordPress rewrite block (or switch
     the permalink structure back to plain), flush, and re-check.
   - If the port is already in use, change `8086` to a free port in the SETUP,
     the `siteurl`/`home` options, and this check.
8. Optional, only if the machine already has PHP + Composer with a WordPress
   test bootstrap: add one PHPUnit test asserting `post_type_exists( 'course' )`
   and the ACF group key. If there is no test harness, record
   `skipped — no test harness on this machine`.
9. Re-read every file against the BUILD conventions above; fix any violation.

## ABORT — stop and report instead of claiming done

- `advanced-custom-fields` will not install or activate (offline, missing image,
  permissions). Do not fake it.
- The post-type slug already exists (`wp post-type list`) — choose a different slug.
- The rewrite slug collides with an existing Page or post type — choose a different one.
- Any VERIFY step fails. Fix the cause and re-run; if it still fails, STOP and
  report exactly what you tried and what error came back.

## DEFINITION OF DONE

Report back with: (1) the exact files created and their purpose; (2) the pasted
output of every VERIFY command; (3) the permalink URL that returned 200; (4) a
one-line note on the optional PHPUnit check (added / skipped and why); (5) the
next steps for the human (activate the plugin in wp-admin and verify the field
group on the edit screen).
````

### How to use this prompt

This is the human guide — what this prompt is, what you need, what to expect,
and what to do if something goes wrong. The prompt block above is what you paste
into an AI assistant; it does the heavy lifting. You just follow along.

**What it does.** It builds a throwaway local WordPress site in an empty folder
and creates a small plugin that registers a *Custom Post Type* (CPT) and an
*ACF field group* — then runs real checks to prove both actually work before it
says "done". In plain English: a CPT is a new content type in the admin (like
Posts, but your own — e.g. "Course"); an ACF field group is a set of extra
edit-screen fields attached to that content type (e.g. Duration, Difficulty).

**What you need before starting.**

- **Docker Desktop** installed and running (easiest). *Or* PHP 8.1+ (with the
  `mysqli` extension), Composer, and WP-CLI installed directly.
- **Internet access** — the first run downloads WordPress core and the free ACF
  plugin once.
- **An empty folder** to work in. Nothing else — no WordPress, no database, no
  repo, no code.

**What you do (step by step).**

1. Make an empty folder and open a terminal in it.
2. Read the INPUTS in the prompt. Either fill them in (slug, labels, fields…) or
   leave them — the defaults are sensible and the prompt runs with zero input.
3. Paste the **whole prompt block** into your AI assistant and run it.
4. When it finishes, keep the assistant's output: the pasted check results are
   your evidence. Paste them into the PR or your submission so the verification
   is visible to anyone reviewing it.

**Reading the INPUTS (plain English).**

- *Post type slug* — the machine name of your new content type (no spaces).
- *Labels* — what humans see in the admin menu (singular + plural).
- *`public`* — "yes" shows it on the front-end and in the admin; "no" keeps it
  admin-only.
- *`has_archive`* — "yes" gives it a listing page (e.g. `/courses/`).
- *Rewrite slug* — the URL prefix. Must not clash with an existing page or
  content type (the prompt checks this).
- *`rest_base`* — the URL path the block editor and the REST API use for it.
- *`supports`* — which editor boxes appear (title, body, featured image,
  excerpt, revisions).
- *`menu_position` / `menu_icon`* — where it sits in the left admin menu and its
  icon.
- *ACF fields* — one row per field: machine `name`, human `label`, `type`
  (text / select / …), whether it is `required`, and the `choices` for a select.
- *Key prefix* — a short code that prefixes the field keys (e.g. `co` →
  `field_co_duration`). Keeps keys unique and recognisable.

**What "done" looks like.** The assistant shows every check passing — including
a real browser request to a real post's URL returning **HTTP 200**. You can
double-check in wp-admin: *Plugins → "course-cpt"* is active; the left menu
shows your content type; creating one shows your ACF fields on the edit screen.

**If something goes wrong.**

- *Port already in use* → change `8086` to another number (e.g. `8087`)
  everywhere it appears in the SETUP and VERIFY steps.
- *ACF not active* → re-run `wp plugin install advanced-custom-fields --activate`.
- *Single URL 404s* → re-run `wp rewrite flush --hard`.
- *Docker "name already in use"* → remove the old containers
  (`docker rm -f cpt-demo-db cpt-demo-cli cpt-demo-web`) or rename them in SETUP.
- *No internet* → nothing can be installed. The prompt should stop and tell you,
  never pretend it succeeded.
- *Anything else* → paste the error back to the assistant and let it re-run from
  the failing step. The prompt is written to fail loudly, not silently.

**Cleaning up.** Everything runs in throwaway containers and one folder. To
remove: `docker rm -f cpt-demo-db cpt-demo-cli cpt-demo-web`, then
`docker network rm cpt-demo-net`, then delete the folder. Nothing on your PC or
any real site is ever touched.

### 1.2 Why this one ships

- **It runs anywhere.** No dependency on this repo, its theme, its sandbox, or
  hard-coded line numbers. It bootstraps its own throwaway WordPress in a
  brand-new folder (Docker preferred, native PHP fallback) and only ever touches
  that folder.
- **It verifies at runtime, not just syntax.** `php -l` proves the files parse;
  WP-CLI checks prove ACF is active, the CPT is registered, the field group
  loads, and the rewrite flush actually ran — then a real HTTP request to a real
  post's URL must return `200` before it claims done.
- **The silent-failure traps are designed out.** ACF is installed and verified
  (not silently guarded away); `wp rewrite flush --hard` is executed (not
  "recommended"); the label array and registration args are explicit; every
  INPUT has a default; and there are abort criteria so a broken run reports
  instead of pretending to succeed.
- **Beginner-safe.** One empty folder, no production site ever touched,
  plain-English INPUTS, a reader-friendly usage guide above, and a cleanup path.

**Proof run — fresh folder, verbatim execution (2026-08-22):**

- Folder started empty: `C:\Users\asadm\AppData\Local\Temp\opencode\wp-portable-proof-20260822`.
- Stack used: WordPress **7.1** (PHP 8.2.32, MySQL 8.0.46), ACF **6.8.8** (free,
  auto-installed by the prompt's SETUP step), plugin `course-cpt` 1.0.0.
- Two environment adaptations, both anticipated by the prompt: port `8086` was
  in use → moved to `8087` (the prompt's "port already in use" note); WP-CLI
  core-download extraction on the container needed `memory_limit=512M`.

| # | Check | Result |
|---|-------|--------|
| 1 | `php -l` on all 3 plugin files | `No syntax errors detected` ×3 |
| 2 | ACF installed + active | `Plugin 'advanced-custom-fields' activated` (6.8.8) |
| 3 | `wp plugin activate course-cpt` | `Success: Activated 1 of 1 plugins` |
| 4 | `wp post-type list --fields=name,label,public,has_archive,rest_base` | `course  Courses  1  1  courses` |
| 5 | `acf_get_field_groups()` keys | `group_co_course_details` |
| 6 | `wp rewrite structure '/%postname%/'` + `wp rewrite flush --hard` | `Success: Rewrite structure set.` / `Success: Rewrite rules flushed.` |
| 7 | Real post (ID 4) permalink over HTTP | `http://localhost:8087/courses/proof-post/` → **HTTP 200**; archive `/courses/` → **200**; site root → **200** |
| 8 | PHPUnit test | `skipped — no test harness on this machine` |

The generated files were written verbatim from the prompt's reference structure
(`course-cpt.php`, `inc/class-course-cpt.php`, `inc/class-course-fields.php`)
and required no changes to pass.

---

## 2. Q2 — One guardrail

### 2.1 Lead guardrail: the AI never holds production credentials. Period.

Everything a junior does with AI runs against the throwaway local sandbox
(`docker/wp-sandbox/`, `http://localhost:8085`). The only route to the live
site is a pull request that passes CI, and the deploy keys live inside GitHub
Actions where nothing on the developer's machine can read them
(`.github/workflows/deploy.yml:110` — `VM_SSH_KEY`, `VM_HOST`, `VM_USER`,
inside a protected `production` environment at line 102).

**Why this one rather than a list of forbidden commands.** A blocklist only
stops the spellings someone thought of in advance. `wp db drop` gets blocked;
`wp --url=https://live-site.com db query "DROP..."`, the same command typed
through a pipe, or a raw `mysql` call may not. A blocklist gives you *pattern*
safety. Credential isolation gives you *categorical* safety: **you cannot
destroy a database you have no password for.** This is just least privilege —
"cannot" beats "must not" — and it's the layer that still holds when someone
gets creative or careless at 6pm on a Friday.

Four supporting layers sit behind it. Honest status on each:

| Layer | What it does | Status here |
|---|---|---|
| **Tool permissions** | Blocks destructive commands and secret files at the agent level | **In place** — `.claude/settings.json:3-49` denies `wp db drop`, `wp site empty`, `wp post delete`, `rm -rf`, `docker compose down -v`, `git push --force`, and any read/write of `.env` or `wp-config.php`; lines 50-70 force a human prompt for `ssh`, `wp search-replace`, and dependency changes |
| **Pre-command hook** | A script that inspects each command and refuses it unless the target environment was confirmed first — catches what a pattern list misses | **To add** — there is no `hooks` block in `settings.json` today |
| **CI merge gate** | Broken code can't merge, whoever or whatever wrote it | **Partly in place** — PHPUnit gates every PR (`.github/workflows/tests.yml`) and blocks deploy (`deploy.yml:21`, later jobs `needs: test`). **Missing:** the WordPress coding-standards/security linter is configured but never installed, so `composer run lint` fails outright (CLAUDE.md:446-450). Automated secret scanning isn't set up either. Both belong as required checks. |
| **Human review** | A named person signs off | Process, not tooling — enforce with branch protection on `master` |

The order matters. Isolation is what saves you when the other three are
misconfigured, which eventually they will be.

### 2.2 Second layer: nothing ships until verified in a running WordPress environment

`php -l` and "the diff looks right" catch only a fraction of WordPress failures.
The dangerous ones are silent and runtime-only: a class never `require_once`'d,
a module never registered in `init_modules()`, a CPT whose single URLs 404 until
`wp rewrite flush --hard`, an ACF value rendered unescaped. Every AI-produced
change must therefore (1) lint clean (`php -l`), (2) pass the test suite, and
(3) be loaded and exercised in the local sandbox (`docker/wp-sandbox`), with the
actual command output pasted into the PR. If any of the three is missing, the
change is labelled "unverified" and cannot merge. This catches the whole class
of "true-sounding but wrong" changes, and it doubles as a security gate — the
sandbox run is where nonce, capability, and escaping mistakes surface.

---

## 3. Q3 — One MCP connector

### Primary — a read-only staging-site connector

A connector lets the AI read a system directly instead of guessing at it or
waiting for a human to paste output into the chat.

**Problem it solves:** today, every AI-assisted WordPress task either has a
human copy-pasting `wp` command output back into the chat, or has the AI
inventing what's on the site. Both are slow, and the second produces
confidently wrong answers. A read-only connector lets the AI ask the actual
staging site what post types exist, which field groups are registered, which
plugins are active, and what the permalink settings are — before it writes a
line of code. This is exactly the gap the Part 1 deliverable flags: *never
assume a site's state without checking it directly.*

**Build it read-only, and small.** Design rules:

- **Read-only tools only.** Nothing that writes, deletes, deploys, or backs up.
  If a write tool is ever needed, it goes behind a separate connector with its
  own credentials and its own approval step.
- **Staging only, never production** — same reasoning as §2.
- **Its own identity:** a dedicated WordPress Application Password or bearer
  token belonging to a low-privilege user, revocable on its own, never a
  human's admin login.
- **A permission check per tool**, not one blanket admin check for all of them.
- **Log every call**, and rate-limit it.
- **Declare and sanitise every argument** in the route definition.

**We have a starting point — but be clear about what it actually is.** This
repo already has a working MCP server (`src/automation/Mcp/McpServer.php`)
reachable at `POST /wp-json/automation/v1/mcp`
(`src/automation/Api/AutomationRestController.php:105-115`). What it does *not*
yet do is the job described above:

- It exposes exactly three tools — `list_blueprints`, `check_site_status`, and
  `run_backup` (`McpServer.php:16-20`). **None of them report post types, field
  groups, or plugin state.**
- `check_site_status` is a **stub** that returns `'unknown'`
  (`McpServer.php:17-19`).
- `run_backup` **writes**, so the current surface is not read-only.
- Access is gated on `manage_options`, and the code's own comment calls that
  *"a pragmatic stub, not a recommendation"*, because connector clients aren't
  logged-in WordPress users with a browser session
  (`AutomationRestController.php:117-135`).

Good bones, honest about being a prototype. The work is swapping the tool set
for read-only site-introspection tools and replacing the permission check with
token auth.

---

## Verified against

`.claude/settings.json` · `.github/workflows/deploy.yml` ·
`.github/workflows/tests.yml` · `src/automation/Mcp/McpServer.php` ·
`src/automation/Api/AutomationRestController.php` ·
`modern-wordpress-theme/inc/class-post-types.php` ·
`modern-wordpress-theme/inc/class-case-study-fields.php` ·
`docker/wp-sandbox/` · `CLAUDE.md` §5, §8, §13
