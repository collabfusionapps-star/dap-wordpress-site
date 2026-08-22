<?php
declare(strict_types=1);

namespace Tests\Plugins\Security;

use PHPUnit\Framework\TestCase;
use SHS\Security\LoginSecurity;

final class LoginSecurityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $GLOBALS['_wp_function_overrides'] = [];
        $GLOBALS['_test_transients']       = [];
        $_SERVER                           = [];
        $_POST                             = [];
    }

    protected function tearDown(): void
    {
        $GLOBALS['_wp_function_overrides'] = [];
        $_SERVER                           = [];
        $_POST                             = [];
        parent::tearDown();
    }

    private function totp_enabled_user(): \WP_User
    {
        return new \WP_User( array( 'ID' => 1, 'user_login' => 'admin', 'user_pass' => 'hash' ) );
    }

    private function enable_totp_for_user( int $user_id ): void
    {
        $GLOBALS['_wp_function_overrides']['get_user_meta'] = static function ( int $id, string $key, bool $single = false ) use ( $user_id ) {
            if ( $id !== $user_id ) {
                return false;
            }
            if ( 'shs_totp_enabled' === $key ) {
                return 1;
            }
            if ( 'shs_totp_secret' === $key ) {
                return 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';
            }
            return false;
        };
    }

    public function test_totp_login_passes_through_when_disabled(): void
    {
        $ls   = new LoginSecurity( array( 'totp_enabled' => 0 ) );
        $user = $this->totp_enabled_user();

        $this->assertSame( $user, $ls->check_totp_login( $user, 'admin' ) );
    }

    public function test_totp_login_requires_code_when_enabled(): void
    {
        $ls   = new LoginSecurity( array( 'totp_enabled' => 1 ) );
        $user = $this->totp_enabled_user();
        $this->enable_totp_for_user( 1 );

        $_POST['shs_totp_code'] = '';

        $result = $ls->check_totp_login( $user, 'admin' );

        $this->assertInstanceOf( \WP_Error::class, $result );
        $this->assertSame( 'shs_totp_required', $result->get_error_code() );
    }

    public function test_totp_login_rate_limits_after_five_failures(): void
    {
        $ls   = new LoginSecurity( array( 'totp_enabled' => 1 ) );
        $user = $this->totp_enabled_user();
        $this->enable_totp_for_user( 1 );

        $_POST['shs_totp_code'] = '000000';

        for ( $i = 0; $i < 5; $i++ ) {
            $result = $ls->check_totp_login( $user, 'admin' );
            $this->assertSame( 'shs_totp_invalid', $result->get_error_code() );
        }

        $sixth = $ls->check_totp_login( $user, 'admin' );

        $this->assertInstanceOf( \WP_Error::class, $sixth );
        $this->assertSame( 'shs_totp_locked', $sixth->get_error_code() );
    }

    public function test_login_attempts_blocked_for_locked_out_ip(): void
    {
        $_SERVER['REMOTE_ADDR'] = '203.0.113.9';

        $GLOBALS['_wp_function_overrides']['get_option'] = static function ( string $option, mixed $default = false ) {
            if ( 'shs_ip_lockouts' === $option ) {
                return array( '203.0.113.9' => time() + 3600 );
            }
            if ( 'shs_settings' === $option ) {
                return array();
            }
            return $default;
        };

        $ls = new LoginSecurity( array( 'login_limit_enabled' => 1 ) );

        $result = $ls->check_login_attempts( null, 'admin', 'password' );

        $this->assertInstanceOf( \WP_Error::class, $result );
        $this->assertSame( 'shs_locked_out', $result->get_error_code() );
    }
}
