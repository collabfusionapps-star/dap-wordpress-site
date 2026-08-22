<?php
declare(strict_types=1);

namespace Tests\Automation\Blueprint;

use AgencyAutomation\Automation\Blueprint\Types\CorporateBlueprint;
use PHPUnit\Framework\TestCase;

/**
 * @covers \AgencyAutomation\Automation\Blueprint\Types\CorporateBlueprint
 */
class CorporateBlueprintTest extends TestCase {

    private CorporateBlueprint $blueprint;

    protected function setUp(): void {
        $this->blueprint = new CorporateBlueprint();
    }

    public function testGetSlug(): void {
        self::assertSame( 'corporate', $this->blueprint->getSlug() );
    }

    public function testGetLabel(): void {
        self::assertSame( 'Corporate Website', $this->blueprint->getLabel() );
    }

    public function testGetMemoryLimit(): void {
        self::assertSame( '256M', $this->blueprint->getMemoryLimit() );
    }

    public function testGetPagesReturnsExpectedCount(): void {
        self::assertCount( 12, $this->blueprint->getPages() );
    }

    public function testGetPagesContainExpectedSlugs(): void {
        $slugs = array_column( $this->blueprint->getPages(), 'slug' );
        self::assertContains( 'home', $slugs );
        self::assertContains( 'about', $slugs );
        self::assertContains( 'services', $slugs );
        self::assertContains( 'portfolio', $slugs );
        self::assertContains( 'team', $slugs );
        self::assertContains( 'testimonials', $slugs );
        self::assertContains( 'careers', $slugs );
        self::assertContains( 'blog', $slugs );
        self::assertContains( 'contact', $slugs );
        self::assertContains( 'faq', $slugs );
        self::assertContains( 'privacy', $slugs );
        self::assertContains( 'terms', $slugs );
    }

    public function testGetPostTypesReturnsFourTypes(): void {
        $postTypes = $this->blueprint->getPostTypes();
        self::assertCount( 4, $postTypes );

        $slugs = array_column( $postTypes, 'slug' );
        self::assertContains( 'service', $slugs );
        self::assertContains( 'portfolio', $slugs );
        self::assertContains( 'team_member', $slugs );
        self::assertContains( 'testimonial', $slugs );
    }

    public function testGetPostTypesHaveCorrectVisibility(): void {
        $postTypes = $this->blueprint->getPostTypes();
        $bySlug = [];
        foreach ( $postTypes as $pt ) {
            $bySlug[ $pt['slug'] ] = $pt;
        }

        self::assertTrue( $bySlug['service']['public'] );
        self::assertFalse( $bySlug['service']['has_archive'] );
        self::assertSame( 'dashicons-admin-generic', $bySlug['service']['menu_icon'] );

        self::assertTrue( $bySlug['portfolio']['public'] );
        self::assertFalse( $bySlug['portfolio']['has_archive'] );

        self::assertTrue( $bySlug['team_member']['public'] );
        self::assertFalse( $bySlug['team_member']['has_archive'] );

        self::assertFalse( $bySlug['testimonial']['public'] );
        self::assertFalse( $bySlug['testimonial']['has_archive'] );
    }

    public function testGetTaxonomiesReturnsTwoTypes(): void {
        $taxonomies = $this->blueprint->getTaxonomies();
        self::assertCount( 2, $taxonomies );

        self::assertSame( 'service_category', $taxonomies[0]['slug'] );
        self::assertTrue( $taxonomies[0]['hierarchical'] );
        self::assertSame( [ 'service' ], $taxonomies[0]['post_types'] );

        self::assertSame( 'portfolio_category', $taxonomies[1]['slug'] );
        self::assertTrue( $taxonomies[1]['hierarchical'] );
        self::assertSame( [ 'portfolio' ], $taxonomies[1]['post_types'] );
    }

    public function testGetAcfFieldGroupsReturnsExpectedGroups(): void {
        $groups = $this->blueprint->getAcfFieldGroups();
        self::assertCount( 5, $groups );

        $keys = array_column( $groups, 'key' );
        self::assertContains( 'group_corporate_team', $keys );
        self::assertContains( 'group_corporate_service', $keys );
        self::assertContains( 'group_corporate_portfolio', $keys );
        self::assertContains( 'group_corporate_testimonial', $keys );
        self::assertContains( 'group_corporate_home_hero', $keys );
    }

    public function testGetPluginsReturnsTwoPlugins(): void {
        $plugins = $this->blueprint->getPlugins();
        self::assertCount( 2, $plugins );

        $slugs = array_column( $plugins, 'slug' );
        self::assertContains( 'contact-form-7', $slugs );
        self::assertContains( 'flamingo', $slugs );

        foreach ( $plugins as $plugin ) {
            self::assertTrue( $plugin['activate'] );
        }
    }

    public function testGetMenusReturnsThreeMenus(): void {
        $menus = $this->blueprint->getMenus();
        self::assertCount( 3, $menus );

        self::assertSame( 'Primary Menu', $menus[0]['name'] );
        self::assertSame( 'primary', $menus[0]['location'] );
        self::assertCount( 6, $menus[0]['items'] );

        self::assertSame( 'Footer Services', $menus[1]['name'] );
        self::assertSame( 'footer', $menus[1]['location'] );

        self::assertSame( 'Footer Legal', $menus[2]['name'] );
        self::assertSame( 'footer-legal', $menus[2]['location'] );
    }

    public function testGetSettingsOverridesDefaults(): void {
        $settings = $this->blueprint->getSettings();

        self::assertSame( 'page', $settings['show_on_front'] );
        self::assertSame( 'home', $settings['page_on_front'] );
        self::assertSame( 'blog', $settings['page_for_posts'] );
    }

    public function testGetRolesReturnsEmpty(): void {
        self::assertSame( [], $this->blueprint->getRoles() );
    }

    public function testGetUsersReturnsEmpty(): void {
        self::assertSame( [], $this->blueprint->getUsers() );
    }

    public function testGetDemoContentReturnsExpectedStructure(): void {
        $demo = $this->blueprint->getDemoContent();

        self::assertSame( 6, $demo['team_members'] );
        self::assertSame( 8, $demo['services'] );
        self::assertSame( 10, $demo['portfolio'] );
        self::assertSame( 6, $demo['testimonials'] );
        self::assertSame( 12, $demo['blog_posts'] );
    }

    public function testGetPostInstallTasksReturnsFiveTasks(): void {
        $tasks = $this->blueprint->getPostInstallTasks();
        self::assertCount( 5, $tasks );

        $priorities = array_column( $tasks, 'priority' );
        self::assertSame( [ 10, 20, 30, 40, 50 ], $priorities );
    }

    public function testGetWidgetsReturnsTwoAreas(): void {
        $widgets = $this->blueprint->getWidgets();
        self::assertArrayHasKey( 'sidebar-1', $widgets );
        self::assertArrayHasKey( 'footer-1', $widgets );
    }

    public function testToArrayProducesValidArray(): void {
        $array = $this->blueprint->toArray();

        self::assertSame( 'corporate', $array['slug'] );
        self::assertCount( 12, $array['pages'] );
        self::assertCount( 4, $array['post_types'] );
        self::assertCount( 2, $array['taxonomies'] );
        self::assertCount( 5, $array['acf_field_groups'] );
        self::assertCount( 2, $array['plugins'] );
        self::assertCount( 3, $array['menus'] );
    }
}
