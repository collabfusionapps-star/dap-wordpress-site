<?php
/**
 * Plugin activation handler.
 *
 * @package SHS\Core
 * @since   1.0.0
 */

namespace SHS\Core;

use SHS\Security\AutoHardener;
use SHS\Security\FileIntegrity;
use SHS\Utils\Logger;

/**
 * Fired during plugin activation.
 *
 * Sets default options, applies auto-hardening, schedules cron events,
 * and builds the initial file integrity baseline.
 *
 * @since 1.0.0
 */
class Activator {

    /**
     * Performs activation tasks.
     *
     * @since 1.0.0
     * @return void
     */
    public static function activate(): void {
        if ( ! current_user_can( 'activate_plugins' ) ) {
            return;
        }

        self::set_default_options();
        self::apply_auto_hardening();
        self::schedule_cron_events();
        self::build_integrity_baseline();

        Logger::log( 'Plugin activated.' );
    }

    /**
     * Sets default options if they do not already exist.
     *
     * @since 1.0.0
     * @return void
     */
    private static function set_default_options(): void {
        if ( false === get_option( SHS_OPTION_NAME ) ) {
            $defaults = array(
                'auto_harden'                    => 1,
                'disable_file_edit'              => 1,
                'disable_xmlrpc'                 => 1,
                'disable_directory_listing'      => 1,
                'harden_wp_config'               => 1,
                'disable_application_passwords'  => 1,

                'file_integrity_enabled'         => 1,
                'file_integrity_include_uploads' => 0,

                'change_detection_enabled'       => 1,

                'hsts_enabled'                   => 0,
                'hsts_max_age'                   => 31536000,
                'hsts_include_subdomains'        => 0,
                'csp_enabled'                    => 0,
                'csp_policy'                     => "default-src 'self';",
                'x_frame_options'                => 1,
                'x_frame_value'                  => 'SAMEORIGIN',
                'x_content_type_options'         => 1,
                'referrer_policy'                => 1,
                'referrer_policy_value'          => 'strict-origin-when-cross-origin',
                'permissions_policy'             => 1,
                'permissions_policy_value'       => 'camera=(), microphone=(), geolocation=()',

                'login_limit_enabled'            => 1,
                'login_max_attempts'             => 5,
                'login_lockout_duration'         => 15,
                'captcha_enabled'                => 0,
                'captcha_site_key'               => '',
                'captcha_secret_key'             => '',
                'totp_enabled'                   => 0,

                'trusted_proxies'                => '',
                'wpscan_api_token'               => '',
            );

            add_option( SHS_OPTION_NAME, $defaults );
        }

        // Ensure log option exists.
        if ( false === get_option( SHS_LOG_OPTION ) ) {
            add_option( SHS_LOG_OPTION, array() );
        }

        // Set database version.
        update_option( SHS_DB_VERSION_OPTION, SHS_VERSION );
    }

    /**
     * Applies the auto-hardening configurations.
     *
     * @since 1.0.0
     * @return void
     */
    private static function apply_auto_hardening(): void {
        $hardener = new AutoHardener();
        $hardener->apply_all();
    }

    /**
     * Schedules cron events if they are not already scheduled.
     *
     * @since 1.0.0
     * @return void
     */
    private static function schedule_cron_events(): void {
        if ( ! wp_next_scheduled( 'shs_daily_integrity_check' ) ) {
            wp_schedule_event( time(), 'daily', 'shs_daily_integrity_check' );
        }

        if ( ! wp_next_scheduled( 'shs_hourly_change_detection' ) ) {
            wp_schedule_event( time(), 'hourly', 'shs_hourly_change_detection' );
        }
    }

    /**
     * Builds the initial file integrity baseline.
     *
     * @since 1.0.0
     * @return void
     */
    private static function build_integrity_baseline(): void {
        $integrity = new FileIntegrity();
        $integrity->build_baseline();
    }
}
