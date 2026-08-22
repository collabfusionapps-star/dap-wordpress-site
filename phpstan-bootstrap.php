<?php
declare(strict_types=1);

/**
 * PHPStan bootstrap: defines constants the SHS plugin sets at runtime from
 * `security-hardening-suite.php` (via dynamic `define()` expressions PHPStan
 * cannot statically evaluate), plus WPINC which WordPress core defines.
 */

define( 'SHS_VERSION', '1.0.0' );
define( 'SHS_PLUGIN_DIR', __DIR__ . '/security-hardening-suite/' );
define( 'SHS_PLUGIN_URL', 'https://example.test/wp-content/plugins/security-hardening-suite/' );
define( 'SHS_OPTION_NAME', 'shs_settings' );
define( 'SHS_INTEGRITY_OPTION', 'shs_file_integrity' );
define( 'SHS_LOG_OPTION', 'shs_audit_log' );
define( 'SHS_DB_VERSION_OPTION', 'shs_db_version' );
define( 'WPINC', 'wp-includes' );
