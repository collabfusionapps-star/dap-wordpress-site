<?php
declare(strict_types=1);

namespace Tests\Automation\Blueprint;

use AgencyAutomation\Automation\Blueprint\Types\MembershipBlueprint;
use PHPUnit\Framework\TestCase;

/**
 * @covers \AgencyAutomation\Automation\Blueprint\Types\MembershipBlueprint
 */
class MembershipBlueprintTest extends TestCase {

    private MembershipBlueprint $blueprint;

    protected function setUp(): void {
        $this->blueprint = new MembershipBlueprint();
    }

    public function testGetSlug(): void {
        self::assertSame( 'membership', $this->blueprint->getSlug() );
    }

    public function testGetLabel(): void {
        self::assertSame( 'Membership Site', $this->blueprint->getLabel() );
    }

    public function testGetMemoryLimit(): void {
        self::assertSame( '512M', $this->blueprint->getMemoryLimit() );
    }

    public function testGetPagesReturnsExpectedPages(): void {
        $pages = $this->blueprint->getPages();
        self::assertCount( 13, $pages );

        $slugs = array_column( $pages, 'slug' );
        self::assertContains( 'home', $slugs );
        self::assertContains( 'pricing', $slugs );
        self::assertContains( 'members', $slugs );
        self::assertContains( 'my-account', $slugs );
        self::assertContains( 'register', $slugs );
        self::assertContains( 'login', $slugs );
        self::assertContains( 'lost-password', $slugs );
        self::assertContains( 'library', $slugs );
        self::assertContains( 'about', $slugs );
        self::assertContains( 'blog', $slugs );
        self::assertContains( 'contact', $slugs );
        self::assertContains( 'terms', $slugs );
        self::assertContains( 'privacy', $slugs );
    }

    public function testMembersPageHasMemberDashboardShortcode(): void {
        $pages = $this->blueprint->getPages();
        $members = array_values( array_filter( $pages, fn( $p ) => $p['slug'] === 'members' ) )[0];

        self::assertSame( '[member_dashboard]', $members['content'] );
    }

    public function testGetPostTypesReturnsTwoTypes(): void {
        $postTypes = $this->blueprint->getPostTypes();
        self::assertCount( 2, $postTypes );

        self::assertSame( 'member_resource', $postTypes[0]['slug'] );
        self::assertSame( 'Member Resource', $postTypes[0]['singular'] );
        self::assertTrue( $postTypes[0]['public'] );
        self::assertSame( 'dashicons-lock', $postTypes[0]['menu_icon'] );

        self::assertSame( 'membership_level', $postTypes[1]['slug'] );
        self::assertFalse( $postTypes[1]['public'] );
        self::assertSame( 'dashicons-awards', $postTypes[1]['menu_icon'] );
    }

    public function testGetTaxonomiesReturnsThreeTypes(): void {
        $taxonomies = $this->blueprint->getTaxonomies();
        self::assertCount( 3, $taxonomies );

        $slugs = array_column( $taxonomies, 'slug' );
        self::assertContains( 'resource_category', $slugs );
        self::assertContains( 'resource_tag', $slugs );
        self::assertContains( 'level_requirement', $slugs );
    }

    public function testGetAcfFieldGroupsReturnsThreeGroups(): void {
        $groups = $this->blueprint->getAcfFieldGroups();
        self::assertCount( 3, $groups );

        $keys = array_column( $groups, 'key' );
        self::assertContains( 'group_membership_level', $keys );
        self::assertContains( 'group_membership_resource', $keys );
        self::assertContains( 'group_membership_home', $keys );
    }

    public function testGetPluginsReturnsFivePlugins(): void {
        $plugins = $this->blueprint->getPlugins();
        self::assertCount( 5, $plugins );

        $slugs = array_column( $plugins, 'slug' );
        self::assertContains( 'paid-memberships-pro', $slugs );
        self::assertContains( 'pmpro-email-templates', $slugs );
        self::assertContains( 'pmpro-roles', $slugs );
        self::assertContains( 'woocommerce-payments', $slugs );
        self::assertContains( 'contact-form-7', $slugs );
    }

    public function testGetMenusReturnsThreeMenus(): void {
        $menus = $this->blueprint->getMenus();
        self::assertCount( 3, $menus );

        self::assertSame( 'Primary Menu', $menus[0]['name'] );
        self::assertSame( 'Member Menu', $menus[1]['name'] );
        self::assertSame( 'Footer Menu', $menus[2]['name'] );
    }

    public function testGetSettingsContainsMembershipConfig(): void {
        $settings = $this->blueprint->getSettings();

        self::assertSame( 'page', $settings['show_on_front'] );
        self::assertSame( 'home', $settings['page_on_front'] );
        self::assertSame( 'blog', $settings['page_for_posts'] );
        self::assertSame( 1, $settings['users_can_register'] );
        self::assertSame( 'subscriber', $settings['default_role'] );
        self::assertSame( 1, $settings['pmpro_ready'] );
    }

    public function testGetRolesReturnsTwoRoles(): void {
        $roles = $this->blueprint->getRoles();
        self::assertCount( 2, $roles );

        self::assertSame( 'member', $roles[0]['role'] );
        self::assertSame( 'Member', $roles[0]['name'] );
        self::assertTrue( $roles[0]['capabilities']['read'] );

        self::assertSame( 'premium_member', $roles[1]['role'] );
        self::assertTrue( $roles[1]['capabilities']['pmpro_downloads'] );
    }

    public function testGetUsersReturnsSingleUser(): void {
        $users = $this->blueprint->getUsers();
        self::assertCount( 1, $users );

        self::assertSame( 'member1', $users[0]['username'] );
        self::assertSame( 'member@example.com', $users[0]['email'] );
        self::assertSame( 'member', $users[0]['role'] );
    }

    public function testGetDemoContentReturnsLevelsAndResources(): void {
        $demo = $this->blueprint->getDemoContent();

        self::assertCount( 3, $demo['levels'] );
        self::assertSame( 'Basic', $demo['levels'][0]['name'] );
        self::assertSame( 9.99, $demo['levels'][0]['price'] );
        self::assertContains( 'Access to basic resources', $demo['levels'][0]['features'] );

        self::assertSame( 15, $demo['resources'] );
        self::assertContains( 'Guides', $demo['resource_cats'] );
        self::assertContains( 'Templates', $demo['resource_cats'] );
        self::assertSame( 10, $demo['blog_posts'] );
    }

    public function testGetPostInstallTasksReturnsFiveTasks(): void {
        $tasks = $this->blueprint->getPostInstallTasks();
        self::assertCount( 5, $tasks );

        $priorities = array_column( $tasks, 'priority' );
        self::assertSame( [ 10, 20, 30, 40, 50 ], $priorities );
    }

    public function testGetWidgetsReturnsSidebarWithTwoWidgets(): void {
        $widgets = $this->blueprint->getWidgets();
        self::assertArrayHasKey( 'sidebar-1', $widgets );
        self::assertCount( 2, $widgets['sidebar-1'] );

        $widgetTypes = array_column( $widgets['sidebar-1'], 'widget' );
        self::assertContains( 'recent-posts', $widgetTypes );
        self::assertContains( 'custom_html', $widgetTypes );
    }

    public function testToArrayProducesValidArray(): void {
        $array = $this->blueprint->toArray();

        self::assertSame( 'membership', $array['slug'] );
        self::assertSame( '512M', $array['memory_limit'] );
        self::assertCount( 13, $array['pages'] );
        self::assertCount( 2, $array['post_types'] );
        self::assertCount( 3, $array['taxonomies'] );
        self::assertCount( 3, $array['acf_field_groups'] );
        self::assertCount( 5, $array['plugins'] );
        self::assertCount( 3, $array['menus'] );
        self::assertCount( 2, $array['roles'] );
        self::assertCount( 1, $array['users'] );
        self::assertCount( 5, $array['post_install_tasks'] );
    }
}
