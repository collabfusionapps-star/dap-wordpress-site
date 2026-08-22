<?php
/**
 * AJAX request handler.
 *
 * @package SHS\Admin
 * @since   1.0.0
 */

namespace SHS\Admin;

use SHS\Utils\Logger;

/**
 * Handles all admin AJAX requests for the plugin: file integrity scans,
 * vulnerability checks, TOTP setup/verification, and notice dismissal.
 *
 * @since 1.0.0
 */
class AjaxHandler {

    /**
     * Array of service references.
     *
     * @since 1.0.0
     * @var   array
     */
    private array $services;

    /**
     * Constructor.
     *
     * @since 1.0.0
     * @param array $services Plugin service instances.
     */
    public function __construct( array $services ) {
        $this->services = $services;
    }

    /**
     * AJAX handler for file integrity scan.
     *
     * Rebuilds the baseline and returns results.
     *
     * @since 1.0.0
     * @return void
     */
    public function file_integrity_scan(): void {
        $this->verify_ajax_request( 'shs_ajax_nonce' );

        $integrity = $this->services['file_integrity'] ?? null;
        if ( ! $integrity ) {
            wp_send_json_error( array( 'message' => __( 'File Integrity service not available.', 'security-hardening-suite' ) ) );
        }

        // Compare against stored baseline (built during activation or via separate endpoint).
        $changes = $integrity->check_integrity();
        $count   = $changes['hashed'] ?? 0;

        $total_changes = count( $changes['new'] ) + count( $changes['modified'] ) + count( $changes['deleted'] );

        wp_send_json_success(
            array(
                'files_hashed'  => $count,
                'changes'       => $changes,
                'total_changes' => $total_changes,
                'message'       => sprintf(
                    /* translators: %d: number of files hashed */
                    __( 'Scan complete. %1$d files hashed. %2$d changes detected.', 'security-hardening-suite' ),
                    $count,
                    $total_changes
                ),
            )
        );
    }

    /**
     * AJAX handler for vulnerability check via WPScan API.
     *
     * Checks for known vulnerabilities in the current WordPress version
     * and installed plugins/themes by querying the WPScan API.
     *
     * @since 1.0.0
     * @return void
     */
    public function vulnerability_check(): void {
        $this->verify_ajax_request( 'shs_ajax_nonce' );

        $settings = get_option( SHS_OPTION_NAME, array() );
        if ( empty( $settings['wpscan_api_token'] ) ) {
            wp_send_json_error(
                array(
                    'message' => __( 'The WPScan API token is not configured. Add it under the Vulnerability Scanner section to run checks.', 'security-hardening-suite' ),
                )
            );
        }

        $results = array(
            'core'    => array(),
            'plugins' => array(),
            'themes'  => array(),
        );

        // Check core WordPress version.
        $core_version = get_bloginfo( 'version' );
        $core_vulns   = $this->check_wpscan_api( 'wordpresses', $core_version );

        if ( ! empty( $core_vulns ) ) {
            $results['core'] = $core_vulns;
        }

        // Check plugins.
        if ( ! function_exists( 'get_plugins' ) ) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        $plugins = get_plugins();
        foreach ( $plugins as $slug => $data ) {
            $plugin_slug = dirname( $slug );
            if ( '.' === $plugin_slug ) {
                $plugin_slug = basename( $slug, '.php' );
            }

            $vulns = $this->check_wpscan_api( 'plugins', $plugin_slug, $data['Version'] );
            if ( ! empty( $vulns ) ) {
                $results['plugins'][ $slug ] = array(
                    'name'    => $data['Name'],
                    'version' => $data['Version'],
                    'vulns'   => $vulns,
                );
            }

            // Rate-limit: sleep 200ms between requests to be respectful.
            usleep( 200000 );
        }

        // Check themes.
        $themes = wp_get_themes();
        foreach ( $themes as $slug => $theme ) {
            $vulns = $this->check_wpscan_api( 'themes', $slug, $theme->get( 'Version' ) );
            if ( ! empty( $vulns ) ) {
                $results['themes'][ $slug ] = array(
                    'name'    => $theme->get( 'Name' ),
                    'version' => $theme->get( 'Version' ),
                    'vulns'   => $vulns,
                );
            }

            usleep( 200000 );
        }

        Logger::log( 'Vulnerability check completed via WPScan API.' );

        wp_send_json_success( $results );
    }

    /**
     * AJAX handler for setting up TOTP (generates secret, returns QR URI).
     *
     * @since 1.0.0
     * @return void
     */
    public function setup_totp(): void {
        $this->verify_ajax_request( 'shs_ajax_nonce' );

        $user_id = get_current_user_id();
        if ( ! $user_id ) {
            wp_send_json_error( array( 'message' => __( 'You must be logged in.', 'security-hardening-suite' ) ) );
        }

        $login_security = $this->services['login_security'] ?? null;
        if ( ! $login_security ) {
            wp_send_json_error( array( 'message' => __( 'Login Security service not available.', 'security-hardening-suite' ) ) );
        }

        $totp        = $login_security->get_totp();
        $secret      = $totp->get_or_create_secret( $user_id );
        $user        = get_userdata( $user_id );
        $otpauth_uri = $totp->get_otpauth_uri( $secret, $user->user_email );

        wp_send_json_success(
            array(
                'secret'      => $secret,
                'otpauth_uri' => $otpauth_uri,
            )
        );
    }

    /**
     * AJAX handler for verifying a TOTP setup code and enabling 2FA.
     *
     * @since 1.0.0
     * @return void
     */
    public function verify_totp_setup(): void {
        $this->verify_ajax_request( 'shs_totp_verify' );

        $current_user_id = get_current_user_id();
        if ( ! $current_user_id ) {
            wp_send_json_error( array( 'message' => __( 'You must be logged in.', 'security-hardening-suite' ) ) );
        }

        // Nonce + capability are verified in verify_ajax_request() above.
        // phpcs:ignore WordPress.Security.NonceVerification.Missing
        $user_id = isset( $_POST['user_id'] ) ? absint( $_POST['user_id'] ) : $current_user_id;

        // Only allow enabling 2FA for an account the actor is allowed to edit
        // (their own, or another user they have edit_user capability for).
        if ( $user_id !== $current_user_id && ! current_user_can( 'edit_user', $user_id ) ) {
            wp_send_json_error( array( 'message' => __( 'You do not have permission to manage two-factor authentication for this user.', 'security-hardening-suite' ) ) );
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Missing
        $code = isset( $_POST['code'] ) ? sanitize_text_field( wp_unslash( $_POST['code'] ) ) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Missing
        $password = isset( $_POST['password'] ) ? (string) wp_unslash( $_POST['password'] ) : '';

        if ( empty( $code ) ) {
            wp_send_json_error( array( 'message' => __( 'Missing verification code.', 'security-hardening-suite' ) ) );
        }

        // Re-authenticate the actor with their own password before changing
        // 2FA state, so a hijacked session cannot enroll a new secret and
        // lock the legitimate owner out.
        $current_user = get_userdata( $current_user_id );
        if ( ! $current_user || empty( $password ) || ! wp_check_password( $password, $current_user->user_pass, $current_user_id ) ) {
            wp_send_json_error( array( 'message' => __( 'Your password is incorrect. Please confirm your password to enable two-factor authentication.', 'security-hardening-suite' ) ) );
        }

        $login_security = $this->services['login_security'] ?? null;
        if ( ! $login_security ) {
            wp_send_json_error( array( 'message' => __( 'Login Security service not available.', 'security-hardening-suite' ) ) );
        }

        $totp = $login_security->get_totp();

        // Validate the code against the STORED secret — never a secret the
        // client supplied (which would make verification meaningless).
        $stored_secret = $totp->get_or_create_secret( $user_id );

        if ( ! $totp->validate_code( $stored_secret, $code ) ) {
            wp_send_json_error( array( 'message' => __( 'Invalid code. Please try again.', 'security-hardening-suite' ) ) );
        }

        $totp->enable_for_user( $user_id );
        wp_send_json_success( array( 'message' => __( 'Two-factor authentication enabled successfully.', 'security-hardening-suite' ) ) );
    }

    /**
     * AJAX handler for dismissing admin notices.
     *
     * @since 1.0.0
     * @return void
     */
    public function dismiss_notice(): void {
        $this->verify_ajax_request( 'shs_ajax_nonce' );

        // phpcs:ignore WordPress.Security.NonceVerification.Missing
        $notice = isset( $_POST['notice'] ) ? sanitize_key( $_POST['notice'] ) : '';
        if ( ! empty( $notice ) ) {
            $dismissed = get_option( 'shs_dismissed_notices', array() );
            if ( ! in_array( $notice, $dismissed, true ) ) {
                $dismissed[] = $notice;
                update_option( 'shs_dismissed_notices', $dismissed );
            }
        }

        wp_send_json_success();
    }

    /**
     * Queries the WPScan API for known vulnerabilities.
     *
     * @since 1.0.0
     * @param string $type    Item type: 'wordpresses', 'plugins', 'themes'.
     * @param string $slug    Item slug.
     * @param string $version Item version (optional).
     * @return array Vulnerabilities found.
     */
    private function check_wpscan_api( string $type, string $slug, string $version = '' ): array {
        $settings = get_option( SHS_OPTION_NAME, array() );
        $token    = isset( $settings['wpscan_api_token'] ) ? trim( (string) $settings['wpscan_api_token'] ) : '';

        if ( empty( $token ) ) {
            return array();
        }

        $cache_key = 'shs_vuln_' . md5( $type . '_' . $slug . '_' . $version );
        $cached    = get_transient( $cache_key );

        if ( false !== $cached ) {
            return $cached;
        }

        $url = 'https://wpscan.com/api/v3/' . rawurlencode( $type ) . '/' . rawurlencode( $slug );
        if ( ! empty( $version ) ) {
            $url .= '?version=' . rawurlencode( $version );
        }

        $response = wp_remote_get(
            $url,
            array(
                'timeout' => 15,
                'headers' => array(
                    'Authorization' => 'Token token=' . $token,
                    'User-Agent'    => 'Security-Hardening-Suite/' . SHS_VERSION,
                ),
            )
        );

        if ( is_wp_error( $response ) ) {
            Logger::log( 'WPScan API error: ' . $response->get_error_message(), 'error' );
            return array();
        }

        $code = wp_remote_retrieve_response_code( $response );
        if ( 200 !== $code ) {
            // Never cache an auth/rate-limit failure as an empty "no
            // vulnerabilities" result — log it so it is visible instead of
            // silently reporting nothing.
            Logger::log( sprintf( 'WPScan API returned HTTP %d for %s/%s.', $code, $type, $slug ), 'warning' );
            return array();
        }

        $body = json_decode( wp_remote_retrieve_body( $response ), true );

        if ( ! is_array( $body ) ) {
            return array();
        }

        // Cache for 6 hours.
        set_transient( $cache_key, $body, 6 * HOUR_IN_SECONDS );

        return $body;
    }

    /**
     * Verifies a standard AJAX request: nonce + capability check.
     *
     * @since 1.0.0
     * @param string $nonce_name Name of the nonce action to verify.
     * @return void Sends JSON error on failure.
     */
    private function verify_ajax_request( string $nonce_name = 'shs_ajax_nonce' ): void {
        // Verify nonce.
        if ( ! check_ajax_referer( $nonce_name, '_ajax_nonce', false ) ) {
            wp_send_json_error( array( 'message' => __( 'Security check failed.', 'security-hardening-suite' ) ) );
        }

        // Check capability.
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => __( 'You do not have sufficient permissions.', 'security-hardening-suite' ) ) );
        }
    }
}
