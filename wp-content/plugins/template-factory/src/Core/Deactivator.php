<?php
/**
 * Plugin deactivation handler.
 *
 * @package TemplateFactory\Core
 * @since   1.0.0
 */

namespace WPAgency\TemplateFactory\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Fired during plugin deactivation.
 *
 * Flushes rewrite rules and performs cleanup that should not persist.
 *
 * @since 1.0.0
 */
class Deactivator {

	/**
	 * Perform deactivation tasks.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public static function deactivate(): void {
		flush_rewrite_rules();
	}
}
