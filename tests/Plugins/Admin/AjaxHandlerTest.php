<?php
declare(strict_types=1);

namespace Tests\Plugins\Admin;

use PHPUnit\Framework\TestCase;
use SHS\Admin\AjaxHandler;
use SHS\Security\LoginSecurity;
use SHS\Security\TwoFactorAuth;

final class AjaxHandlerTest extends TestCase
{
    private const STORED_SECRET = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';

    private array $captured = array();

    protected function setUp(): void
    {
        parent::setUp();
        $this->captured                   = array();
        $GLOBALS['_wp_function_overrides'] = [];
        $GLOBALS['_test_transients']       = [];
        $_SERVER                           = [];
        $_POST                             = [];

        // Default pass-through for the AJAX guard.
        $GLOBALS['_wp_function_overrides']['check_ajax_referer'] = static fn () => true;
        $GLOBALS['_wp_function_overrides']['current_user_can']   = static fn () => true;
        $GLOBALS['_wp_function_overrides']['get_current_user_id'] = static fn () => 1;
        $GLOBALS['_wp_function_overrides']['get_userdata']        = static fn ( int $id ) => new \WP_User( array( 'ID' => $id, 'user_pass' => 'hash' ) );
        $GLOBALS['_wp_function_overrides']['wp_check_password']   = static fn () => true;
        $GLOBALS['_wp_function_overrides']['get_user_meta']       = static function ( int $id, string $key, bool $single = false ) {
            if ( 'shs_totp_secret' === $key ) {
                return self::STORED_SECRET;
            }
            return false;
        };

        $GLOBALS['_wp_function_overrides']['wp_send_json_success'] = function ( mixed $data = null ) {
            $this->captured['success'] = $data;
        };
        $GLOBALS['_wp_function_overrides']['wp_send_json_error'] = function ( mixed $data = null ) {
            $this->captured['error'] = $data;
        };
    }

    protected function tearDown(): void
    {
        $GLOBALS['_wp_function_overrides'] = [];
        $_SERVER                           = [];
        $_POST                             = [];
        parent::tearDown();
    }

    private function handler(): AjaxHandler
    {
        return new AjaxHandler(
            array(
                'login_security' => new LoginSecurity( array( 'totp_enabled' => 1 ) ),
            )
        );
    }

    public function test_verify_totp_setup_enables_with_valid_code_for_stored_secret(): void
    {
        $totp = new TwoFactorAuth();
        $code = $totp->generate_code( self::STORED_SECRET, time() );

        $_POST['code']     = $code;
        $_POST['password'] = 'correct-password';
        $_POST['user_id']  = 1;

        $this->handler()->verify_totp_setup();

        $this->assertArrayHasKey( 'success', $this->captured );
    }

    public function test_verify_totp_setup_rejects_code_not_matching_stored_secret(): void
    {
        // A code that is valid for a DIFFERENT (attacker-chosen) secret must
        // not be accepted — the handler validates against the stored secret.
        $_POST['code']     = '000000';
        $_POST['password'] = 'correct-password';
        $_POST['user_id']  = 1;

        $this->handler()->verify_totp_setup();

        $this->assertArrayHasKey( 'error', $this->captured );
        $this->assertStringContainsString( 'Invalid code', $this->captured['error']['message'] );
    }

    public function test_verify_totp_setup_requires_password_confirmation(): void
    {
        $totp = new TwoFactorAuth();
        $code = $totp->generate_code( self::STORED_SECRET, time() );

        $GLOBALS['_wp_function_overrides']['wp_check_password'] = static fn () => false;

        $_POST['code']     = $code;
        $_POST['password'] = 'wrong-password';
        $_POST['user_id']  = 1;

        $this->handler()->verify_totp_setup();

        $this->assertArrayHasKey( 'error', $this->captured );
        $this->assertStringContainsString( 'password', $this->captured['error']['message'] );
    }

    public function test_verify_totp_setup_rejects_unprivileged_edit_of_another_user(): void
    {
        $totp = new TwoFactorAuth();
        $code = $totp->generate_code( self::STORED_SECRET, time() );

        $GLOBALS['_wp_function_overrides']['current_user_can'] = static fn ( string $cap ) => 'manage_options' === $cap;

        $_POST['code']     = $code;
        $_POST['password'] = 'correct-password';
        $_POST['user_id']  = 2; // Editing another user without edit_user capability.

        $this->handler()->verify_totp_setup();

        $this->assertArrayHasKey( 'error', $this->captured );
    }
}
