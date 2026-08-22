<?php
declare(strict_types=1);

namespace Tests\Automation\Blueprint;

use AgencyAutomation\Automation\Blueprint\Blueprint;
use AgencyAutomation\Automation\Blueprint\BlueprintInterface;
use PHPUnit\Framework\TestCase;

/**
 * Concrete implementation for testing the abstract Blueprint class.
 */
class TestableBlueprint extends Blueprint {
    public function getPages(): array {
        return [
            [ 'slug' => 'home', 'title' => 'Home', 'menu_order' => 1 ],
            [ 'slug' => 'about', 'title' => 'About', 'menu_order' => 2 ],
        ];
    }

    public function getPlugins(): array {
        return [
            [ 'slug' => 'akismet', 'source' => 'wordpress.org', 'activate' => true ],
        ];
    }

    public function getMemoryLimit(): string {
        return '128M';
    }
}

/**
 * @covers \AgencyAutomation\Automation\Blueprint\Blueprint
 */
class BlueprintTest extends TestCase {

    private TestableBlueprint $blueprint;

    protected function setUp(): void {
        $this->blueprint = new TestableBlueprint( 'test', 'Test Blueprint', 'A test blueprint.' );
    }

    public function testImplementsBlueprintInterface(): void {
        self::assertInstanceOf( BlueprintInterface::class, $this->blueprint );
    }

    public function testGetSlug(): void {
        self::assertSame( 'test', $this->blueprint->getSlug() );
    }

    public function testGetLabel(): void {
        self::assertSame( 'Test Blueprint', $this->blueprint->getLabel() );
    }

    public function testGetDescription(): void {
        self::assertSame( 'A test blueprint.', $this->blueprint->getDescription() );
    }

    public function testGetMemoryLimit(): void {
        self::assertSame( '128M', $this->blueprint->getMemoryLimit() );
    }

    public function testGetPostTypesReturnsEmptyByDefault(): void {
        self::assertSame( [], $this->blueprint->getPostTypes() );
    }

    public function testGetTaxonomiesReturnsEmptyByDefault(): void {
        self::assertSame( [], $this->blueprint->getTaxonomies() );
    }

    public function testGetAcfFieldGroupsReturnsEmptyByDefault(): void {
        self::assertSame( [], $this->blueprint->getAcfFieldGroups() );
    }

    public function testGetThemeReturnsModernThemeByDefault(): void {
        $theme = $this->blueprint->getTheme();
        self::assertSame( 'modern-wordpress-theme', $theme['slug'] );
        self::assertSame( 'local', $theme['source'] );
    }

    public function testGetMenusReturnsEmptyByDefault(): void {
        self::assertSame( [], $this->blueprint->getMenus() );
    }

    public function testGetWidgetsReturnsEmptyByDefault(): void {
        self::assertSame( [], $this->blueprint->getWidgets() );
    }

    public function testGetSettingsReturnsExpectedDefaults(): void {
        $settings = $this->blueprint->getSettings();

        self::assertSame( 'UTC', $settings['timezone_string'] );
        self::assertSame( 'F j, Y', $settings['date_format'] );
        self::assertSame( 'g:i a', $settings['time_format'] );
        self::assertSame( 10, $settings['posts_per_page'] );
        self::assertSame( 'posts', $settings['show_on_front'] );
        self::assertSame( 0, $settings['page_on_front'] );
        self::assertSame( 0, $settings['page_for_posts'] );
        self::assertSame( '/%postname%/', $settings['permalink_structure'] );
        self::assertSame( 'Test Blueprint', $settings['blogdescription'] );
        self::assertSame( 1, $settings['blog_public'] );
        self::assertSame( 1200, $settings['thumbnail_size_w'] );
        self::assertSame( 628, $settings['thumbnail_size_h'] );
        self::assertSame( 768, $settings['medium_size_w'] );
        self::assertSame( 0, $settings['medium_size_h'] );
        self::assertSame( 1920, $settings['large_size_w'] );
        self::assertSame( 0, $settings['large_size_h'] );
        self::assertSame( 1, $settings['uploads_use_yearmonth_folders'] );
    }

    public function testGetRolesReturnsEmptyByDefault(): void {
        self::assertSame( [], $this->blueprint->getRoles() );
    }

    public function testGetUsersReturnsEmptyByDefault(): void {
        self::assertSame( [], $this->blueprint->getUsers() );
    }

    public function testGetPostInstallTasksReturnsEmptyByDefault(): void {
        self::assertSame( [], $this->blueprint->getPostInstallTasks() );
    }

    public function testGetDemoContentReturnsEmptyByDefault(): void {
        self::assertSame( [], $this->blueprint->getDemoContent() );
    }

    public function testGetPagesReturnsOverriddenValue(): void {
        self::assertCount( 2, $this->blueprint->getPages() );
        self::assertSame( 'home', $this->blueprint->getPages()[0]['slug'] );
    }

    public function testGetPluginsReturnsOverriddenValue(): void {
        self::assertCount( 1, $this->blueprint->getPlugins() );
        self::assertSame( 'akismet', $this->blueprint->getPlugins()[0]['slug'] );
    }

    public function testToArrayContainsAllExpectedKeys(): void {
        $array = $this->blueprint->toArray();

        $expectedKeys = [
            'slug', 'label', 'description', 'memory_limit', 'pages',
            'post_types', 'taxonomies', 'acf_field_groups', 'plugins',
            'theme', 'menus', 'widgets', 'settings', 'roles',
            'users', 'post_install_tasks', 'demo_content',
        ];

        foreach ( $expectedKeys as $key ) {
            self::assertArrayHasKey( $key, $array, "Missing key: $key" );
        }

        self::assertSame( 'test', $array['slug'] );
        self::assertSame( 'Test Blueprint', $array['label'] );
        self::assertSame( '128M', $array['memory_limit'] );
        self::assertCount( 2, $array['pages'] );
        self::assertCount( 1, $array['plugins'] );
        self::assertArrayHasKey( 'slug', $array['theme'] );
    }

    public function testToArraySettingsIncludeBlogDescriptionFromLabel(): void {
        $array = $this->blueprint->toArray();
        self::assertSame( 'Test Blueprint', $array['settings']['blogdescription'] );
    }

    public function testConstructorWithEmptyDescription(): void {
        $bp = new TestableBlueprint( 'empty', 'Empty', '' );
        self::assertSame( '', $bp->getDescription() );
    }
}
