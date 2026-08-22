<?php
declare(strict_types=1);

namespace Tests\Plugins\Utils;

use PHPUnit\Framework\TestCase;
use SHS\Utils\Helpers;

final class HelpersTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $GLOBALS['_wp_function_overrides'] = [];
        $_SERVER                          = [];
        $_POST                            = [];
    }

    protected function tearDown(): void
    {
        $GLOBALS['_wp_function_overrides'] = [];
        $_SERVER                          = [];
        $_POST                            = [];
        parent::tearDown();
    }

    public function test_ip_address_falls_back_to_remote_addr_by_default(): void
    {
        $_SERVER['REMOTE_ADDR']          = '203.0.113.7';
        $_SERVER['HTTP_X_FORWARDED_FOR'] = '198.51.100.9';

        $this->assertSame( '203.0.113.7', Helpers::get_ip_address() );
    }

    public function test_ip_address_ignores_spoofed_forwarded_header(): void
    {
        // No trusted proxies configured, so the forwarded header must be ignored.
        $_SERVER['REMOTE_ADDR']          = '203.0.113.7';
        $_SERVER['HTTP_X_FORWARDED_FOR'] = '198.51.100.9';
        $GLOBALS['_wp_function_overrides']['get_option'] = static fn ( string $option, mixed $default = false ) => $default;

        $this->assertSame( '203.0.113.7', Helpers::get_ip_address() );
    }

    public function test_ip_address_honors_forwarded_header_from_trusted_proxy(): void
    {
        $_SERVER['REMOTE_ADDR']          = '10.0.0.1';
        $_SERVER['HTTP_X_FORWARDED_FOR'] = '198.51.100.9';
        $GLOBALS['_wp_function_overrides']['get_option'] = static function ( string $option, mixed $default = false ) {
            return 'shs_settings' === $option ? array( 'trusted_proxies' => '10.0.0.1' ) : $default;
        };

        $this->assertSame( '198.51.100.9', Helpers::get_ip_address() );
    }

    public function test_is_trusted_proxy_matches_exact_ip(): void
    {
        $GLOBALS['_wp_function_overrides']['get_option'] = static function ( string $option, mixed $default = false ) {
            return 'shs_settings' === $option ? array( 'trusted_proxies' => '10.0.0.1' ) : $default;
        };

        $this->assertTrue( Helpers::is_trusted_proxy( '10.0.0.1' ) );
        $this->assertFalse( Helpers::is_trusted_proxy( '10.0.0.2' ) );
    }

    public function test_is_trusted_proxy_matches_cidr_range(): void
    {
        $GLOBALS['_wp_function_overrides']['get_option'] = static function ( string $option, mixed $default = false ) {
            return 'shs_settings' === $option ? array( 'trusted_proxies' => '10.0.0.0/8' ) : $default;
        };

        $this->assertTrue( Helpers::is_trusted_proxy( '10.1.2.3' ) );
        $this->assertFalse( Helpers::is_trusted_proxy( '11.0.0.1' ) );
    }

    public function test_is_trusted_proxy_is_false_when_none_configured(): void
    {
        $GLOBALS['_wp_function_overrides']['get_option'] = static fn ( string $option, mixed $default = false ) => $default;

        $this->assertFalse( Helpers::is_trusted_proxy( '10.0.0.1' ) );
    }
}
