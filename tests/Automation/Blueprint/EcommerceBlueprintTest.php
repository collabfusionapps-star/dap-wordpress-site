<?php
declare(strict_types=1);

namespace Tests\Automation\Blueprint;

use AgencyAutomation\Automation\Blueprint\Types\EcommerceBlueprint;
use PHPUnit\Framework\TestCase;

/**
 * @covers \AgencyAutomation\Automation\Blueprint\Types\EcommerceBlueprint
 */
class EcommerceBlueprintTest extends TestCase {

    private EcommerceBlueprint $blueprint;

    protected function setUp(): void {
        $this->blueprint = new EcommerceBlueprint();
    }

    public function testGetSlug(): void {
        self::assertSame( 'ecommerce', $this->blueprint->getSlug() );
    }

    public function testGetLabel(): void {
        self::assertSame( 'E-Commerce Store', $this->blueprint->getLabel() );
    }

    public function testGetMemoryLimit(): void {
        self::assertSame( '512M', $this->blueprint->getMemoryLimit() );
    }

    public function testGetPagesReturnsExpectedPages(): void {
        $pages = $this->blueprint->getPages();
        self::assertCount( 11, $pages );

        $slugs = array_column( $pages, 'slug' );
        self::assertContains( 'home', $slugs );
        self::assertContains( 'shop', $slugs );
        self::assertContains( 'cart', $slugs );
        self::assertContains( 'checkout', $slugs );
        self::assertContains( 'my-account', $slugs );
        self::assertContains( 'about', $slugs );
        self::assertContains( 'contact', $slugs );
        self::assertContains( 'faq', $slugs );
        self::assertContains( 'terms', $slugs );
        self::assertContains( 'privacy', $slugs );
        self::assertContains( 'shipping', $slugs );
    }

    public function testCartPageHasShortcodeContent(): void {
        $pages = $this->blueprint->getPages();
        $cart = array_values( array_filter( $pages, fn( $p ) => $p['slug'] === 'cart' ) )[0];

        self::assertSame( '[woocommerce_cart]', $cart['content'] );
    }

    public function testCheckoutPageHasShortcodeContent(): void {
        $pages = $this->blueprint->getPages();
        $checkout = array_values( array_filter( $pages, fn( $p ) => $p['slug'] === 'checkout' ) )[0];

        self::assertSame( '[woocommerce_checkout]', $checkout['content'] );
    }

    public function testGetPostTypesReturnsProductType(): void {
        $postTypes = $this->blueprint->getPostTypes();
        self::assertCount( 1, $postTypes );

        $product = $postTypes[0];
        self::assertSame( 'product', $product['slug'] );
        self::assertSame( 'Product', $product['singular'] );
        self::assertSame( 'Products', $product['plural'] );
        self::assertTrue( $product['public'] );
        self::assertTrue( $product['has_archive'] );
        self::assertSame( 'dashicons-cart', $product['menu_icon'] );
    }

    public function testGetTaxonomiesReturnsProductCategoryAndTag(): void {
        $taxonomies = $this->blueprint->getTaxonomies();
        self::assertCount( 2, $taxonomies );

        self::assertSame( 'product_cat', $taxonomies[0]['slug'] );
        self::assertTrue( $taxonomies[0]['hierarchical'] );
        self::assertSame( [ 'product' ], $taxonomies[0]['post_types'] );

        self::assertSame( 'product_tag', $taxonomies[1]['slug'] );
        self::assertFalse( $taxonomies[1]['hierarchical'] );
    }

    public function testGetAcfFieldGroupsReturnsTwoGroups(): void {
        $groups = $this->blueprint->getAcfFieldGroups();
        self::assertCount( 2, $groups );

        self::assertSame( 'group_ecommerce_product_details', $groups[0]['key'] );
        self::assertSame( 'group_ecommerce_hero', $groups[1]['key'] );
    }

    public function testGetPluginsReturnsFivePlugins(): void {
        $plugins = $this->blueprint->getPlugins();
        self::assertCount( 5, $plugins );

        $slugs = array_column( $plugins, 'slug' );
        self::assertContains( 'woocommerce', $slugs );
        self::assertContains( 'yith-woocommerce-wishlist', $slugs );
        self::assertContains( 'woocommerce-gateway-stripe', $slugs );
        self::assertContains( 'woocommerce-shipping', $slugs );
        self::assertContains( 'klarna-payments-for-woocommerce', $slugs );
    }

    public function testSomePluginsNotActivated(): void {
        $plugins = $this->blueprint->getPlugins();
        $klarna = array_values( array_filter( $plugins, fn( $p ) => $p['slug'] === 'klarna-payments-for-woocommerce' ) )[0];

        self::assertFalse( $klarna['activate'] );
    }

    public function testGetMenusReturnsThreeMenus(): void {
        $menus = $this->blueprint->getMenus();
        self::assertCount( 3, $menus );

        self::assertSame( 'Primary Menu', $menus[0]['name'] );
        self::assertSame( 'primary', $menus[0]['location'] );
        self::assertCount( 5, $menus[0]['items'] );

        self::assertSame( 'Footer Menu', $menus[1]['name'] );
        self::assertSame( 'my-account', $menus[2]['location'] );
    }

    public function testGetSettingsContainsWooCommerceConfig(): void {
        $settings = $this->blueprint->getSettings();

        self::assertSame( 'page', $settings['show_on_front'] );
        self::assertSame( 'home', $settings['page_on_front'] );
        self::assertSame( 'shop', $settings['woocommerce_shop_page_id'] );
        self::assertSame( 'cart', $settings['woocommerce_cart_page_id'] );
        self::assertSame( 'checkout', $settings['woocommerce_checkout_page_id'] );
        self::assertSame( 'my-account', $settings['woocommerce_myaccount_page_id'] );
        self::assertSame( 'USD', $settings['woocommerce_currency'] );
        self::assertSame( 'left', $settings['woocommerce_currency_pos'] );
        self::assertSame( ',', $settings['woocommerce_price_thousand_sep'] );
        self::assertSame( '.', $settings['woocommerce_price_decimal_sep'] );
        self::assertSame( 2, $settings['woocommerce_price_num_decimals'] );
    }

    public function testGetRolesReturnsShopManager(): void {
        $roles = $this->blueprint->getRoles();
        self::assertCount( 1, $roles );

        self::assertSame( 'shop_manager', $roles[0]['role'] );
        self::assertSame( 'Shop Manager', $roles[0]['name'] );
        self::assertTrue( $roles[0]['capabilities']['manage_woocommerce'] );
    }

    public function testGetUsersReturnsShopManagerUser(): void {
        $users = $this->blueprint->getUsers();
        self::assertCount( 1, $users );

        self::assertSame( 'shopmanager', $users[0]['username'] );
        self::assertSame( 'shop@example.com', $users[0]['email'] );
        self::assertSame( 'shop_manager', $users[0]['role'] );
        self::assertNull( $users[0]['password'] );
    }

    public function testGetDemoContentReturnsProductStructure(): void {
        $demo = $this->blueprint->getDemoContent();

        self::assertArrayHasKey( 'products', $demo );
        self::assertSame( 12, $demo['products']['count'] );
        self::assertContains( 'Electronics', $demo['products']['categories'] );
        self::assertContains( 'Clothing', $demo['products']['categories'] );
        self::assertTrue( $demo['products']['variations'] );

        self::assertSame( 3, $demo['reviews']['count_per_product'] );
    }

    public function testGetPostInstallTasksReturnsFourTasks(): void {
        $tasks = $this->blueprint->getPostInstallTasks();
        self::assertCount( 4, $tasks );

        $taskNames = array_column( array_column( $tasks, 'args' ), 'task' );
        self::assertContains( 'woocommerce_setup_pages', $taskNames );
        self::assertContains( 'woocommerce_setup_tax_rates', $taskNames );
        self::assertContains( 'woocommerce_setup_shipping_zones', $taskNames );
        self::assertContains( 'generate_demo_products', $taskNames );
    }

    public function testGetWidgetsReturnsShopSidebar(): void {
        $widgets = $this->blueprint->getWidgets();
        self::assertArrayHasKey( 'sidebar-shop', $widgets );
        self::assertCount( 3, $widgets['sidebar-shop'] );
    }

    public function testToArrayProducesValidArray(): void {
        $array = $this->blueprint->toArray();

        self::assertSame( 'ecommerce', $array['slug'] );
        self::assertSame( '512M', $array['memory_limit'] );
        self::assertCount( 11, $array['pages'] );
        self::assertCount( 1, $array['post_types'] );
        self::assertCount( 2, $array['taxonomies'] );
        self::assertCount( 2, $array['acf_field_groups'] );
        self::assertCount( 5, $array['plugins'] );
        self::assertCount( 3, $array['menus'] );
    }
}
