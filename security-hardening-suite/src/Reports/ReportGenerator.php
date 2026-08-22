<?php
/**
 * Security report generator.
 *
 * @package SHS\Reports
 * @since   1.0.0
 */

namespace SHS\Reports;

use SHS\Utils\Logger;

/**
 * Generates comprehensive security reports with findings, severity ratings,
 * and actionable remediation steps. Reports can be displayed in the admin
 * UI or emailed to the site administrator.
 *
 * @since 1.0.0
 */
class ReportGenerator {

    /**
     * Array of service references passed from the main plugin.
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
     * Generates a full security report.
     *
     * @since 1.0.0
     * @return array Report data.
     */
    public function generate(): array {
        $settings  = get_option( SHS_OPTION_NAME, array() );
        $integrity = $this->services['file_integrity'] ?? null;
        $headers   = $this->services['security_headers'] ?? null;
        $login     = $this->services['login_security'] ?? null;

        $report = array(
            'generated_at'        => current_time( 'mysql' ),
            'generated_timestamp' => time(),
            'site_name'           => get_bloginfo( 'name' ),
            'site_url'            => home_url(),
            'wp_version'          => get_bloginfo( 'version' ),
            'php_version'         => PHP_VERSION,
            'summary'             => array(),
            'findings'            => array(),
            'remediation'         => array(),
            'score'               => 0,
            'max_score'           => 100,
        );

        // ---- Section 1: Auto-Hardening Status ----
        $hardener = $this->services['auto_hardener'] ?? null;
        if ( $hardener ) {
            $hardening_status = $hardener->get_status();

            foreach ( $hardening_status as $measure => $active ) {
                $finding = array(
                    'section'     => 'hardening',
                    'check'       => $measure,
                    'status'      => $active ? 'pass' : 'fail',
                    'severity'    => $active ? 'info' : 'high',
                    'label'       => $this->get_hardening_label( $measure ),
                    'remediation' => $active ? '' : $this->get_hardening_remediation( $measure ),
                );

                $report['findings'][] = $finding;

                if ( ! $active ) {
                    $report['remediation'][] = $finding['remediation'];
                }
            }
        }

        // ---- Section 2: Security Headers ----
        if ( $headers ) {
            $header_status = $headers->get_status();

            foreach ( $header_status as $key => $status ) {
                $finding = array(
                    'section'     => 'headers',
                    'check'       => $key,
                    'status'      => ( $status['enabled'] && $status['detected'] ) ? 'pass' : ( $status['enabled'] ? 'warning' : 'fail' ),
                    'severity'    => $status['enabled'] ? ( $status['detected'] ? 'info' : 'medium' ) : 'medium',
                    'label'       => $this->get_header_label( $key ),
                    'remediation' => $this->get_header_remediation( $key, $status ),
                );

                $report['findings'][] = $finding;

                if ( 'fail' === $finding['status'] || 'warning' === $finding['status'] ) {
                    $report['remediation'][] = $finding['remediation'];
                }
            }
        }

        // ---- Section 3: File Integrity Status ----
        if ( $integrity ) {
            $integrity_status = $integrity->get_status();

            if ( ! $integrity_status['baseline_exists'] ) {
                $report['findings'][]    = array(
                    'section'     => 'integrity',
                    'check'       => 'baseline',
                    'status'      => 'fail',
                    'severity'    => 'high',
                    'label'       => __( 'File Integrity Baseline', 'security-hardening-suite' ),
                    'remediation' => __( 'Run a file integrity scan to establish a baseline.', 'security-hardening-suite' ),
                );
                $report['remediation'][] = __( 'Run a file integrity scan to establish a baseline.', 'security-hardening-suite' );
            } else {
                $changes       = $integrity->check_integrity();
                $total_changes = count( $changes['new'] ) + count( $changes['modified'] ) + count( $changes['deleted'] );

                $finding = array(
                    'section'     => 'integrity',
                    'check'       => 'baseline',
                    'status'      => $total_changes > 0 ? 'fail' : 'pass',
                    'severity'    => $total_changes > 0 ? 'critical' : 'info',
                    'label'       => __( 'File Integrity Check', 'security-hardening-suite' ),
                    'detail'      => sprintf(
                        /* translators: %d: number of changes */
                        __( '%d file changes detected.', 'security-hardening-suite' ),
                        $total_changes
                    ),
                    'remediation' => $total_changes > 0
                        ? __( 'Review file changes and verify they are legitimate. Run a new baseline scan after verification.', 'security-hardening-suite' )
                        : '',
                );

                $report['findings'][] = $finding;

                if ( $total_changes > 0 ) {
                    $report['remediation'][] = $finding['remediation'];
                }
            }
        }

        // ---- Section 4: Login Security ----
        if ( $login ) {
            $login_stats = $login->get_stats();

            $report['findings'][] = array(
                'section'     => 'login',
                'check'       => 'attempt_limiting',
                'status'      => ! empty( $settings['login_limit_enabled'] ) ? 'pass' : 'fail',
                'severity'    => ! empty( $settings['login_limit_enabled'] ) ? 'info' : 'high',
                'label'       => __( 'Login Attempt Limiting', 'security-hardening-suite' ),
                'detail'      => sprintf(
                    /* translators: %d: login attempts in 24 hours */
                    __( '%1$d failed login attempts in the last 24 hours. %2$d active lockouts.', 'security-hardening-suite' ),
                    $login_stats['total_attempts_24h'],
                    $login_stats['active_lockouts']
                ),
                'remediation' => empty( $settings['login_limit_enabled'] )
                    ? __( 'Enable login attempt limiting to prevent brute force attacks.', 'security-hardening-suite' )
                    : '',
            );

            if ( empty( $settings['login_limit_enabled'] ) ) {
                $report['remediation'][] = __( 'Enable login attempt limiting to prevent brute force attacks.', 'security-hardening-suite' );
            }

            $report['findings'][] = array(
                'section'     => 'login',
                'check'       => 'two_factor',
                'status'      => ! empty( $settings['totp_enabled'] ) ? 'pass' : 'warning',
                'severity'    => ! empty( $settings['totp_enabled'] ) ? 'info' : 'medium',
                'label'       => __( 'Two-Factor Authentication (TOTP)', 'security-hardening-suite' ),
                'detail'      => __( '2FA adds an extra layer of security beyond passwords.', 'security-hardening-suite' ),
                'remediation' => empty( $settings['totp_enabled'] )
                    ? __( 'Enable two-factor authentication (TOTP) for all administrator accounts.', 'security-hardening-suite' )
                    : '',
            );

            if ( empty( $settings['totp_enabled'] ) ) {
                $report['remediation'][] = __( 'Enable two-factor authentication (TOTP) for all administrator accounts.', 'security-hardening-suite' );
            }
        }

        // ---- Section 5: WordPress Core & Environment ----
        $report['findings'][] = array(
            'section'     => 'environment',
            'check'       => 'wp_version',
            'status'      => $this->is_wp_version_supported() ? 'pass' : 'fail',
            'severity'    => $this->is_wp_version_supported() ? 'info' : 'critical',
            'label'       => __( 'WordPress Version', 'security-hardening-suite' ),
            'detail'      => sprintf(
                /* translators: %s: WordPress version */
                __( 'Running WordPress %s', 'security-hardening-suite' ),
                get_bloginfo( 'version' )
            ),
            'remediation' => ! $this->is_wp_version_supported()
                ? __( 'Update WordPress to the latest version to receive security patches.', 'security-hardening-suite' )
                : '',
        );

        // SSL check.
        $is_ssl               = is_ssl();
        $report['findings'][] = array(
            'section'     => 'environment',
            'check'       => 'ssl',
            'status'      => $is_ssl ? 'pass' : 'fail',
            'severity'    => $is_ssl ? 'info' : 'critical',
            'label'       => __( 'SSL/HTTPS', 'security-hardening-suite' ),
            'detail'      => $is_ssl
                ? __( 'SSL certificate detected.', 'security-hardening-suite' )
                : __( 'No SSL certificate detected.', 'security-hardening-suite' ),
            'remediation' => ! $is_ssl
                ? __( 'Install an SSL certificate and configure WordPress to serve content over HTTPS.', 'security-hardening-suite' )
                : '',
        );

        // Debug mode check.
        $debug_enabled        = defined( 'WP_DEBUG' ) && WP_DEBUG;
        $report['findings'][] = array(
            'section'     => 'environment',
            'check'       => 'debug_mode',
            'status'      => $debug_enabled ? 'warning' : 'pass',
            'severity'    => $debug_enabled ? 'medium' : 'info',
            'label'       => __( 'WP_DEBUG Mode', 'security-hardening-suite' ),
            'detail'      => $debug_enabled
                ? __( 'WP_DEBUG is enabled, which may expose sensitive information.', 'security-hardening-suite' )
                : __( 'WP_DEBUG is disabled.', 'security-hardening-suite' ),
            'remediation' => $debug_enabled
                ? __( 'Disable WP_DEBUG on production sites to prevent information disclosure.', 'security-hardening-suite' )
                : '',
        );

        // ---- Calculate Score ----
        $report['score']   = $this->calculate_score( $report['findings'] );
        $report['summary'] = $this->generate_summary( $report['findings'] );

        return $report;
    }

    /**
     * Sends the security report via email.
     *
     * @since 1.0.0
     * @param array  $report    Report data.
     * @param string $recipient Email address.
     * @return bool True on success.
     */
    public function send_report( array $report, string $recipient = '' ): bool {
        if ( empty( $recipient ) ) {
            $recipient = get_option( 'admin_email' );
        }

        $subject = sprintf(
            /* translators: %s: site name */
            __( '[%1$s] Security Report — Score: %2$d/100', 'security-hardening-suite' ),
            $report['site_name'],
            $report['score']
        );

        $message  = sprintf(
            /* translators: %s: site URL. */
            __( 'Security Hardening Suite Report for %s', 'security-hardening-suite' ),
            $report['site_url']
        ) . "\n";
        $message .= str_repeat( '=', 60 ) . "\n\n";
        $message .= sprintf(
            /* translators: %s: generation time */
            __( 'Generated: %s', 'security-hardening-suite' ),
            $report['generated_at']
        ) . "\n";
        $message .= sprintf(
            /* translators: %d: score out of 100 */
            __( 'Security Score: %d / 100', 'security-hardening-suite' ),
            $report['score']
        ) . "\n\n";

        $message .= __( 'Summary:', 'security-hardening-suite' ) . "\n";
        $message .= sprintf(
            /* translators: 1: failing count, 2: warning count, 3: passing count */
            __( '  %1$d failing, %2$d warnings, %3$d passing checks', 'security-hardening-suite' ),
            $report['summary']['fail'],
            $report['summary']['warning'],
            $report['summary']['pass']
        ) . "\n\n";

        if ( ! empty( $report['remediation'] ) ) {
            $message .= __( 'Remediation Steps:', 'security-hardening-suite' ) . "\n";
            $message .= str_repeat( '-', 40 ) . "\n";
            foreach ( $report['remediation'] as $i => $step ) {
                $message .= sprintf( "%d. %s\n", $i + 1, $step );
            }
            $message .= "\n";
        }

        $message .= sprintf(
            /* translators: %s: URL to the full report. */
            __( 'Full report: %s', 'security-hardening-suite' ),
            admin_url( 'tools.php?page=shs-settings&tab=reports' )
        ) . "\n";

        $headers = array( 'Content-Type: text/plain; charset=UTF-8' );

        $result = wp_mail( $recipient, $subject, $message, $headers );

        if ( $result ) {
            Logger::log( 'Security report emailed to: ' . $recipient );
        } else {
            Logger::log( 'Failed to send security report email.', 'error' );
        }

        return $result;
    }

    /**
     * Generates a summary of findings.
     *
     * @since 1.0.0
     * @param array $findings Report findings.
     * @return array Summary counts.
     */
    private function generate_summary( array $findings ): array {
        $summary = array(
            'pass'    => 0,
            'fail'    => 0,
            'warning' => 0,
            'info'    => 0,
            'total'   => count( $findings ),
        );

        foreach ( $findings as $finding ) {
            switch ( $finding['status'] ) {
                case 'pass':
                    ++$summary['pass'];
                    break;
                case 'fail':
                    ++$summary['fail'];
                    break;
                case 'warning':
                    ++$summary['warning'];
                    break;
                default:
                    ++$summary['info'];
                    break;
            }
        }

        return $summary;
    }

    /**
     * Calculates a security score from findings.
     *
     * @since 1.0.0
     * @param array $findings Report findings.
     * @return int Score 0-100.
     */
    private function calculate_score( array $findings ): int {
        if ( empty( $findings ) ) {
            return 0;
        }

        $score      = 100;
        $deductions = array(
            'critical' => 25,
            'high'     => 15,
            'medium'   => 10,
            'low'      => 5,
        );

        foreach ( $findings as $finding ) {
            if ( 'pass' === $finding['status'] || 'info' === $finding['status'] ) {
                continue;
            }

            $severity = $finding['severity'] ?? 'low';
            if ( isset( $deductions[ $severity ] ) ) {
                $score -= $deductions[ $severity ];
            }
        }

        return max( 0, min( 100, $score ) );
    }

    /**
     * Returns a human-readable label for a hardening check.
     *
     * @since 1.0.0
     * @param string $check Check key.
     * @return string Label.
     */
    private function get_hardening_label( string $check ): string {
        $labels = array(
            'disable_file_edit'             => __( 'File Editor Disabled (DISALLOW_FILE_EDIT)', 'security-hardening-suite' ),
            'disable_xmlrpc'                => __( 'XML-RPC Disabled', 'security-hardening-suite' ),
            'disable_directory_listing'     => __( 'Directory Listing Disabled', 'security-hardening-suite' ),
            'harden_wp_config'              => __( 'wp-config.php Constants Hardened', 'security-hardening-suite' ),
            'disable_application_passwords' => __( 'Application Passwords Disabled', 'security-hardening-suite' ),
        );

        return $labels[ $check ] ?? $check;
    }

    /**
     * Returns remediation text for a hardening check.
     *
     * @since 1.0.0
     * @param string $check Check key.
     * @return string Remediation.
     */
    private function get_hardening_remediation( string $check ): string {
        $remediations = array(
            'disable_file_edit'             => __( 'Define DISALLOW_FILE_EDIT as true in wp-config.php to prevent file editing from the admin dashboard.', 'security-hardening-suite' ),
            'disable_xmlrpc'                => __( 'Disable XML-RPC to prevent brute force attacks and DDoS amplification. This can be done via .htaccess rules or a plugin setting.', 'security-hardening-suite' ),
            'disable_directory_listing'     => __( 'Disable directory listing to prevent attackers from browsing your file structure. Add "Options -Indexes" to your .htaccess file.', 'security-hardening-suite' ),
            'harden_wp_config'              => __( 'Add security constants to wp-config.php: WP_AUTO_UPDATE_CORE, FORCE_SSL_ADMIN, and ensure unique authentication salts.', 'security-hardening-suite' ),
            'disable_application_passwords' => __( 'Disable application passwords to reduce the attack surface for API authentication.', 'security-hardening-suite' ),
        );

        return $remediations[ $check ] ?? '';
    }

    /**
     * Returns a human-readable label for a header check.
     *
     * @since 1.0.0
     * @param string $key Header key.
     * @return string Label.
     */
    private function get_header_label( string $key ): string {
        $labels = array(
            'hsts'         => __( 'HTTP Strict-Transport-Security (HSTS)', 'security-hardening-suite' ),
            'csp'          => __( 'Content-Security-Policy (CSP)', 'security-hardening-suite' ),
            'xfo'          => __( 'X-Frame-Options', 'security-hardening-suite' ),
            'content_type' => __( 'X-Content-Type-Options', 'security-hardening-suite' ),
            'referrer'     => __( 'Referrer-Policy', 'security-hardening-suite' ),
            'permissions'  => __( 'Permissions-Policy', 'security-hardening-suite' ),
        );

        return $labels[ $key ] ?? $key;
    }

    /**
     * Returns remediation text for a header check.
     *
     * @since 1.0.0
     * @param string $key    Header key.
     * @param array  $status Status array.
     * @return string Remediation.
     */
    private function get_header_remediation( string $key, array $status ): string {
        if ( ! $status['enabled'] ) {
            $remediations = array(
                'hsts'         => __( 'Enable HSTS to enforce HTTPS connections. Requires a valid SSL certificate.', 'security-hardening-suite' ),
                'csp'          => __( 'Enable Content-Security-Policy to prevent XSS and data injection attacks.', 'security-hardening-suite' ),
                'xfo'          => __( 'Enable X-Frame-Options to prevent clickjacking attacks.', 'security-hardening-suite' ),
                'content_type' => __( 'Enable X-Content-Type-Options to prevent MIME-type sniffing.', 'security-hardening-suite' ),
                'referrer'     => __( 'Enable a Referrer-Policy to control what referrer information is sent.', 'security-hardening-suite' ),
                'permissions'  => __( 'Enable Permissions-Policy to restrict browser feature access.', 'security-hardening-suite' ),
            );
            return $remediations[ $key ] ?? '';
        }

        if ( ! $status['detected'] ) {
            return __( 'Header is configured but was not detected in the HTTP response. Check for conflicts with server configuration or other plugins.', 'security-hardening-suite' );
        }

        return '';
    }

    /**
     * Checks if the current WordPress version is supported.
     *
     * @since 1.0.0
     * @return bool
     */
    private function is_wp_version_supported(): bool {
        $version = get_bloginfo( 'version' );
        $major   = substr( $version, 0, 3 ); // e.g., "6.7".

        // WordPress generally supports the last 3 major releases.
        $supported = array( '6.7', '6.6', '6.5', '6.4', '6.3' );
        return in_array( $major, $supported, true );
    }
}
