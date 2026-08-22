<?php
declare(strict_types=1);

namespace Tests\Automation\Blueprint;

use AgencyAutomation\Automation\Blueprint\Types\BlogBlueprint;
use PHPUnit\Framework\TestCase;

/**
 * @covers \AgencyAutomation\Automation\Blueprint\Types\BlogBlueprint
 */
class BlogBlueprintTest extends TestCase {

    private BlogBlueprint $blueprint;

    protected function setUp(): void {
        $this->blueprint = new BlogBlueprint();
    }

    public function testGetSlug(): void {
        self::assertSame( 'blog', $this->blueprint->getSlug() );
    }

    public function testGetLabel(): void {
        self::assertSame( 'Blog / Content Site', $this->blueprint->getLabel() );
    }

    public function testGetDescription(): void {
        self::assertNotEmpty( $this->blueprint->getDescription() );
    }

    public function testGetMemoryLimit(): void {
        self::assertSame( '256M', $this->blueprint->getMemoryLimit() );
    }

    public function testGetPagesReturnsExpectedPages(): void {
        $pages = $this->blueprint->getPages();
        self::assertCount( 8, $pages );

        $slugs = array_column( $pages, 'slug' );
        self::assertContains( 'home', $slugs );
        self::assertContains( 'about', $slugs );
        self::assertContains( 'blog', $slugs );
        self::assertContains( 'categories', $slugs );
        self::assertContains( 'newsletter', $slugs );
        self::assertContains( 'contact', $slugs );
        self::assertContains( 'privacy', $slugs );
        self::assertContains( 'advertise', $slugs );
    }

    public function testHomePageHasCorrectMetadata(): void {
        $pages = $this->blueprint->getPages();
        $home = $pages[0];

        self::assertSame( 'home', $home['slug'] );
        self::assertSame( 'Home', $home['title'] );
        self::assertSame( 'welcome-hero', $home['content'] );
        self::assertSame( 'front-page', $home['template'] );
        self::assertSame( 1, $home['menu_order'] );
    }

    public function testContactPageHasTemplateMeta(): void {
        $pages = $this->blueprint->getPages();
        $contact = array_values( array_filter( $pages, fn( $p ) => $p['slug'] === 'contact' ) )[0];

        self::assertArrayHasKey( 'meta', $contact );
        self::assertArrayHasKey( '_wp_page_template', $contact['meta'] );
        self::assertSame( 'template-contact.php', $contact['meta']['_wp_page_template'] );
    }

    public function testGetPostTypesReturnsBlogPostType(): void {
        $postTypes = $this->blueprint->getPostTypes();
        self::assertCount( 1, $postTypes );

        $post = $postTypes[0];
        self::assertSame( 'post', $post['slug'] );
        self::assertSame( 'Article', $post['singular'] );
        self::assertSame( 'Articles', $post['plural'] );
        self::assertTrue( $post['public'] );
        self::assertTrue( $post['has_archive'] );
        self::assertContains( 'title', $post['supports'] );
        self::assertContains( 'editor', $post['supports'] );
        self::assertContains( 'thumbnail', $post['supports'] );
        self::assertContains( 'excerpt', $post['supports'] );
        self::assertContains( 'author', $post['supports'] );
        self::assertContains( 'comments', $post['supports'] );
        self::assertContains( 'custom-fields', $post['supports'] );
    }

    public function testGetTaxonomiesReturnsCategoryAndPostTag(): void {
        $taxonomies = $this->blueprint->getTaxonomies();
        self::assertCount( 2, $taxonomies );

        self::assertSame( 'category', $taxonomies[0]['slug'] );
        self::assertTrue( $taxonomies[0]['hierarchical'] );
        self::assertSame( [ 'post' ], $taxonomies[0]['post_types'] );

        self::assertSame( 'post_tag', $taxonomies[1]['slug'] );
        self::assertFalse( $taxonomies[1]['hierarchical'] );
    }

    public function testGetAcfFieldGroupsReturnsExpectedGroups(): void {
        $groups = $this->blueprint->getAcfFieldGroups();
        self::assertCount( 2, $groups );

        self::assertSame( 'group_blog_article', $groups[0]['key'] );
        self::assertSame( 'Article Settings', $groups[0]['title'] );
        self::assertSame( 'group_blog_hero', $groups[1]['key'] );
        self::assertSame( 'Homepage Hero', $groups[1]['title'] );
    }

    public function testGetAcfFieldGroupsContainExpectedFields(): void {
        $groups = $this->blueprint->getAcfFieldGroups();
        $articleFields = $groups[0]['fields'];

        $fieldNames = array_column( $articleFields, 'name' );
        self::assertContains( 'article_subtitle', $fieldNames );
        self::assertContains( 'read_time', $fieldNames );
        self::assertContains( 'article_series', $fieldNames );
        self::assertContains( 'featured_article', $fieldNames );
        self::assertContains( 'disable_ads', $fieldNames );
    }

    public function testGetPluginsReturnsExpectedPlugins(): void {
        $plugins = $this->blueprint->getPlugins();
        self::assertCount( 3, $plugins );

        $slugs = array_column( $plugins, 'slug' );
        self::assertContains( 'mailchimp-for-wp', $slugs );
        self::assertContains( 'disqus-comment-system', $slugs );
        self::assertContains( 'contact-form-7', $slugs );
    }

    public function testGetPluginsActivationStatus(): void {
        $plugins = $this->blueprint->getPlugins();

        $mc4wp = array_values( array_filter( $plugins, fn( $p ) => $p['slug'] === 'mailchimp-for-wp' ) )[0];
        self::assertTrue( $mc4wp['activate'] );

        $disqus = array_values( array_filter( $plugins, fn( $p ) => $p['slug'] === 'disqus-comment-system' ) )[0];
        self::assertFalse( $disqus['activate'] );
    }

    public function testGetMenusReturnsPrimaryAndFooter(): void {
        $menus = $this->blueprint->getMenus();
        self::assertCount( 2, $menus );

        self::assertSame( 'Primary Menu', $menus[0]['name'] );
        self::assertSame( 'primary', $menus[0]['location'] );
        self::assertCount( 6, $menus[0]['items'] );

        self::assertSame( 'Footer Menu', $menus[1]['name'] );
        self::assertSame( 'footer', $menus[1]['location'] );
        self::assertCount( 4, $menus[1]['items'] );
    }

    public function testGetMenusItemsReferenceExistingPages(): void {
        $pages = $this->blueprint->getPages();
        $pageSlugs = array_column( $pages, 'slug' );

        $menus = $this->blueprint->getMenus();
        foreach ( $menus as $menu ) {
            foreach ( $menu['items'] as $item ) {
                if ( 'page' === $item['type'] ) {
                    self::assertContains( $item['ref'], $pageSlugs, "Menu item references unknown page: {$item['ref']}" );
                }
            }
        }
    }

    public function testGetSettingsOverridesDefaults(): void {
        $settings = $this->blueprint->getSettings();

        self::assertSame( 'page', $settings['show_on_front'] );
        self::assertSame( 'home', $settings['page_on_front'] );
        self::assertSame( 'blog', $settings['page_for_posts'] );
        self::assertSame( 12, $settings['posts_per_page'] );
        self::assertSame( 20, $settings['posts_per_rss'] );
        self::assertSame( 1, $settings['rss_use_excerpt'] );
        self::assertSame( 'Insights and ideas on technology, design, and business.', $settings['blogdescription'] );
        self::assertSame( 'open', $settings['default_comment_status'] );
        self::assertSame( 50, $settings['comments_per_page'] );
        self::assertSame( 1, $settings['thread_comments'] );
        self::assertSame( 3, $settings['thread_comments_depth'] );
        self::assertSame( 1, $settings['require_name_email'] );
        self::assertSame( 1, $settings['show_avatars'] );
        self::assertSame( 'mystery', $settings['avatar_default'] );
    }

    public function testGetRolesReturnsExpectedRoles(): void {
        $roles = $this->blueprint->getRoles();
        self::assertCount( 2, $roles );

        self::assertSame( 'author', $roles[0]['role'] );
        self::assertSame( 'Author', $roles[0]['name'] );
        self::assertTrue( $roles[0]['capabilities']['read'] );
        self::assertTrue( $roles[0]['capabilities']['edit_posts'] );
        self::assertTrue( $roles[0]['capabilities']['publish_posts'] );

        self::assertSame( 'contributor', $roles[1]['role'] );
        self::assertFalse( $roles[1]['capabilities']['upload_files'] );
    }

    public function testGetUsersReturnsExpectedUsers(): void {
        $users = $this->blueprint->getUsers();
        self::assertCount( 2, $users );

        self::assertSame( 'editor', $users[0]['username'] );
        self::assertSame( 'editor@example.com', $users[0]['email'] );
        self::assertSame( 'editor', $users[0]['role'] );
        self::assertNull( $users[0]['password'] );

        self::assertSame( 'author1', $users[1]['username'] );
        self::assertSame( 'author@example.com', $users[1]['email'] );
    }

    public function testGetDemoContentReturnsExpectedStructure(): void {
        $demo = $this->blueprint->getDemoContent();

        self::assertSame( 20, $demo['blog_posts'] );
        self::assertContains( 'Technology', $demo['categories'] );
        self::assertContains( 'Design', $demo['categories'] );
        self::assertContains( 'Business', $demo['categories'] );
        self::assertTrue( $demo['comments'] );
    }

    public function testGetPostInstallTasksReturnsExpectedTasks(): void {
        $tasks = $this->blueprint->getPostInstallTasks();
        self::assertCount( 3, $tasks );

        $hooks = array_column( $tasks, 'hook' );
        self::assertContains( 'ai_after_site_generate', $hooks );

        $priorities = array_column( $tasks, 'priority' );
        self::assertSame( [ 10, 20, 30 ], $priorities );

        $taskNames = array_column( array_column( $tasks, 'args' ), 'task' );
        self::assertContains( 'create_categories', $taskNames );
        self::assertContains( 'generate_blog_posts', $taskNames );
        self::assertContains( 'setup_mailchimp', $taskNames );
    }

    public function testGetWidgetsReturnsSidebarWidgets(): void {
        $widgets = $this->blueprint->getWidgets();
        self::assertArrayHasKey( 'sidebar-1', $widgets );
        self::assertCount( 5, $widgets['sidebar-1'] );

        $widgetTypes = array_column( $widgets['sidebar-1'], 'widget' );
        self::assertContains( 'search', $widgetTypes );
        self::assertContains( 'recent-posts', $widgetTypes );
        self::assertContains( 'categories', $widgetTypes );
        self::assertContains( 'tag_cloud', $widgetTypes );
        self::assertContains( 'mailchimp', $widgetTypes );
    }

    public function testToArrayProducesValidArray(): void {
        $array = $this->blueprint->toArray();

        self::assertSame( 'blog', $array['slug'] );
        self::assertSame( '256M', $array['memory_limit'] );
        self::assertCount( 8, $array['pages'] );
        self::assertCount( 1, $array['post_types'] );
        self::assertCount( 2, $array['taxonomies'] );
        self::assertCount( 2, $array['acf_field_groups'] );
        self::assertCount( 3, $array['plugins'] );
        self::assertCount( 2, $array['menus'] );
        self::assertArrayHasKey( 'settings', $array );
        self::assertCount( 2, $array['roles'] );
        self::assertCount( 2, $array['users'] );
        self::assertCount( 3, $array['post_install_tasks'] );
        self::assertArrayHasKey( 'demo_content', $array );
        self::assertArrayHasKey( 'widgets', $array );
    }
}
