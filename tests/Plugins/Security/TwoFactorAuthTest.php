<?php
declare(strict_types=1);

namespace Tests\Plugins\Security;

use PHPUnit\Framework\TestCase;
use SHS\Security\TwoFactorAuth;

final class TwoFactorAuthTest extends TestCase
{
    // RFC 6238 test secret: ASCII "12345678901234567890" in base32.
    private const RFC_SECRET = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';

    protected function setUp(): void
    {
        parent::setUp();
        $GLOBALS['_wp_function_overrides'] = [];
        $GLOBALS['_test_transients']       = [];
    }

    protected function tearDown(): void
    {
        $GLOBALS['_wp_function_overrides'] = [];
        parent::tearDown();
    }

    public function test_generate_code_matches_rfc6238_vector(): void
    {
        $totp = new TwoFactorAuth();

        // TOTP (SHA-1, 6 digits) for secret "12345678901234567890" at T=59.
        $this->assertSame( '287082', $totp->generate_code( self::RFC_SECRET, 59 ) );
    }

    public function test_generate_code_is_six_digits(): void
    {
        $totp = new TwoFactorAuth();

        $this->assertMatchesRegularExpression( '/^\d{6}$/', $totp->generate_code( self::RFC_SECRET ) );
    }

    public function test_validate_code_accepts_generated_code(): void
    {
        $totp = new TwoFactorAuth();

        $code = $totp->generate_code( self::RFC_SECRET, time() );

        $this->assertTrue( $totp->validate_code( self::RFC_SECRET, $code ) );
    }

    public function test_validate_code_rejects_wrong_code(): void
    {
        $totp = new TwoFactorAuth();

        $this->assertFalse( $totp->validate_code( self::RFC_SECRET, '000000' ) );
    }

    public function test_validate_code_honors_time_drift_window(): void
    {
        $totp = new TwoFactorAuth();

        // One step ahead (30s) is within the +/-1 window.
        $next = $totp->generate_code( self::RFC_SECRET, time() + 30 );
        $this->assertTrue( $totp->validate_code( self::RFC_SECRET, $next ) );

        // Three steps ahead (90s) is outside the window.
        $far = $totp->generate_code( self::RFC_SECRET, time() + 90 );
        $this->assertFalse( $totp->validate_code( self::RFC_SECRET, $far ) );
    }

    public function test_get_or_create_secret_generates_and_stores_when_missing(): void
    {
        $totp    = new TwoFactorAuth();
        $stored  = array();

        $GLOBALS['_wp_function_overrides']['get_user_meta']    = static fn () => false;
        $GLOBALS['_wp_function_overrides']['update_user_meta'] = static function ( int $user_id, string $key, mixed $value ) use ( &$stored ) {
            $stored[ $key ] = $value;
            return 1;
        };

        $secret = $totp->get_or_create_secret( 1 );

        $this->assertNotSame( '', $secret );
        $this->assertSame( $secret, $stored['shs_totp_secret'] );
    }

    public function test_get_or_create_secret_returns_existing_secret(): void
    {
        $totp   = new TwoFactorAuth();
        $writes = 0;

        $GLOBALS['_wp_function_overrides']['get_user_meta']    = static fn ( int $user_id, string $key ) => 'EXISTING';
        $GLOBALS['_wp_function_overrides']['update_user_meta'] = static function () use ( &$writes ) {
            ++$writes;
            return 1;
        };

        $this->assertSame( 'EXISTING', $totp->get_or_create_secret( 1 ) );
        $this->assertSame( 0, $writes );
    }
}
