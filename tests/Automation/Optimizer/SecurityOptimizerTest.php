<?php
declare(strict_types=1);

namespace Tests\Automation\Optimizer;

use AgencyAutomation\Automation\Optimizer\SecurityOptimizer;
use PHPUnit\Framework\TestCase;

/**
 * @covers \AgencyAutomation\Automation\Optimizer\SecurityOptimizer
 */
class SecurityOptimizerTest extends TestCase {

    private SecurityOptimizer $optimizer;

    protected function setUp(): void {
        parent::setUp();
        $this->optimizer = new SecurityOptimizer();
    }

    public function testHardenReturnsResultArray(): void {
        $result = $this->optimizer->harden();
        $this->assertArrayHasKey( 'success', $result );
        $this->assertArrayHasKey( 'performed', $result );
        $this->assertArrayHasKey( 'warnings', $result );
    }

    public function testGetNameReturnsString(): void {
        $this->assertIsString( $this->optimizer->getName() );
    }

    public function testHardenWithCustomConfig(): void {
        $optimizer = new SecurityOptimizer( [ 'disable_xmlrpc' => false, 'auto_update_core' => 'none', 'auto_update_plugins' => true ] );
        $result = $optimizer->harden();
        $this->assertArrayHasKey( 'success', $result );
    }

    public function testHardenPerformsActions(): void {
        $result = $this->optimizer->harden();
        $this->assertIsArray( $result['performed'] );
    }

    public function testHardenReturnsWarningsArray(): void {
        $result = $this->optimizer->harden();
        $this->assertIsArray( $result['warnings'] );
    }

    public function testHardenWithFileEditorDisabled(): void {
        $GLOBALS['_wp_function_overrides']['defined'] = function( $name ) { return 'DISALLOW_FILE_EDIT' === $name; };
        $GLOBALS['_wp_function_overrides']['constant'] = function( $name ) { return 'DISALLOW_FILE_EDIT' === $name; };
        $result = $this->optimizer->harden();
        $this->assertArrayHasKey( 'performed', $result );
        unset( $GLOBALS['_wp_function_overrides']['defined'] );
        unset( $GLOBALS['_wp_function_overrides']['constant'] );
    }
}
