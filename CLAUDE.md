# CLAUDE.md

Working guide for this repository. Read it before changing code. It exists so a
developer new to the repo — or an AI assistant working here — can get reliable
results without reverse-engineering every module.

## What this repo is

Not a single WordPress install. This is a WordPress "agency automation"
monorepo: a PHP automation library (`wp ai` and `wp perf` WP-CLI commands), a
theme, several plugins, and Docker infrastructure. Each component is
bind-mounted into a disposable WordPress container, so code lives here and runs
there.

## Hard limits — read first

The AI never does these, even when asked "just to make it work":

- **Never edit, create, or commit** `wp-config.php`, `.htaccess`, `.env`,
  `.sandbox-credentials`, DB dumps (`*.sql`), or `wp-content/uploads/`. Config
  belongs in `config/` or theme code; secrets belong nowhere in the repo.
- **No plugin/theme installs or activations** from `wp-admin` or
  `wp plugin install`. The only sanctioned install path is
  `docker/wp-sandbox/setup.sh` (installs core + ACF). Any other plugin change
  needs explicit approval.
- **Never modify WordPress core** (`wp-admin/`, `wp-includes/`), and never
  hand-edit committed build output or dependencies (`dist/`, `vendor/`).
- **No destructive WP-CLI** on any site: `db drop/import/reset`,
  `core reinstall`, forced flushes. Read-only or targeted operations only.
- **Never remove or weaken a nonce or `current_user_can()` check** to make a
  feature "work". This is merge-blocking.
- **No direct pushes to `master`/`main`** — CI deploys on push to `master`
  (`.github/workflows/deploy.yml`). Work on a `feature/` branch and open a PR.

## Commands

PHP >= 8.1. PHPUnit ^10.

- Tests: `composer test` — or `vendor/bin/phpunit --no-coverage` when you have
  no coverage driver (phpunit.xml declares a coverage block, so without
  pcov/xdebug it errors; CI uses `--coverage-text` with pcov).
- Single test: `vendor/bin/phpunit tests/Theme/CaseStudyQueryTest.php`; filter:
  `--filter Class::testName`.
- Static analysis: `composer analyse` (phpstan) — currently clean.
- Lint: `composer lint` runs `phpcs --standard=phpcs.xml.dist
  security-hardening-suite`. WPCS and PHPCompatibility are installed.
- Theme JS (`modern-wordpress-theme/`): `npm ci`, `npm run build` (webpack,
  output committed to `dist/`), `npm run lint`, `npm run dev` (watch).
- Full local demo (Docker): `./demo.sh` — provisions `docker/wp-sandbox`, serves
  WordPress at http://localhost:8085, and runs real REST + command-injection
  proofs.

**This machine does not have `php`, `composer`, or `wp` on PATH** (Windows /
OneDrive-synced folder). Run PHP via Docker instead:

```
docker run --rm -v "${PWD}:/app" -w /app php:8.2-cli php vendor/bin/phpunit --no-coverage
```

## Site structure / theme setup

- `src/` — root Composer library (PSR-4): `AgencyAutomation\` → `src/`,
  `AgencyAutomation\Automation\` → `src/automation/`,
  `ModernTheme\Performance\` → `src/performance/`,
  `AgencyAutomation\Schema\` → `src/schema/`.
  - `src/automation/` — `wp ai` commands (site-generate, blueprint, provision,
    optimize, destroy, backup, gcp-deploy, incident-check, client-report,
    mcp-serve) plus REST `POST /wp-json/automation/v1/graphql`.
  - `src/performance/` — `wp perf` commands: `audit`, `report`, `monitor`,
    `warmup`.
  - `src/schema/` — schema.org markup, internal linking, QA (`wp schema`,
    `wp links`, `wp qa`).
- `modern-wordpress-theme/` — the theme. `inc/` = PHP classes, `blocks/` = ACF
  blocks, `database/` = migrations, `dist/` = committed build output.
- `wp-content/plugins/` — `ai-workflow-generator`, `content-syndication`,
  `template-factory`.
- `security-hardening-suite/` — plugin living at repo root, mounted into
  `wp-content/plugins/`. **Do not relocate or rename it.**
- `case-studies-implementation/` — standalone reference copy of the case-study
  CPT feature (mirrors theme `inc/`).
- `config/` — env-driven config arrays (`automation.php`, `performance.php`);
  read from constants, then `getenv()`.
- `tests/` — `bootstrap.php` stubs WordPress (see Testing); suites: Automation,
  Performance, Plugins, Schema, Theme.

## Theme bootstrap and the mount quirk

`modern-wordpress-theme/functions.php` does four things, in order:

1. Loads `__DIR__/vendor/autoload.php` (the theme keeps its own `vendor/`).
2. Loads `../src/{performance,automation,schema}/bootstrap.php` — `src/` is
   expected as a **sibling** of the theme directory.
3. Defines the `MODERN_THEME_*` constants.
4. Hand-`require_once`s every `inc/class-*.php` — there is **no autoloader** for
   theme classes.

**Why this matters.** A new `inc/` class that isn't added to that list loads
nothing. It doesn't error at parse time — it silently never runs. Register a
new module in **both** places: the `require_once` list in `functions.php` and
`Theme::init_modules()` in `inc/class-theme.php` — never `add_action()` from
`functions.php`. Docker mounts replicate the layout exactly: `src/` is mounted
at both `wp-content/themes/src` and
`wp-content/themes/modern-wordpress-theme/src`, and the root `vendor/` is
mounted into the theme directory. Because each `require` is guarded with
`file_exists()`, a broken mount does not fail loudly: `wp ai` and `wp perf`
simply stop registering. If you change a mount path, keep both copies
consistent.

## Docker and deployment

- `docker/wp-sandbox/` — disposable local WordPress at http://localhost:8085.
  `setup.sh` installs core + ACF and activates theme/plugins; credentials go to
  `.sandbox-credentials` (gitignored).
- `docker/production/` — the GCP VM stack (Caddy, WordPress, MySQL, Redis,
  wpcli), deployed by CI on push to `master`. Requires
  `docker/production/.env` and the `VM_HOST`/`VM_USER`/`VM_SSH_KEY` secrets.
- Deploy extracts artifacts **in place** — never `rm -rf vendor/` or `dist/`
  first; they are live bind mounts — and runs `wp rewrite flush --hard`
  afterwards.

## Coding conventions

**CPTs and ACF fields are code, not plugins.** Register post types in
`Post_Types` (`inc/class-post-types.php`) and field groups with
`acf_add_local_field_group()` on `acf/init`
(`inc/class-case-study-fields.php` is the reference). No CPT-UI-style plugin
does this work.

- **Adding/changing a CPT requires `wp rewrite flush --hard`**, or its single
  URLs 404. WordPress caches rewrite rules in an option; only a flush rebuilds
  them.
- **File header.** `declare(strict_types=1);`, then `namespace`, then the
  `ABSPATH` guard (`if ( ! defined( 'ABSPATH' ) ) { exit; }`).
- **Escaping / sanitizing / auth.** Escape every value at output (`esc_html()`,
  `esc_attr()`, `esc_url()`, `wp_kses_post()`). `get_field()`/`the_field()`
  return raw values — escape ACF values at output. No raw SQL — use
  `$wpdb->prepare()`. Keep nonce and `current_user_can()` checks on every form
  handler, AJAX, or REST route.
- **Queries.** Never `posts_per_page => -1`. Bound queries with a named const
  (`Case_Study_Query::MAX_RESULTS` is the pattern) and use `wp_count_posts()`.
  When ordering by meta, use `'relation' => 'OR'` with both `EXISTS` and
  `NOT EXISTS` clauses so posts missing the key aren't dropped. A secondary
  `WP_Query` needs an explicit `post_type` and a trailing
  `wp_reset_postdata()`.
- **ACF field keys** use stable prefixed names: group `group_<thing>_<purpose>`,
  fields `field_<prefix>_<name>`. Text domain `modern-theme`.
- **WP-CLI command files** guard with
  `if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) { exit; }` — keep the guard and the
  constant.

## Site gotchas

- The front page 301-redirects to `/case-studies/`
  (`template_redirect` in `inc/class-theme.php`). Case Studies is the only
  public section of the site.
- Registered CPTs: `project`, `testimonial`, `team_member`, `service`,
  `portfolio`, `case_study` (`inc/class-post-types.php`). `case_study` is the
  flagship.
- Main search is whitelisted to `post`, `project`, `case_study`
  (`pre_get_posts` in `inc/class-theme.php`).
- The front-end admin bar is hidden for non-administrators (intended).
- **Windows / OneDrive.** Files live in a OneDrive-synced folder: paths must
  stay short, and sync can transiently lock files — retry on
  `permission denied`. Never run destructive shell commands on the repo.

## Performance tooling

`wp perf` runs in the sandbox or on a staging site:

- `wp perf audit <url>` — PageSpeed + database + assets + images + caching;
  produces prioritized recommendations.
- `wp perf report [<url>]` — dashboard from stored audit snapshots.
- `wp perf monitor [--url=<url>]` — live health and trend dashboard.
- `wp perf warmup [--urls=...]` — warms the page cache.

When a site is slow, run `wp perf audit` first instead of guessing: the
diagnosis is the deliverable, not the fix. A slow query on a cache-enabled site
and a missing object cache look identical from the homepage — measure before you
change anything. Config lives in `config/performance.php`.

## Testing without WordPress

Tests run standalone through `tests/bootstrap.php`, which stubs WP functions
and classes (`WP_Post`, `WP_Error`, `wpdb`, `WP_Query`, `WP_CLI`) and defines
`WP_CLI`, `ABSPATH`, etc. No MySQL or WordPress needed.

- New code calling a WP function that isn't stubbed yet fails with "Call to
  undefined function" — add the stub to `tests/bootstrap.php`.
- Per-test overrides use
  `$GLOBALS['_wp_function_overrides']['function_name'] = callable;`. Some stubs
  honor this registry; some don't.
- Removing the `WP_CLI` guard/constant makes the whole test process exit
  silently with code 0 — preserve both.

## Security

- **No secrets in the repo.** `.env`, `wp-config.php`, and `.sandbox-credentials`
  are gitignored and never committed; deploy secrets live only in GitHub
  Actions (`VM_SSH_KEY`, `VM_HOST`, `VM_USER`).
- **Escape at output, sanitize on save.** Covered in Conventions — it is the
  security baseline for every template and REST response.
- **Never weaken auth checks.** A missing or removed nonce or
  `current_user_can()` check is a merge-blocking defect.
- **Production WordPress runs with debug off.** `WP_DEBUG`/`SCRIPT_DEBUG`
  disabled; PHP errors log to disk, never display.
- **Hardening plugin.** `security-hardening-suite/` (mounted into
  `wp-content/plugins/`) is the repo's hardening reference — run it as part of
  a release, not an afterthought.
- **Dependencies.** `composer audit` and plugin updates are tested in the
  sandbox before any release.

## Shipping changes — requirements before a PR

Branches and commits keep history reviewable:

- Work on `feature/<slug>` branches. Never push to `master`/`main`.
- Conventional Commits: `type(scope): subject` (e.g. `fix(case-study): escape
  ACF value in single template`). One concern per commit; no "wip", no
  "refactor + feature + typo" soup.
- Fill `.github/PULL_REQUEST_TEMPLATE.md` completely — the security and testing
  checklists are merge-blocking, not aspirational.

Before a PR opens, every item below must hold, with the actual command output
pasted into the PR description as evidence:

1. `php -l` is clean on every added/changed file.
2. `composer lint` (PHPCS) passes with no new violations.
3. `composer analyse` (PHPStan) passes with no new errors.
4. The test suite passes (`vendor/bin/phpunit --no-coverage`).
5. The change is loaded and exercised in the local sandbox
   (`docker/wp-sandbox`) — paste the smoke-test result.
6. New/changed CPT or rewrite rules are verified with
   `wp rewrite flush --hard` (paste output).

Changes that fail any of these are unverified and will not merge. This catches
the failure modes that "the diff looks right" misses: a class never
`require_once`'d, a module never registered, a CPT 404ing until a rewrite
flush, an unescaped ACF value.
