<?php
/**
 * Plugin deactivation handler.
 *
 * @package SHS\Core
 * @since   1.0.0
 */

namespace SHS\Core;

use SHS\Utils\Logger;

/**
 * Fired during plugin deactivation.
 *
 * Clears scheduled cron events. Does NOT remove options or settings
 * so that reactivation preserves configuration.
 *
 * @since 1.0.0
 */
class Deactivator {

    /**
     * Performs deactivation tasks.
     *
     * @since 1.0.0
     * @return void
     */
    public static function deactivate(): void {
        if ( ! current_user_can( 'activate_plugins' ) ) {
            return;
        }

        self::clear_cron_events();

        Logger::log( 'Plugin deactivated.' );
    }

    /**
     * Removes all scheduled cron events created by the plugin.
     *
     * @since 1.0.0
     * @return void
     */
    private static function clear_cron_events(): void {
        $hooks = array(
            'shs_daily_integrity_check',
            'shs_hourly_change_detection',
        );

        foreach ( $hooks as $hook ) {
            $timestamp = wp_next_scheduled( $hook );
            if ( $timestamp ) {
                wp_unschedule_event( $timestamp, $hook );
            }
        }
    }
}
