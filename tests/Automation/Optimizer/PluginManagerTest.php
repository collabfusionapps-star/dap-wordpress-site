<?php
declare(strict_types=1);

namespace Tests\Automation\Optimizer;

use AgencyAutomation\Automation\Optimizer\PluginManager;
use PHPUnit\Framework\TestCase;

/**
 * @covers \AgencyAutomation\Automation\Optimizer\PluginManager
 */
class PluginManagerTest extends TestCase {

    private PluginManager $manager;

    protected function setUp(): void {
        parent::setUp();
        $this->manager = new PluginManager();
    }

    public function testGetNameReturnsString(): void {
        $this->assertIsString( $this->manager->getName() );
    }

    public function testInstallPluginsReturnsArray(): void {
        $result = $this->manager->installPlugins( [] );
        $this->assertArrayHasKey( 'success', $result );
        $this->assertArrayHasKey( 'installed', $result );
        $this->assertArrayHasKey( 'errors', $result );
    }

    public function testInstallPluginsWithMissingSlug(): void {
        $result = $this->manager->installPlugins( [
            [ 'source' => 'wordpress.org' ],
        ] );
        $this->assertNotEmpty( $result['errors'] );
    }

    public function testInstallPluginsWithUnknownSource(): void {
        $result = $this->manager->installPlugins( [
            [ 'slug' => 'test-plugin', 'source' => 'unknown-source' ],
        ] );
        $this->assertNotEmpty( $result['errors'] );
    }

    public function testActivatePluginReturnsArray(): void {
        $result = $this->manager->activatePlugin( 'nonexistent-plugin' );
        $this->assertArrayHasKey( 'success', $result );
        $this->assertArrayHasKey( 'message', $result );
        $this->assertFalse( $result['success'] );
    }

    public function testDeactivatePluginReturnsArray(): void {
        $result = $this->manager->deactivatePlugin( 'nonexistent-plugin' );
        $this->assertArrayHasKey( 'success', $result );
    }

    public function testIsPluginInstalledReturnsFalse(): void {
        $this->assertFalse( $this->manager->isPluginInstalled( 'nonexistent' ) );
    }

    public function testGetInstalledReturnsArray(): void {
        $this->assertIsArray( $this->manager->getInstalled() );
    }
}
