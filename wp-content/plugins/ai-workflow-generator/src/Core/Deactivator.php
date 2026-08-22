<?php
/**
 * Plugin deactivation handler.
 *
 * @package AIWorkflowGenerator\Core
 * @since   1.0.0
 */

namespace WPAgency\WorkflowGenerator\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Fired during plugin deactivation.
 *
 * Flushes rewrite rules and unschedules cron hooks.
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
		// Unschedule all workflow cron jobs.
		$cron_hook = 'wfg_scheduled_run';
		$crons     = _get_cron_array();

		if ( ! empty( $crons ) ) {
			foreach ( $crons as $timestamp => $hooks ) {
				if ( isset( $hooks[ $cron_hook ] ) ) {
					foreach ( $hooks[ $cron_hook ] as $key => $args ) {
						wp_unschedule_event( $timestamp, $cron_hook, $args['args'] ?? array() );
					}
				}
			}
		}

		flush_rewrite_rules();
	}
}
