## Description

<!-- What does this change and why? Reference the issue / audit finding if any. -->

## Security checklist (required)

- [ ] All dynamic output is escaped (`esc_html`, `esc_attr`, `esc_url`, `wp_kses`).
- [ ] All `$_POST`/`$_GET`/`$_REQUEST` input is unslashed and sanitized before use.
- [ ] Every privileged action verifies a nonce and checks capabilities (`current_user_can`).
- [ ] No new database queries bypass `$wpdb->prepare()`.
- [ ] No secrets, tokens, or API keys are committed.
- [ ] Nothing writes to `wp-config.php`, `.htaccess`, or `.env` outside an explicit, reversible, linted, backup-then-write path guarded against local/development environments.

## Testing checklist (required)

- [ ] New/changed behavior has focused unit tests under `tests/`.
- [ ] `composer test` (PHPUnit) passes — run `vendor/bin/phpunit --no-coverage` if you lack a coverage driver.
- [ ] `composer lint` (PHPCS) passes with no new violations.
- [ ] `composer analyse` (PHPStan) passes with no new errors.
- [ ] `php -l` passes on every changed PHP file.

## Local-site safety (required)

- [ ] The local site (Docker sandbox / `demo.sh`) still loads and the changed feature works.
- [ ] No lockout, re-auth loop, or auto-hardening step can lock a developer out.
- [ ] New CPT/rewrite changes were verified with `wp rewrite flush --hard`.

## Screenshots / evidence (if applicable)

<!-- Paste relevant logs or screenshots. -->
