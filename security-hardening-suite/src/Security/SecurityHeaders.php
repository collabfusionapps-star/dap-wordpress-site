<?php
/**
 * Security headers management class.
 *
 * @package SHS\Security
 * @since   1.0.0
 */

namespace SHS\Security;

/**
 * Manages HTTP security headers: HSTS, CSP, X-Frame-Options,
 * X-Content-Type-Options, Referrer-Policy, and Permissions-Policy.
 *
 * @since 1.0.0
 */
class SecurityHeaders {

    /**
     * Plugin settings.
     *
     * @since 1.0.0
     * @var   array
     */
    private array $settings;

    /**
     * Constructor.
     *
     * @since 1.0.0
     * @param array $settings Plugin settings.
     */
    public function __construct( array $settings ) {
        $this->settings = $settings;
    }

    /**
     * Outputs configured security headers.
     *
     * Hooked to send_headers and login_init.
     *
     * @since 1.0.0
     * @return void
     */
    public function output_headers(): void {
        if ( is_admin() && ! wp_doing_ajax() ) {
            // Only output headers on front-end and login page by default.
            // Admin area headers are generally managed by the server.
            return;
        }

        // HSTS (HTTP Strict-Transport-Security).
        if ( ! empty( $this->settings['hsts_enabled'] ) && is_ssl() ) {
            $hsts = 'max-age=' . absint( $this->settings['hsts_max_age'] );
            if ( ! empty( $this->settings['hsts_include_subdomains'] ) ) {
                $hsts .= '; includeSubDomains';
            }
            header( 'Strict-Transport-Security: ' . $hsts );
        }

        // CSP (Content-Security-Policy).
        if ( ! empty( $this->settings['csp_enabled'] ) && ! empty( $this->settings['csp_policy'] ) ) {
            $csp_policy = sanitize_textarea_field( $this->settings['csp_policy'] );
            header( 'Content-Security-Policy: ' . $csp_policy );
        }

        // X-Frame-Options.
        if ( ! empty( $this->settings['x_frame_options'] ) ) {
            $value = in_array( $this->settings['x_frame_value'], array( 'SAMEORIGIN', 'DENY', 'ALLOW-FROM' ), true )
                ? $this->settings['x_frame_value']
                : 'SAMEORIGIN';
            header( 'X-Frame-Options: ' . $value );
        }

        // X-Content-Type-Options.
        if ( ! empty( $this->settings['x_content_type_options'] ) ) {
            header( 'X-Content-Type-Options: nosniff' );
        }

        // Referrer-Policy.
        if ( ! empty( $this->settings['referrer_policy'] ) ) {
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

            $value = in_array( $this->settings['referrer_policy_value'], $allowed, true )
                ? $this->settings['referrer_policy_value']
                : 'strict-origin-when-cross-origin';

            header( 'Referrer-Policy: ' . $value );
        }

        // Permissions-Policy (formerly Feature-Policy).
        if ( ! empty( $this->settings['permissions_policy'] ) && ! empty( $this->settings['permissions_policy_value'] ) ) {
            $policy = sanitize_textarea_field( $this->settings['permissions_policy_value'] );
            header( 'Permissions-Policy: ' . $policy );
        }
    }

    /**
     * Tests whether headers are actually being sent (for admin display).
     *
     * @since 1.0.0
     * @return array Associative array of header statuses.
     */
    public function get_status(): array {
        $status = array();

        // Check headers from a loopback request.
        $headers = $this->fetch_headers();

        $status['hsts'] = array(
            'enabled'  => ! empty( $this->settings['hsts_enabled'] ),
            'detected' => isset( $headers['strict-transport-security'] ),
        );

        $status['csp'] = array(
            'enabled'  => ! empty( $this->settings['csp_enabled'] ),
            'detected' => isset( $headers['content-security-policy'] ),
        );

        $status['xfo'] = array(
            'enabled'  => ! empty( $this->settings['x_frame_options'] ),
            'detected' => isset( $headers['x-frame-options'] ),
        );

        $status['content_type'] = array(
            'enabled'  => ! empty( $this->settings['x_content_type_options'] ),
            'detected' => isset( $headers['x-content-type-options'] ),
        );

        $status['referrer'] = array(
            'enabled'  => ! empty( $this->settings['referrer_policy'] ),
            'detected' => isset( $headers['referrer-policy'] ),
        );

        $status['permissions'] = array(
            'enabled'  => ! empty( $this->settings['permissions_policy'] ),
            'detected' => isset( $headers['permissions-policy'] ),
        );

        return $status;
    }

    /**
     * Performs a loopback request to detect currently-sent headers.
     *
     * @since 1.0.0
     * @return array Headers from the response.
     */
    private function fetch_headers(): array {
        $response = wp_remote_get(
            home_url(),
            array(
                'timeout'   => 10,
                'sslverify' => false,
            )
        );

        if ( is_wp_error( $response ) ) {
            return array();
        }

        $headers = wp_remote_retrieve_headers( $response );

        if ( ! is_object( $headers ) ) {
            return array();
        }

        return $headers->getAll();
    }
}
