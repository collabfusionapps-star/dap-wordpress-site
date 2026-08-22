<?php
declare(strict_types=1);

namespace Tests\Plugins\Security;

use PHPUnit\Framework\TestCase;
use SHS\Security\AutoHardener;

final class AutoHardenerTest extends TestCase
{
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

    private function set_environment( string $env ): void
    {
        $GLOBALS['_wp_function_overrides']['wp_get_environment_type'] = static fn () => $env;
    }

    private function set_all_hardening_enabled(): void
    {
        $GLOBALS['_wp_function_overrides']['get_option'] = static function ( string $option, mixed $default = false ) {
            if ( 'shs_settings' !== $option ) {
                return $default;
            }
            return array(
                'disable_file_edit'             => 1,
                'disable_xmlrpc'                => 1,
                'disable_directory_listing'     => 1,
                'harden_wp_config'              => 1,
                'disable_application_passwords' => 1,
            );
        };
    }

    public function test_apply_all_skips_file_writes_in_local_environment(): void
    {
        $this->set_environment( 'local' );
        $this->set_all_hardening_enabled();

        $results = ( new AutoHardener() )->apply_all();

        $this->assertContains( 'disable_file_edit', $results['skipped'] );
        $this->assertContains( 'disable_xmlrpc', $results['skipped'] );
        $this->assertContains( 'disable_directory_listing', $results['skipped'] );
        $this->assertContains( 'harden_wp_config', $results['skipped'] );
        $this->assertNotContains( 'disable_file_edit', $results['success'] );
    }

    public function test_apply_all_keeps_runtime_only_measures_in_local_environment(): void
    {
        $this->set_environment( 'local' );
        $this->set_all_hardening_enabled();

        $results = ( new AutoHardener() )->apply_all();

        // Application passwords are disabled at runtime, never via filesystem.
        $this->assertContains( 'disable_application_passwords', $results['success'] );
    }

    public function test_file_writes_deferred_in_local_environment(): void
    {
        $this->set_environment( 'local' );

        $hardener = new AutoHardener();

        $this->assertFalse( $hardener->apply_disable_file_edit() );
        $this->assertFalse( $hardener->apply_disable_xmlrpc() );
        $this->assertFalse( $hardener->apply_disable_directory_listing() );
        $this->assertFalse( $hardener->apply_harden_wp_config() );
    }
}
