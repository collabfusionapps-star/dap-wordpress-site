<?php
/**
 * Uninstall handler for Security Hardening Suite.
 *
 * Removes all plugin options, user meta, and scheduled cron events
 * when the plugin is deleted via the WordPress admin.
 *
 * @package SHS
 * @since   1.0.0
 */

// If uninstall is not called from WordPress, exit.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}

// ---------------------------------------------------------------------------
// Remove plugin options
// ---------------------------------------------------------------------------

$options_to_delete = array(
    'shs_settings',
    'shs_file_integrity',
    'shs_audit_log',
    'shs_db_version',
    'shs_ip_lockouts',
    'shs_login_attempts',
    'shs_change_snapshot',
    'shs_dismissed_notices',
);

foreach ( $options_to_delete as $option_name ) {
    delete_option( $option_name );

    // For multisite, delete from each site.
    if ( function_exists( 'is_multisite' ) && is_multisite() ) {
        delete_site_option( $option_name );
    }
}

// ---------------------------------------------------------------------------
// Remove user meta (TOTP secrets and 2FA settings)
// ---------------------------------------------------------------------------

$user_meta_keys = array(
    'shs_totp_secret',
    'shs_totp_enabled',
);

// Delete from all users efficiently.
foreach ( $user_meta_keys as $meta_key ) {
    delete_metadata( 'user', 0, $meta_key, '', true );
}

// ---------------------------------------------------------------------------
// Clear scheduled cron events
// ---------------------------------------------------------------------------

$cron_hooks = array(
    'shs_daily_integrity_check',
    'shs_hourly_change_detection',
);

foreach ( $cron_hooks as $hook ) {
    $timestamp = wp_next_scheduled( $hook );
    if ( $timestamp ) {
        wp_unschedule_event( $timestamp, $hook );
    }
}

// ---------------------------------------------------------------------------
// Remove transients used by the plugin
// ---------------------------------------------------------------------------

global $wpdb;

// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
$wpdb->query(
    $wpdb->prepare(
        "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
        $wpdb->esc_like( '_transient_shs_vuln_' ) . '%'
    )
);

// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
$wpdb->query(
    $wpdb->prepare(
        "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
        $wpdb->esc_like( '_transient_timeout_shs_vuln_' ) . '%'
    )
);
