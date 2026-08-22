<?php
/**
 * Two-Factor Authentication (TOTP) class.
 *
 * @package SHS\Security
 * @since   1.0.0
 */

namespace SHS\Security;

use SHS\Utils\Logger;

/**
 * Implements Time-based One-Time Password (TOTP) authentication
 * as a second factor for WordPress logins.
 *
 * @since 1.0.0
 */
class TwoFactorAuth {

    /**
     * Number of digits in the TOTP code.
     *
     * @since 1.0.0
     * @var   int
     */
    private int $digits = 6;

    /**
     * Time step in seconds.
     *
     * @since 1.0.0
     * @var   int
     */
    private int $time_step = 30;

    /**
     * Allowed time drift windows (before and after).
     *
     * @since 1.0.0
     * @var   int
     */
    private int $window = 1;

    /**
     * Retrieves the TOTP secret for a user. Generates one if it does not exist.
     *
     * @since 1.0.0
     * @param int $user_id WordPress user ID.
     * @return string Base32-encoded secret.
     */
    public function get_or_create_secret( int $user_id ): string {
        $secret = get_user_meta( $user_id, 'shs_totp_secret', true );

        if ( empty( $secret ) ) {
            $secret = $this->generate_secret();
            update_user_meta( $user_id, 'shs_totp_secret', $secret );
            update_user_meta( $user_id, 'shs_totp_enabled', 0 );
        }

        return $secret;
    }

    /**
     * Generates a new random base32 secret.
     *
     * @since 1.0.0
     * @return string Base32-encoded secret.
     */
    public function generate_secret(): string {
        $bytes = random_bytes( 20 ); // 160-bit secret.
        return $this->base32_encode( $bytes );
    }

    /**
     * Generates a TOTP code for a given secret and timestamp.
     *
     * Implementation based on RFC 6238.
     *
     * @since 1.0.0
     * @param string   $secret   Base32-encoded secret.
     * @param int|null $timestamp Unix timestamp (defaults to current time).
     * @return string TOTP code.
     */
    public function generate_code( string $secret, ?int $timestamp = null ): string {
        if ( null === $timestamp ) {
            $timestamp = time();
        }

        $counter = pack( 'N*', 0 ) . pack( 'N*', (int) floor( $timestamp / $this->time_step ) );

        $decoded = $this->base32_decode( $secret );
        $hash    = hash_hmac( 'sha1', $counter, $decoded, true );

        // Dynamic truncation (RFC 4226).
        $offset = ord( $hash[ strlen( $hash ) - 1 ] ) & 0x0F;

        $code = (
            ( ( ord( $hash[ $offset ] ) & 0x7F ) << 24 ) |
            ( ( ord( $hash[ $offset + 1 ] ) & 0xFF ) << 16 ) |
            ( ( ord( $hash[ $offset + 2 ] ) & 0xFF ) << 8 ) |
            ( ord( $hash[ $offset + 3 ] ) & 0xFF )
        ) % pow( 10, $this->digits );

        return str_pad( (string) $code, $this->digits, '0', STR_PAD_LEFT );
    }

    /**
     * Validates a TOTP code against a secret, with time drift allowance.
     *
     * @since 1.0.0
     * @param string $secret  Base32-encoded secret.
     * @param string $code    Code to validate.
     * @return bool True if the code is valid.
     */
    public function validate_code( string $secret, string $code ): bool {
        $timestamp = time();

        for ( $i = - $this->window; $i <= $this->window; $i++ ) {
            $generated = $this->generate_code( $secret, $timestamp + ( $i * $this->time_step ) );
            if ( hash_equals( $generated, $code ) ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Generates the TOTP URI for use in QR codes (otpauth:// URI).
     *
     * @since 1.0.0
     * @param string $secret  Base32-encoded secret.
     * @param string $user    Username or email.
     * @return string otpauth URI.
     */
    public function get_otpauth_uri( string $secret, string $user ): string {
        $issuer = rawurlencode( get_bloginfo( 'name' ) );
        $user   = rawurlencode( $user );

        return sprintf(
            'otpauth://totp/%s:%s?secret=%s&issuer=%s&algorithm=SHA1&digits=%d&period=%d',
            $issuer,
            $user,
            $secret,
            $issuer,
            $this->digits,
            $this->time_step
        );
    }

    /**
     * Enables TOTP for a user after verifying setup.
     *
     * @since 1.0.0
     * @param int $user_id WordPress user ID.
     * @return void
     */
    public function enable_for_user( int $user_id ): void {
        update_user_meta( $user_id, 'shs_totp_enabled', 1 );
        Logger::log( 'TOTP enabled for user ID: ' . $user_id );
    }

    /**
     * Disables TOTP for a user.
     *
     * @since 1.0.0
     * @param int $user_id WordPress user ID.
     * @return void
     */
    public function disable_for_user( int $user_id ): void {
        delete_user_meta( $user_id, 'shs_totp_secret' );
        delete_user_meta( $user_id, 'shs_totp_enabled' );
        Logger::log( 'TOTP disabled for user ID: ' . $user_id );
    }

    /**
     * Checks if TOTP is enabled for a given user.
     *
     * @since 1.0.0
     * @param int $user_id WordPress user ID.
     * @return bool
     */
    public function is_enabled_for_user( int $user_id ): bool {
        return (bool) get_user_meta( $user_id, 'shs_totp_enabled', true );
    }

    /**
     * Encodes binary data to Base32 (RFC 4648).
     *
     * @since 1.0.0
     * @param string $data Binary data.
     * @return string Base32-encoded string.
     */
    private function base32_encode( string $data ): string {
        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $binary   = '';
        $result   = '';

        foreach ( str_split( $data ) as $char ) {
            $binary .= str_pad( decbin( ord( $char ) ), 8, '0', STR_PAD_LEFT );
        }

        $len = strlen( $binary );
        for ( $i = 0; $i < $len; $i += 5 ) {
            $chunk   = substr( $binary, $i, 5 );
            $result .= $alphabet[ bindec( str_pad( $chunk, 5, '0' ) ) ];
        }

        return $result;
    }

    /**
     * Decodes a Base32 string to binary.
     *
     * @since 1.0.0
     * @param string $data Base32-encoded string.
     * @return string Binary data.
     */
    private function base32_decode( string $data ): string {
        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $data     = strtoupper( $data );
        $binary   = '';
        $result   = '';

        foreach ( str_split( $data ) as $char ) {
            $pos = strpos( $alphabet, $char );
            if ( false === $pos ) {
                continue;
            }
            $binary .= str_pad( decbin( $pos ), 5, '0', STR_PAD_LEFT );
        }

        $len = strlen( $binary );
        for ( $i = 0; $i < $len; $i += 8 ) {
            $chunk = substr( $binary, $i, 8 );
            if ( strlen( $chunk ) < 8 ) {
                break;
            }
            $result .= chr( bindec( $chunk ) );
        }

        return $result;
    }
}
