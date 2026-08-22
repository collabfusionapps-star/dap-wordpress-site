<?php
/**
 * Helper utilities class.
 *
 * @package SHS\Utils
 * @since   1.0.0
 */

namespace SHS\Utils;

/**
 * Static helper methods used across the plugin.
 *
 * @since 1.0.0
 */
class Helpers {

    /**
     * Returns the client IP address, considering proxy headers.
     *
     * @since 1.0.0
     * @return string
     */
    public static function get_ip_address(): string {
        $remote_addr = isset( $_SERVER['REMOTE_ADDR'] )
            ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) )
            : '';

        $ip = $remote_addr;

        // Forwarded headers are spoofable by anyone, so only trust them when
        // the immediate peer (REMOTE_ADDR) is a configured trusted proxy.
        if ( self::is_trusted_proxy( $remote_addr ) ) {
            if ( ! empty( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) {
                $forwarded = explode( ',', sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) );
                $ip        = trim( (string) $forwarded[0] );
            } elseif ( ! empty( $_SERVER['HTTP_X_REAL_IP'] ) ) {
                $ip = sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_REAL_IP'] ) );
            }
        }

        return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '127.0.0.1';
    }

    /**
     * Determines whether the given IP is a trusted proxy allowed to forward
     * client-identifying headers. Trusted proxies are configured as a
     * comma-separated list of IPs or CIDR ranges in the plugin settings.
     *
     * @since 1.0.0
     * @param string $ip Remote address of the immediate peer.
     * @return bool
     */
    public static function is_trusted_proxy( string $ip ): bool {
        if ( '' === $ip ) {
            return false;
        }

        $settings = get_option( SHS_OPTION_NAME, array() );
        $trusted  = isset( $settings['trusted_proxies'] ) ? trim( (string) $settings['trusted_proxies'] ) : '';

        if ( '' === $trusted ) {
            return false;
        }

        foreach ( array_map( 'trim', explode( ',', $trusted ) ) as $entry ) {
            if ( '' !== $entry && self::ip_matches( $ip, $entry ) ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Matches an IP against a plain IP or CIDR range.
     *
     * @since 1.0.0
     * @param string $ip   Candidate IP address.
     * @param string $rule Plain IP or CIDR (e.g. "10.0.0.1" or "10.0.0.0/8").
     * @return bool
     */
    private static function ip_matches( string $ip, string $rule ): bool {
        $ip   = trim( $ip );
        $rule = trim( $rule );

        if ( false === strpos( $rule, '/' ) ) {
            return hash_equals( $ip, $rule );
        }

        $parts  = explode( '/', $rule, 2 );
        $subnet = $parts[0];
        $bits   = isset( $parts[1] ) ? (int) $parts[1] : 0;

        if ( ! filter_var( $ip, FILTER_VALIDATE_IP ) || ! filter_var( $subnet, FILTER_VALIDATE_IP ) ) {
            return false;
        }

        $ip_v6     = false !== strpos( $ip, ':' );
        $subnet_v6 = false !== strpos( $subnet, ':' );

        if ( $ip_v6 !== $subnet_v6 ) {
            return false;
        }

        if ( $ip_v6 ) {
            $bits = ( $bits < 0 || $bits > 128 ) ? 128 : $bits;
            return self::binary_in_cidr( (string) inet_pton( $ip ), (string) inet_pton( $subnet ), $bits, 16 );
        }

        $bits = ( $bits < 0 || $bits > 32 ) ? 32 : $bits;
        return self::binary_in_cidr( (string) inet_pton( $ip ), (string) inet_pton( $subnet ), $bits, 4 );
    }

    /**
     * Compares two packed IP binaries within a CIDR prefix length.
     *
     * @since 1.0.0
     * @param string $ip_bin     Packed candidate address.
     * @param string $subnet_bin Packed subnet address.
     * @param int    $bits       Prefix length.
     * @param int    $bytes      Address size in bytes (4 or 16).
     * @return bool
     */
    private static function binary_in_cidr( string $ip_bin, string $subnet_bin, int $bits, int $bytes ): bool {
        if ( '' === $ip_bin || '' === $subnet_bin ) {
            return false;
        }

        $full = $bits >> 3;
        $rem  = $bits & 7;

        if ( $full > 0 && substr( $ip_bin, 0, $full ) !== substr( $subnet_bin, 0, $full ) ) {
            return false;
        }

        if ( $rem > 0 && $full < $bytes ) {
            $mask = ( 0xff << ( 8 - $rem ) ) & 0xff;
            return ( ord( $ip_bin[ $full ] ) & $mask ) === ( ord( $subnet_bin[ $full ] ) & $mask );
        }

        return true;
    }

    /**
     * Checks whether the current request is performed over HTTPS.
     *
     * @since 1.0.0
     * @return bool
     */
    public static function is_https(): bool {
        return is_ssl();
    }

    /**
     * Converts a file size in bytes to a human-readable string.
     *
     * @since 1.0.0
     * @param int $bytes Size in bytes.
     * @return string Human-readable size.
     */
    public static function format_file_size( int $bytes ): string {
        $units      = array( 'B', 'KB', 'MB', 'GB', 'TB' );
        $unit_count = count( $units );

        for ( $i = 0; $bytes >= 1024 && $i < $unit_count - 1; $i++ ) {
            $bytes /= 1024;
        }

        return round( $bytes, 2 ) . ' ' . $units[ $i ];
    }

    /**
     * Formats a Unix timestamp for display.
     *
     * @since 1.0.0
     * @param int $timestamp Unix timestamp.
     * @return string Formatted date/time.
     */
    public static function format_timestamp( int $timestamp ): string {
        if ( 0 === $timestamp ) {
            return '--';
        }

        return date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $timestamp );
    }

    /**
     * Returns a CSS class for a severity level badge.
     *
     * @since 1.0.0
     * @param string $severity Severity level.
     * @return string CSS class.
     */
    public static function severity_badge_class( string $severity ): string {
        $map = array(
            'critical' => 'shs-badge-critical',
            'high'     => 'shs-badge-high',
            'medium'   => 'shs-badge-medium',
            'low'      => 'shs-badge-low',
            'info'     => 'shs-badge-info',
        );

        return $map[ $severity ] ?? 'shs-badge-info';
    }

    /**
     * Returns a CSS class for a status indicator.
     *
     * @since 1.0.0
     * @param string $status Status: 'pass', 'fail', 'warning'.
     * @return string CSS class.
     */
    public static function status_class( string $status ): string {
        $map = array(
            'pass'    => 'shs-status-pass',
            'fail'    => 'shs-status-fail',
            'warning' => 'shs-status-warning',
        );

        return $map[ $status ] ?? 'shs-status-info';
    }

    /**
     * Returns translated label for a status.
     *
     * @since 1.0.0
     * @param string $status Status key.
     * @return string Translated label.
     */
    public static function status_label( string $status ): string {
        $labels = array(
            'pass'    => __( 'Pass', 'security-hardening-suite' ),
            'fail'    => __( 'Fail', 'security-hardening-suite' ),
            'warning' => __( 'Warning', 'security-hardening-suite' ),
            'info'    => __( 'Info', 'security-hardening-suite' ),
        );

        return $labels[ $status ] ?? $status;
    }
}
