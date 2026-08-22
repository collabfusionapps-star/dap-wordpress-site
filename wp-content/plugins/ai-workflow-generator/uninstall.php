<?php
/**
 * Uninstall handler for AI Workflow Generator.
 *
 * @package AIWorkflowGenerator
 * @since   1.0.0
 */

// If uninstall not called from WordPress, exit.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// Clean up all plugin data.
global $wpdb;

$tables = array(
	$wpdb->base_prefix . 'wfg_workflows',
	$wpdb->base_prefix . 'wfg_workflow_versions',
	$wpdb->base_prefix . 'wfg_workflow_triggers',
	$wpdb->base_prefix . 'wfg_workflow_runs',
	$wpdb->base_prefix . 'wfg_workflow_run_steps',
	$wpdb->base_prefix . 'wfg_workflow_logs',
	$wpdb->base_prefix . 'wfg_workflow_meta',
);

foreach ( $tables as $table ) {
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$wpdb->query( "DROP TABLE IF EXISTS {$table}" );
}

// Delete plugin options.
delete_option( 'wfg_db_version' );
delete_option( 'wfg_settings' );

// Clear scheduled cron hooks.
$cron_hook_prefix = 'wfg_scheduled_run_';
$crons = _get_cron_array();
if ( ! empty( $crons ) ) {
	foreach ( $crons as $timestamp => $hooks ) {
		foreach ( $hooks as $hook_name => $hook_events ) {
			if ( str_starts_with( $hook_name, $cron_hook_prefix ) ) {
				foreach ( $hook_events as $key => $args ) {
					wp_unschedule_event( $timestamp, $hook_name, $args['args'] ?? array() );
				}
			}
		}
	}
}
