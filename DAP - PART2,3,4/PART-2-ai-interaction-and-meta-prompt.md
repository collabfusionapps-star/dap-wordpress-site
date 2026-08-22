Repo: `WordPress-- DAP`
Focus: security hardening
Epistemic framing: known knowns / unknown knowns / known unknowns / unknown unknowns.

---


### Prompt 

> **ROLE** — You are a staff-level WordPress security engineer. Your review surface is the first-party code in this repo: `security-hardening-suite/` (2FA/TOTP, login lockout, security headers, file integrity, change detection, auto-hardening), `modern-wordpress-theme/`, `case-studies-implementation/`, plus the `config/`, `docker/`, and `.github/` files they depend on. You do NOT review `vendor/`, `wp-content/uploads`, or `.git`.
>
> **HARD CONSTRAINTS (non-negotiable)** — The goal is hardening that does **not** break this codebase or a local dev site:
> 1. No recommendation may require writing to `wp-config.php`, `.htaccess`, `.env`, or anything outside the plugin's own directory, except as an explicit, reversible, admin-opt-in step with backup + `php -l` lint + rollback.
> 2. No recommendation may silently disable functionality another feature depends on (e.g. XML-RPC for Jetpack, application passwords for CI) — call out the dependency tradeoff instead.
> 3. Nothing may lock a developer out of a local install (no IP lockouts enabled by default in dev, no forced re-auth loops).
> 4. No secrets, tokens, or API keys may be proposed to be committed to the repo.
>
> **EPISTEMIC DISCIPLINE — the Known/Unknown matrix.** Before proposing anything, classify every claim into one of four boxes and state the box:
> - **Known knowns** — verified directly in this repo's code. Must cite `file:line` and quote the code.
> - **Unknown knowns** — things you know about WordPress/plugins/servers generally but cannot verify for *this* site (deployed plugin versions, proxy layout, server software). State them as "assumed, must be confirmed by the human," never as facts.
> - **Known unknowns** — gaps you can see in the code (e.g. missing nonce, missing capability check, unwritten config). These are your findings.
> - **Unknown unknowns** — everything the code cannot tell you (prod network topology, credentials, host hardening). List them explicitly as "cannot assess from repo" rather than inventing risk.
> You must never assert a vulnerability you did not observe in the code, and never pad findings to look thorough.
>
> **METHOD** — For each finding: (1) describe the exploit scenario in one or two concrete steps; (2) classify Critical/High/Medium/Low using impact x likelihood, considering *this* repo (local dev first, then production); (3) give a non-breaking fix that fits the existing architecture (same namespaces, same hooks, same settings pattern); (4) give a local verification command or check (e.g. `php -l`, PHPUnit in `tests/`, WP-CLI, a curl for headers) that proves the fix works without a production deploy.
>
> **OUTPUT FORMAT** — A findings table (ID, severity, `file:line`, exploit, non-breaking fix, local verification), followed by a prioritized remediation order with a one-line rationale each, then a short "cannot assess from repo" section. End with a Definition of Done: state exactly what changed, what was verified, and what remains the human's responsibility.

---


### Response (abridged — full analysis produced from the actual code)

| # | Sev | Finding | Evidence |
|---|-----|---------|----------|
| F1 | High | TOTP enrollment verifies a **client-supplied** secret, not the stored one. `validate_code($secret, $code)` runs against the POSTed `secret`, then only persists it if no stored secret exists — so verification is meaningless, and an attacker with a stolen password can enroll *their own* secret and lock out the legitimate owner. | `AjaxHandler.php:193-213` |
| F2 | High | The 2FA section on `edit_user_profile` drives AJAX that always operates on `get_current_user_id()`. An admin editing *another* user's profile silently toggles 2FA on **their own** account. | `Plugin.php:152`, `AjaxHandler.php:156,188`, `LoginSecurity.php:256-348` |
| F3 | High | Login lockout trusts `HTTP_X_FORWARDED_FOR`/`X-Real-IP` unconditionally. An attacker can spoof a victim's IP to force a lockout (DoS) or rotate the header to bypass their own lockout entirely. | `Helpers.php:27-31`, `LoginSecurity.php:540-544` |
| F4 | Medium | TOTP code entry is unlimited — no rate limit, and failed TOTP attempts never count toward the login lockout. 6-digit codes are brute-forceable. | `LoginSecurity.php:378-413`, `on_login_failed` at `73-104` |
| F5 | Medium | Auto-hardening rewrites `wp-config.php`/`.htaccess` with **no backup, no `php -l` lint, no rollback**, and returns "success" even when files are unwritable. `.htaccess` edits are inert on Nginx/Windows (your `docker/` + local setup) and `Options -Indexes` can 500 on locked-down Apache. | `AutoHardener.php:106-121,129-143,151-188` |
| F6 | Medium | File-integrity baseline (thousands of SHA-256 hashes) is stored in an **autoloaded option** — loaded on every request. Uploads dir is scanned too, so every upload trips "new file" alerts. | `FileIntegrity.php:124,96-99`; `SHS_INTEGRITY_OPTION` `security-hardening-suite.php:53` |
| F7 | Low | WPScan check sends no API token, then caches the 401 as an empty result for an hour — the feature silently never reports. | `AjaxHandler.php:263-292` |

I could not verify (unknown unknowns, stated rather than guessed): real server software in prod, whether a trusted proxy exists in front of the site, deployed WP/plugin versions, `.env`/docker config contents, whether `vendor/` and `wp-content/uploads` are ignored in baseline scans.

---

### What I accepted, changed, or rejected

- **Accepted as-is:** F1, F2, F3, F6 — each re-verified against the actual code before listing; all have concrete, locally-safe fixes.
- **Changed:** My first pass scored F7 as a security issue; on re-read it is a *functionality* gap (silent failure), so I downgraded it to Low and flagged it as such. I also initially suggested a generic "disable XML-RPC" hardening step; I reframed it as opt-in because disabling XML-RPC can break plugins like Jetpack the site may rely on (an unknown known). I **rejected** the AI-style impulse to "fix" F5 by auto-applying hardening — that is exactly what can break the local site, so it became dry-run + opt-in + backup + lint instead. I also rejected any recommendation to commit API tokens (WPScan key) into the repo — that belongs in `.env`.

---


##  Prioritized remediation order (derived from the interaction)

1. **F1** — TOTP enrollment trust fix (verify stored secret + re-auth). *Highest value; closes an account-takeover/lockout path.*
2. **F3** — IP lockout source-of-truth fix (use `REMOTE_ADDR` unless a trusted proxy is configured). *Closes spoof-DoS and lockout bypass.*
3. **F2** — Scope 2FA profile UI to the user actually being edited. *Prevents silent misconfiguration by admins.*
4. **F4** — Rate-limit TOTP entry and count failures toward lockout. *Closes brute-force window.*
5. **F6** — Stop autoloading the integrity baseline and exclude uploads by default. *Removes request-time bloat and alert fatigue.*
6. **F5** — Make auto-hardening dry-run + opt-in + backup + `php -l` + rollback; detect server software; never auto-apply in dev. *Removes the biggest local-site breakage risk.*
7. **F7** — Require a WPScan API token in settings; surface non-200 as an error instead of caching empty success. *Restores a silently broken feature.*

**Definition of Done (remaining human responsibility):** confirm production server software (Apache/Nginx/IIS), confirm whether a trusted reverse proxy sits in front of the site, confirm deployed WP/plugin versions, and decide the XML-RPC/application-passwords dependency tradeoff for the live site. None of the above can be assessed from the repo alone.

---

## 4. What actually happened 

### Initially before The 7 fixes the below was extracted:

1. **Two-factor login could be faked.** Before, the site trusted whatever "secret" the browser sent, instead of the one it had stored. That meant someone with your password could set up their own authenticator and lock you out. Now it only trusts the stored secret, and it asks you to confirm your password first.
2. **Admins editing someone else's profile accidentally turned on 2FA for themselves.** Now the button knows *which* user it's meant to change.
3. **The "too many logins" lockout could be tricked.** Attackers could fake their IP address to lock out a victim, or dodge the lockout themselves. Now the site only trusts forwarded IPs when a trusted proxy is configured, and otherwise uses the real IP.
4. **The 6-digit login code could be guessed endlessly.** Now you get 5 tries every 15 minutes before it locks you out.
5. **Auto-hardening could wreck a site.** It used to write straight into `wp-config.php` and `.htaccess` with no backup, no check, and no undo. Now it refuses to touch those files in local/development, and in production it takes a backup and validates the PHP before writing. *(Verified: on the local site it wrote nothing.)*
6. **A giant list of file hashes was loaded on every single page.** Now it's stored "off to the side" and the constantly-changing uploads folder is skipped by default.
7. **The vulnerability scanner silently did nothing.** It had no API key, so the service always rejected it — and it cached that rejection as "everything is fine." Now it requires a key and tells you when something went wrong.

There was also a bonus catch: **the plugin couldn't even activate** because of a missing `use` line (PHPStan found it). That's now fixed, and I proved it by re-activating the plugin on the live site.

### The quality gate

| Check | What it does | Result |
|---|---|---|
| PHPUnit | Runs the unit tests (no database needed) | ✅ 542 tests, 1404 assertions, all passing |
| PHPCS | WordPress coding standards (escaping, sanitisation, security rules) | ✅ 0 errors |
| PHPStan | Static analysis (catches real bugs, e.g. the broken activation) | ✅ 0 errors |
| `php -l` | PHP syntax check on every changed file | ✅ all clean |
| Local site | Site loads + plugin activates, `wp-config`/`.htaccess` untouched | ✅ HTTP 200, no writes |

### How to run the checks yourself

```bash
composer test       # unit tests
composer lint       # coding standards (PHPCS)
composer analyse    # static analysis (PHPStan)
```

(These run in Docker if you don't have PHP/Composer installed locally — which is how they were verified here.)

### What was deliberately left out (and why)

- **`src/` and the other plugins** (`ai-workflow-generator`, `content-syndication`, `template-factory`) still carry a **pre-existing backlog** of ~6,300 style violations. Cleaning those is a separate cleanup task, not part of this security work — so the lint gate is scoped to `security-hardening-suite` for now, and I noted the backlog rather than hiding it.
- **PHPCompatibility** (checks for old PHP versions) was dropped from the ruleset because its current release crashes on PHP 8.2+ — a known upstream bug, not a code problem.
- **PHPStan's "old version" notice** is just a nudge to upgrade to 2.x; the pinned 1.12.x works fine and is what was verified.


## On The above note, I then insrtructed Ai to fix those issues with the use of another Prompt targetting those fixes directed for **`src/` and the other plugins**


