<?php
declare(strict_types=1);

namespace Tests\Automation\Blueprint;

use AgencyAutomation\Automation\Blueprint\Types\LandingBlueprint;
use PHPUnit\Framework\TestCase;

/**
 * @covers \AgencyAutomation\Automation\Blueprint\Types\LandingBlueprint
 */
class LandingBlueprintTest extends TestCase {

    private LandingBlueprint $blueprint;

    protected function setUp(): void {
        $this->blueprint = new LandingBlueprint();
    }

    public function testGetSlug(): void {
        self::assertSame( 'landing', $this->blueprint->getSlug() );
    }

    public function testGetLabel(): void {
        self::assertSame( 'Landing Page', $this->blueprint->getLabel() );
    }

    public function testGetMemoryLimit(): void {
        self::assertSame( '256M', $this->blueprint->getMemoryLimit() );
    }

    public function testGetPagesReturnsThreePages(): void {
        $pages = $this->blueprint->getPages();
        self::assertCount( 3, $pages );

        $slugs = array_column( $pages, 'slug' );
        self::assertContains( 'home', $slugs );
        self::assertContains( 'thank-you', $slugs );
        self::assertContains( 'privacy', $slugs );
    }

    public function testHomePageHasCorrectTemplate(): void {
        $pages = $this->blueprint->getPages();
        $home = $pages[0];

        self::assertSame( 'home', $home['slug'] );
        self::assertSame( 'Home', $home['title'] );
        self::assertSame( 'landing-hero', $home['content'] );
        self::assertSame( 'front-page', $home['template'] );
        self::assertSame( 1, $home['menu_order'] );
    }

    public function testThankYouPageHasNoTemplate(): void {
        $pages = $this->blueprint->getPages();
        $thankYou = array_values( array_filter( $pages, fn( $p ) => $p['slug'] === 'thank-you' ) )[0];

        self::assertSame( 'Thank You', $thankYou['title'] );
        self::assertSame( 'thank-you-message', $thankYou['content'] );
    }

    public function testGetPostTypesReturnsEmpty(): void {
        self::assertSame( [], $this->blueprint->getPostTypes() );
    }

    public function testGetTaxonomiesReturnsEmpty(): void {
        self::assertSame( [], $this->blueprint->getTaxonomies() );
    }

    public function testGetAcfFieldGroupsReturnsExpectedGroups(): void {
        $groups = $this->blueprint->getAcfFieldGroups();
        self::assertCount( 5, $groups );

        $keys = array_column( $groups, 'key' );
        self::assertContains( 'group_landing_hero', $keys );
        self::assertContains( 'group_landing_features', $keys );
        self::assertContains( 'group_landing_testimonials', $keys );
        self::assertContains( 'group_landing_cta', $keys );
        self::assertContains( 'group_landing_footer', $keys );
    }

    public function testHeroSectionHasRequiredFields(): void {
        $groups = $this->blueprint->getAcfFieldGroups();
        $hero = array_values( array_filter( $groups, fn( $g ) => $g['key'] === 'group_landing_hero' ) )[0];

        $fieldNames = array_column( $hero['fields'], 'name' );
        self::assertContains( 'hero_heading', $fieldNames );
        self::assertContains( 'hero_subheading', $fieldNames );
        self::assertContains( 'cta_text', $fieldNames );
        self::assertContains( 'cta_url', $fieldNames );
        self::assertContains( 'hero_media', $fieldNames );
        self::assertContains( 'hero_video_url', $fieldNames );
    }

    public function testGetPluginsReturnsThreePlugins(): void {
        $plugins = $this->blueprint->getPlugins();
        self::assertCount( 3, $plugins );

        $slugs = array_column( $plugins, 'slug' );
        self::assertContains( 'contact-form-7', $slugs );
        self::assertContains( 'flamingo', $slugs );
        self::assertContains( 'mailchimp-for-wp', $slugs );
    }

    public function testGetMenusReturnsSingleMenu(): void {
        $menus = $this->blueprint->getMenus();
        self::assertCount( 1, $menus );

        self::assertSame( 'Landing Menu', $menus[0]['name'] );
        self::assertSame( 'primary', $menus[0]['location'] );
        self::assertCount( 5, $menus[0]['items'] );
    }

    public function testGetMenusUsesCustomTypeItems(): void {
        $menus = $this->blueprint->getMenus();
        $items = $menus[0]['items'];

        foreach ( $items as $item ) {
            self::assertSame( 'custom', $item['type'] );
        }
    }

    public function testGetSettingsOverridesDefaults(): void {
        $settings = $this->blueprint->getSettings();

        self::assertSame( 'page', $settings['show_on_front'] );
        self::assertSame( 'home', $settings['page_on_front'] );
        self::assertSame( '', $settings['blogdescription'] );
    }

    public function testGetRolesReturnsEmpty(): void {
        self::assertSame( [], $this->blueprint->getRoles() );
    }

    public function testGetUsersReturnsEmpty(): void {
        self::assertSame( [], $this->blueprint->getUsers() );
    }

    public function testGetDemoContentReturnsFeaturesAndTestimonials(): void {
        $demo = $this->blueprint->getDemoContent();

        self::assertSame( 6, $demo['features'] );
        self::assertSame( 3, $demo['testimonials'] );
    }

    public function testGetPostInstallTasksReturnsTwoTasks(): void {
        $tasks = $this->blueprint->getPostInstallTasks();
        self::assertCount( 2, $tasks );

        $priorities = array_column( $tasks, 'priority' );
        self::assertSame( [ 10, 20 ], $priorities );

        $taskNames = array_column( array_column( $tasks, 'args' ), 'task' );
        self::assertContains( 'create_contact_form', $taskNames );
        self::assertContains( 'generate_demo_features', $taskNames );
    }

    public function testGetWidgetsReturnsEmpty(): void {
        self::assertSame( [], $this->blueprint->getWidgets() );
    }

    public function testToArrayProducesValidArray(): void {
        $array = $this->blueprint->toArray();

        self::assertSame( 'landing', $array['slug'] );
        self::assertSame( '256M', $array['memory_limit'] );
        self::assertCount( 3, $array['pages'] );
        self::assertCount( 0, $array['post_types'] );
        self::assertCount( 0, $array['taxonomies'] );
        self::assertCount( 5, $array['acf_field_groups'] );
        self::assertCount( 3, $array['plugins'] );
        self::assertCount( 1, $array['menus'] );
        self::assertCount( 0, $array['roles'] );
        self::assertCount( 0, $array['users'] );
        self::assertCount( 2, $array['post_install_tasks'] );
        self::assertArrayHasKey( 'demo_content', $array );
    }
}
