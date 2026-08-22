<?php
declare(strict_types=1);

namespace Tests\Automation\Optimizer;

use AgencyAutomation\Automation\Optimizer\PerformanceOptimizer;
use PHPUnit\Framework\TestCase;

/**
 * @covers \AgencyAutomation\Automation\Optimizer\PerformanceOptimizer
 */
class PerformanceOptimizerTest extends TestCase {

    private PerformanceOptimizer $optimizer;

    protected function setUp(): void {
        parent::setUp();
        $this->optimizer = new PerformanceOptimizer();
    }

    public function testOptimizeReturnsResultArray(): void {
        $result = $this->optimizer->optimize();
        $this->assertArrayHasKey( 'success', $result );
        $this->assertArrayHasKey( 'performed', $result );
        $this->assertArrayHasKey( 'errors', $result );
    }

    public function testGetNameReturnsString(): void {
        $this->assertIsString( $this->optimizer->getName() );
    }

    public function testOptimizeWithCustomConfig(): void {
        $optimizer = new PerformanceOptimizer( [ 'run_performance_audit' => false, 'enable_compression' => false, 'enable_browser_caching' => false ] );
        $result = $optimizer->optimize();
        $this->assertArrayHasKey( 'success', $result );
    }

    public function testOptimizeWithAuditDisabled(): void {
        $optimizer = new PerformanceOptimizer( [ 'run_performance_audit' => false ] );
        $result = $optimizer->optimize();
        $this->assertArrayHasKey( 'success', $result );
    }

    public function testOptimizeWithDisabledSteps(): void {
        $optimizer = new PerformanceOptimizer( [
            'disable_xmlrpc' => false,
            'setup_page_cache' => false,
            'lazy_load' => false,
            'webp_conversion' => false,
            'heartbeat_location' => 'disabled',
        ] );
        $result = $optimizer->optimize();
        $this->assertArrayHasKey( 'performed', $result );
    }
}
