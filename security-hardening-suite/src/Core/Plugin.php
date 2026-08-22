<?php
/**
 * Main plugin bootstrap class.
 *
 * @package SHS\Core
 * @since   1.0.0
 */

namespace SHS\Core;

use SHS\Admin\AdminPage;
use SHS\Admin\AjaxHandler;
use SHS\Security\AutoHardener;
use SHS\Security\FileIntegrity;
use SHS\Security\ChangeDetection;
use SHS\Security\SecurityHeaders;
use SHS\Security\LoginSecurity;
use SHS\Reports\ReportGenerator;
use SHS\Utils\Logger;

/**
 * Plugin class.
 *
 * Acts as the central registry for all plugin components. Hooks into
 * WordPress lifecycle to set up admin pages, enqueue assets, load
 * text domain, and register scheduled events.
 *
 * @since 1.0.0
 */
class Plugin {

    /**
     * Array of instantiated service objects.
     *
     * @since 1.0.0
     * @var   array
     */
    private array $services = array();

    /**
     * Whether the plugin has been initialized.
     *
     * @since 1.0.0
     * @var   bool
     */
    private bool $initialized = false;

    /**
     * Initializes the plugin: registers hooks, loads services.
     *
     * @since 1.0.0
     * @return void
     */
    public function initialize(): void {
        if ( $this->initialized ) {
            return;
        }

        $this->load_textdomain();
        $this->register_services();
        $this->register_hooks();

        $this->initialized = true;
    }

    /**
     * Loads the plugin text domain for i18n.
     *
     * @since 1.0.0
     * @return void
     */
    private function load_textdomain(): void {
        add_action(
            'init',
            function (): void {
                load_plugin_textdomain(
                    'security-hardening-suite',
                    false,
                    dirname( SHS_PLUGIN_DIR ) . '/languages'
                );
            }
        );
    }

    /**
     * Instantiates all service classes.
     *
     * @since 1.0.0
     * @return void
     */
    private function register_services(): void {
        $settings = get_option( SHS_OPTION_NAME, array() );

        $this->services['auto_hardener']    = new AutoHardener();
        $this->services['file_integrity']   = new FileIntegrity();
        $this->services['change_detection'] = new ChangeDetection();
        $this->services['security_headers'] = new SecurityHeaders( $settings );
        $this->services['login_security']   = new LoginSecurity( $settings );
        $this->services['admin_page']       = new AdminPage( $this->services );
        $this->services['ajax_handler']     = new AjaxHandler( $this->services );
        $this->services['report_generator'] = new ReportGenerator( $this->services );
    }

    /**
     * Registers all WordPress hooks used by the plugin.
     *
     * @since 1.0.0
     * @return void
     */
    private function register_hooks(): void {
        // Admin page and assets.
        add_action( 'admin_menu', array( $this->services['admin_page'], 'register_menu' ) );
        add_action( 'admin_enqueue_scripts', array( $this->services['admin_page'], 'enqueue_assets' ) );

        // Admin POST handlers (settings save, form submissions).
        add_action( 'admin_post_shs_save_settings', array( $this, 'handle_save_settings' ) );
        add_action( 'admin_post_shs_reset_integrity', array( $this, 'handle_reset_integrity' ) );
        add_action( 'admin_post_shs_clear_log', array( $this, 'handle_clear_log' ) );
        add_action( 'admin_post_shs_unlock_user', array( $this, 'handle_unlock_user' ) );
        add_action( 'admin_post_shs_send_report', array( $this, 'handle_send_report' ) );

        // AJAX handlers.
        add_action( 'wp_ajax_shs_file_integrity_scan', array( $this->services['ajax_handler'], 'file_integrity_scan' ) );
        add_action( 'wp_ajax_shs_vulnerability_check', array( $this->services['ajax_handler'], 'vulnerability_check' ) );
        add_action( 'wp_ajax_shs_dismiss_notice', array( $this->services['ajax_handler'], 'dismiss_notice' ) );

        // Security headers output (front-end and admin).
        add_action( 'send_headers', array( $this->services['security_headers'], 'output_headers' ) );
        add_action( 'login_init', array( $this->services['security_headers'], 'output_headers' ) );

        // Runtime security constant override definitions.
        add_action( 'plugins_loaded', array( $this, 'define_runtime_constants' ) );

        // Disable XML-RPC (runtime filter).
        add_filter( 'xmlrpc_enabled', array( $this, 'filter_xmlrpc_enabled' ) );

        // Disable Application Passwords (runtime filter).
        add_filter( 'wp_is_application_passwords_available', array( $this, 'filter_application_passwords' ), 10, 0 );

        // Login security hooks.
        add_action( 'wp_login_failed', array( $this->services['login_security'], 'on_login_failed' ) );
        add_filter( 'authenticate', array( $this->services['login_security'], 'check_login_attempts' ), 30, 3 );
        add_filter( 'authenticate', array( $this->services['login_security'], 'check_totp_login' ), 50, 2 );
        add_action( 'wp_login', array( $this->services['login_security'], 'on_login_success' ), 10, 2 );
        add_action( 'login_form', array( $this->services['login_security'], 'render_login_fields' ) );
        add_filter( 'login_message', array( $this->services['login_security'], 'login_message' ) );

        // TOTP/2FA hooks.
        add_action( 'wp_ajax_shs_setup_totp', array( $this->services['ajax_handler'], 'setup_totp' ) );
        add_action( 'wp_ajax_shs_verify_totp_setup', array( $this->services['ajax_handler'], 'verify_totp_setup' ) );
        add_action( 'show_user_profile', array( $this->services['login_security'], 'user_profile_2fa_section' ) );
        add_action( 'edit_user_profile', array( $this->services['login_security'], 'user_profile_2fa_section' ) );
        add_action( 'personal_options_update', array( $this->services['login_security'], 'save_user_2fa_settings' ) );
        add_action( 'edit_user_profile_update', array( $this->services['login_security'], 'save_user_2fa_settings' ) );

        // Change detection hooks.
        add_action( 'user_register', array( $this->services['change_detection'], 'on_user_register' ) );
        add_action( 'add_option_new_admin_email', array( $this->services['change_detection'], 'on_admin_email_change' ) );
        add_action( 'upgrader_process_complete', array( $this->services['change_detection'], 'on_upgrader_complete' ), 10, 2 );

        // Cron hooks for scheduled checks.
        add_action( 'shs_daily_integrity_check', array( $this->services['file_integrity'], 'run_scheduled_check' ) );
        add_action( 'shs_hourly_change_detection', array( $this->services['change_detection'], 'run_scheduled_check' ) );

        // Admin notices.
        add_action( 'admin_notices', array( $this->services['admin_page'], 'admin_notices' ) );

        // Plugin action links.
        add_filter(
            'plugin_action_links_' . plugin_basename( SHS_PLUGIN_DIR . 'security-hardening-suite.php' ),
            array( $this, 'plugin_action_links' )
        );
    }

    /**
     * Handles saving settings from the admin page.
     *
     * @since 1.0.0
     * @return void
     */
    public function handle_save_settings(): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You do not have sufficient permissions.', 'security-hardening-suite' ) );
        }

        check_admin_referer( 'shs_save_settings', '_shs_nonce' );

        $settings = $this->sanitize_settings( $_POST['shs'] ?? array() );
        update_option( SHS_OPTION_NAME, $settings );

        // Re-apply auto-hardening if that section was saved.
        if ( isset( $settings['auto_harden'] ) && ! empty( $settings['auto_harden'] ) ) {
            $this->services['auto_hardener']->apply_all();
        }

        Logger::log( 'Settings saved by user ' . get_current_user_id() );

        wp_safe_redirect(
            add_query_arg(
                array(
					'page'    => 'shs-settings',
					'updated' => '1',
                ),
                admin_url( 'tools.php' )
            )
        );
        exit;
    }

    /**
     * Handles resetting the file integrity baseline.
     *
     * @since 1.0.0
     * @return void
     */
    public function handle_reset_integrity(): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You do not have sufficient permissions.', 'security-hardening-suite' ) );
        }

        check_admin_referer( 'shs_reset_integrity', '_shs_nonce' );

        $this->services['file_integrity']->build_baseline();

        Logger::log( 'File integrity baseline reset by user ' . get_current_user_id() );

        wp_safe_redirect(
            add_query_arg(
                array(
					'page'    => 'shs-settings',
					'tab'     => 'file-integrity',
					'updated' => '1',
                ),
                admin_url( 'tools.php' )
            )
        );
        exit;
    }

    /**
     * Handles clearing the audit log.
     *
     * @since 1.0.0
     * @return void
     */
    public function handle_clear_log(): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You do not have sufficient permissions.', 'security-hardening-suite' ) );
        }

        check_admin_referer( 'shs_clear_log', '_shs_nonce' );

        delete_option( SHS_LOG_OPTION );

        wp_safe_redirect(
            add_query_arg(
                array(
					'page'    => 'shs-settings',
					'tab'     => 'reports',
					'updated' => '1',
                ),
                admin_url( 'tools.php' )
            )
        );
        exit;
    }

    /**
     * Handles unlocking a locked-out user.
     *
     * @since 1.0.0
     * @return void
     */
    public function handle_unlock_user(): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You do not have sufficient permissions.', 'security-hardening-suite' ) );
        }

        check_admin_referer( 'shs_unlock_user', '_shs_nonce' );

        $user_id = isset( $_GET['user_id'] ) ? absint( $_GET['user_id'] ) : 0;
        if ( $user_id > 0 ) {
            $this->services['login_security']->unlock_user( $user_id );
        }

        wp_safe_redirect(
            add_query_arg(
                array(
					'page'    => 'shs-settings',
					'tab'     => 'login-security',
					'updated' => '1',
                ),
                admin_url( 'tools.php' )
            )
        );
        exit;
    }

    /**
     * Handles sending a security report email.
     *
     * @since 1.0.0
     * @return void
     */
    public function handle_send_report(): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You do not have sufficient permissions.', 'security-hardening-suite' ) );
        }

        check_admin_referer( 'shs_send_report', '_shs_nonce' );

        $recipient = isset( $_POST['shs_report_email'] ) ? sanitize_email( $_POST['shs_report_email'] ) : get_option( 'admin_email' );
        $report    = $this->services['report_generator']->generate();
        $sent      = $this->services['report_generator']->send_report( $report, $recipient );

        if ( $sent ) {
            Logger::log( 'Security report emailed to ' . $recipient );
        }

        wp_safe_redirect(
            add_query_arg(
                array(
                    'page' => 'shs-settings',
                    'tab'  => 'reports',
                    'sent' => $sent ? '1' : '0',
                ),
                admin_url( 'tools.php' )
            )
        );
        exit;
    }

    /**
     * Sanitizes the settings array before storing.
     *
     * @since 1.0.0
     * @param array $raw Raw POST data.
     * @return array Sanitized settings.
     */
    private function sanitize_settings( array $raw ): array {
        $defaults = array(
            'auto_harden'                    => 0,
            'disable_file_edit'              => 0,
            'disable_xmlrpc'                 => 0,
            'disable_directory_listing'      => 0,
            'harden_wp_config'               => 0,
            'disable_application_passwords'  => 0,

            'file_integrity_enabled'         => 0,
            'file_integrity_include_uploads' => 0,

            'change_detection_enabled'       => 0,

            'hsts_enabled'                   => 0,
            'hsts_max_age'                   => 31536000,
            'hsts_include_subdomains'        => 0,
            'csp_enabled'                    => 0,
            'csp_policy'                     => "default-src 'self';",
            'x_frame_options'                => 0,
            'x_frame_value'                  => 'SAMEORIGIN',
            'x_content_type_options'         => 0,
            'referrer_policy'                => 0,
            'referrer_policy_value'          => 'strict-origin-when-cross-origin',
            'permissions_policy'             => 0,
            'permissions_policy_value'       => 'camera=(), microphone=(), geolocation=()',

            'login_limit_enabled'            => 0,
            'login_max_attempts'             => 5,
            'login_lockout_duration'         => 15,
            'captcha_enabled'                => 0,
            'captcha_site_key'               => '',
            'captcha_secret_key'             => '',
            'totp_enabled'                   => 0,

            'trusted_proxies'                => '',
            'wpscan_api_token'               => '',
        );

        $parsed = array();
        foreach ( $defaults as $key => $default_value ) {
            if ( isset( $raw[ $key ] ) ) {
                $parsed[ $key ] = $this->sanitize_field( $key, $raw[ $key ] );
            } else {
                $parsed[ $key ] = is_int( $default_value ) ? 0 : $default_value;
            }
        }

        return $parsed;
    }

    /**
     * Sanitizes an individual settings field based on its key.
     *
     * @since 1.0.0
     * @param string $key   Field key.
     * @param mixed  $value Raw field value.
     * @return mixed Sanitized value.
     */
    private function sanitize_field( string $key, $value ) {
        switch ( $key ) {
            case 'captcha_site_key':
            case 'captcha_secret_key':
            case 'trusted_proxies':
            case 'wpscan_api_token':
                return sanitize_text_field( wp_unslash( $value ) );

            case 'hsts_max_age':
            case 'login_max_attempts':
            case 'login_lockout_duration':
                return absint( $value );

            case 'csp_policy':
            case 'permissions_policy_value':
                return sanitize_textarea_field( wp_unslash( $value ) );

            case 'x_frame_value':
                return in_array( $value, array( 'SAMEORIGIN', 'DENY', 'ALLOW-FROM' ), true ) ? $value : 'SAMEORIGIN';

            case 'referrer_policy_value':
                $allowed = array(
                    'no-referrer',
                    'no-referrer-when-downgrade',
                    'origin',
                    'origin-when-cross-origin',
                    'same-origin',
                    'strict-origin',
                    'strict-origin-when-cross-origin',
                    'unsafe-url',
                );
                return in_array( $value, $allowed, true ) ? $value : 'strict-origin-when-cross-origin';

            default:
                return rest_sanitize_boolean( $value ) ? 1 : 0;
        }
    }

    /**
     * Defines runtime security constants that can't be set in wp-config.php.
     *
     * Runs on plugins_loaded so settings are available. Uses `defined()`
     * to avoid overriding values already set in wp-config.php.
     *
     * @since 1.0.0
     * @return void
     */
    public function define_runtime_constants(): void {
        $settings = get_option( SHS_OPTION_NAME, array() );

        // DISALLOW_FILE_EDIT — only define if not already set.
        if ( ! defined( 'DISALLOW_FILE_EDIT' ) ) {
            $value = ! empty( $settings['disable_file_edit'] );
            define( 'SHS_DISALLOW_FILE_EDIT', $value );
            // Note: actual constant must be set in wp-config.php for persistent effect.
            // This fallback ensures it works for the current request.
            if ( $value ) {
                define( 'DISALLOW_FILE_EDIT', true );
            }
        } else {
            define( 'SHS_DISALLOW_FILE_EDIT', (bool) DISALLOW_FILE_EDIT );
        }

        // Track XML-RPC state for display purposes.
        define( 'SHS_XMLRPC_DISABLED', ! empty( $settings['disable_xmlrpc'] ) );
    }

    /**
     * Filters the xmlrpc_enabled flag based on settings.
     *
     * @since 1.0.0
     * @param bool $enabled Whether XML-RPC is enabled.
     * @return bool
     */
    public function filter_xmlrpc_enabled( bool $enabled ): bool {
        $settings = get_option( SHS_OPTION_NAME, array() );

        if ( ! empty( $settings['disable_xmlrpc'] ) ) {
            return false;
        }

        return $enabled;
    }

    /**
     * Filters application passwords availability based on settings.
     *
     * @since 1.0.0
     * @return bool
     */
    public function filter_application_passwords(): bool {
        $settings = get_option( SHS_OPTION_NAME, array() );

        if ( ! empty( $settings['disable_application_passwords'] ) ) {
            return false;
        }

        return true;
    }

    /**
     * Adds action links to the plugins list row.
     *
     * @since 1.0.0
     * @param array $links Existing action links.
     * @return array Modified action links.
     */
    public function plugin_action_links( array $links ): array {
        $settings_link = sprintf(
            '<a href="%s">%s</a>',
            esc_url( admin_url( 'tools.php?page=shs-settings' ) ),
            esc_html__( 'Settings', 'security-hardening-suite' )
        );
        array_unshift( $links, $settings_link );
        return $links;
    }
}
