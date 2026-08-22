<?php
declare(strict_types=1);

namespace Tests\Automation\Deployment;

use AgencyAutomation\Automation\Blueprint\Blueprint;
use AgencyAutomation\Automation\Deployment\DeploymentEngine;
use PHPUnit\Framework\TestCase;

/**
 * Minimal blueprint double exercising only what phaseCreateMenus() reads
 * (getMenus()) — the rest of BlueprintInterface gets Blueprint's defaults.
 */
class MenuOnlyTestBlueprint extends Blueprint {
    public function __construct() {
        parent::__construct( 'menu-only-test', 'Menu Only Test', 'Test double for menu idempotency.' );
    }

    public function getPages(): array {
        return [];
    }

    public function getPlugins(): array {
        return [];
    }

    public function getMenus(): array {
        return [
            [
                'name'     => 'Primary Menu',
                'location' => 'primary',
                'items'    => [
                    [ 'title' => 'Home', 'type' => 'page', 'ref' => 'home' ],
                    [ 'title' => 'About', 'type' => 'page', 'ref' => 'about' ],
                ],
            ],
        ];
    }
}

/**
 * @covers \AgencyAutomation\Automation\Deployment\DeploymentEngine
 */
class DeploymentEngineTest extends TestCase {

    private DeploymentEngine $engine;

    protected function setUp(): void {
        parent::setUp();
        $GLOBALS['_wp_function_overrides']['wp_get_environment_type'] = function() { return 'development'; };
        $GLOBALS['_test_nav_menus'] = [];
        $this->engine = new DeploymentEngine( [ 'provisioning' => [ 'enabled' => false ], 'optimization' => [ 'run_performance_audit' => false, 'run_security_harden' => false ], 'ssl' => [ 'enabled' => false ], 'monitoring' => [] ] );
    }

    protected function tearDown(): void {
        unset( $GLOBALS['_wp_function_overrides']['wp_get_environment_type'] );
        $GLOBALS['_test_nav_menus'] = [];
        parent::tearDown();
    }

    /**
     * Regression test for the duplicate-menu-item bug: phaseCreateMenus()
     * reused an existing menu on a second run but re-inserted every item
     * unconditionally, doubling the nav on every re-deploy. Calling it
     * twice against the same blueprint must produce the same item count
     * both times, not double it.
     */
    public function testCreateMenusIsIdempotentAcrossRepeatedCalls(): void {
        $blueprint = new MenuOnlyTestBlueprint();
        $method    = new \ReflectionMethod( DeploymentEngine::class, 'phaseCreateMenus' );
        $method->setAccessible( true );

        // log() reads $startTime, normally set by deploy(); calling the
        // phase directly (bypassing deploy()) needs it seeded first.
        $startTimeProp = new \ReflectionProperty( DeploymentEngine::class, 'startTime' );
        $startTimeProp->setAccessible( true );
        $startTimeProp->setValue( $this->engine, microtime( true ) );

        $method->invoke( $this->engine, $blueprint );
        $menuId     = array_key_first( $GLOBALS['_test_nav_menus'] );
        $firstItems = wp_get_nav_menu_items( $menuId );
        $this->assertCount( 2, $firstItems );

        // Simulate a re-run (resumed/retried deploy) against the same site.
        $method->invoke( $this->engine, $blueprint );
        $secondItems = wp_get_nav_menu_items( $menuId );

        $this->assertCount( 2, $secondItems, 'Re-running phaseCreateMenus() must not duplicate existing items.' );
        $this->assertSame( 1, count( $GLOBALS['_test_nav_menus'] ), 'Re-running must not create a second menu either.' );
    }

    public function testDeployReturnsResultArray(): void {
        $result = $this->engine->deploy( 'test-blueprint', 'example.com' );
        $this->assertArrayHasKey( 'success', $result );
        $this->assertArrayHasKey( 'site', $result );
        $this->assertArrayHasKey( 'log', $result );
        $this->assertArrayHasKey( 'errors', $result );
    }

    public function testDeployWithUnknownBlueprintReturnsError(): void {
        $result = $this->engine->deploy( 'nonexistent-blueprint', 'test.com' );
        $this->assertFalse( $result['success'] );
        $this->assertNotEmpty( $result['errors'] );
    }

    public function testDeployWithOverrides(): void {
        $result = $this->engine->deploy( 'test-blueprint', 'example.com', [ 'site_title' => 'Custom Site' ] );
        $this->assertArrayHasKey( 'log', $result );
    }

    public function testConstructorWithCustomConfig(): void {
        $engine = new DeploymentEngine( [ 'provisioning' => [ 'enabled' => false ] ] );
        $this->assertInstanceOf( DeploymentEngine::class, $engine );
    }
}
