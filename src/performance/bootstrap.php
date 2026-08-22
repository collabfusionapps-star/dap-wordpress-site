<?php
/**
 * Performance Module Bootstrap
 *
 * Registers the performance WP-CLI commands and hooks into the WordPress
 * initialization process. Loaded from the theme's functions.php.
 *
 * @package ModernTheme\Performance
 * @since   1.0.0
 */

declare(strict_types=1);

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Register performance WP-CLI commands.
add_action(
	'cli_init',
	function (): void {
		if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
			return;
		}

		\WP_CLI::add_command( 'perf', 'ModernTheme\\Performance\\Command\\PerfCommand' );
	}
);
