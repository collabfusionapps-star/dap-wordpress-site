<?php
/**
 * E-Commerce Blueprint
 *
 * Full WooCommerce-based e-commerce site blueprint with product catalog,
 * cart/checkout pages, category management, and all standard WC settings.
 *
 * @package AgencyAutomation\Automation\Blueprint\Types
 * @since   1.0.0
 */

declare(strict_types=1);

namespace AgencyAutomation\Automation\Blueprint\Types;

use AgencyAutomation\Automation\Blueprint\Blueprint;

/**
 * E-Commerce site blueprint.
 */
class EcommerceBlueprint extends Blueprint {

	/**
	 * Constructor.
	 */
	public function __construct() {
		parent::__construct(
			'ecommerce',
			'E-Commerce Store',
			'A full WooCommerce store with product catalog, cart, checkout, and account pages.'
		);
	}

	/**
	 * Get the memory limit.
	 *
	 * @return string
	 */
	public function getMemoryLimit(): string {
		return '512M';
	}

	/**
	 * Get the pages for this blueprint.
	 *
	 * @return array
	 */
	public function getPages(): array {
		return [
			[
				'slug'       => 'home',
				'title'      => 'Home',
				'template'   => 'front-page',
				'content'    => 'welcome-hero',
				'menu_order' => 1,
				'meta'       => [
					'_wp_page_template' => 'template-front.php',
				],
			],
			[
				'slug'       => 'shop',
				'title'      => 'Shop',
				'content'    => 'Your source for premium products. Browse our curated collection below.',
				'menu_order' => 2,
				'meta'       => [
					'_wp_page_template' => 'default',
				],
			],
			[
				'slug'       => 'cart',
				'title'      => 'Cart',
				'content'    => '[woocommerce_cart]',
				'menu_order' => 3,
			],
			[
				'slug'       => 'checkout',
				'title'      => 'Checkout',
				'content'    => '[woocommerce_checkout]',
				'menu_order' => 4,
			],
			[
				'slug'       => 'my-account',
				'title'      => 'My Account',
				'content'    => '[woocommerce_my_account]',
				'menu_order' => 5,
			],
			[
				'slug'       => 'about',
				'title'      => 'About Us',
				'content'    => 'about-company',
				'menu_order' => 6,
			],
			[
				'slug'       => 'contact',
				'title'      => 'Contact',
				'content'    => 'contact-form',
				'menu_order' => 7,
				'meta'       => [
					'_wp_page_template' => 'template-contact.php',
				],
			],
			[
				'slug'       => 'faq',
				'title'      => 'FAQ',
				'content'    => 'faq-content',
				'menu_order' => 8,
			],
			[
				'slug'       => 'terms',
				'title'      => 'Terms & Conditions',
				'content'    => 'terms-content',
				'menu_order' => 9,
			],
			[
				'slug'       => 'privacy',
				'title'      => 'Privacy Policy',
				'content'    => 'privacy-content',
				'menu_order' => 10,
			],
			[
				'slug'       => 'shipping',
				'title'      => 'Shipping & Returns',
				'content'    => 'shipping-policy',
				'menu_order' => 11,
			],
		];
	}

	/**
	 * Get custom post types.
	 *
	 * @return array
	 */
	public function getPostTypes(): array {
		return [
			[
				'slug'        => 'product',
				'singular'    => 'Product',
				'plural'      => 'Products',
				'supports'    => [ 'title', 'editor', 'thumbnail', 'excerpt', 'custom-fields', 'comments' ],
				'public'      => true,
				'has_archive' => true,
				'menu_icon'   => 'dashicons-cart',
				'description' => 'Products for the e-commerce store.',
				'rewrite'     => [ 'slug' => 'product', 'with_front' => true ],
			],
		];
	}

	/**
	 * Get taxonomies.
	 *
	 * @return array
	 */
	public function getTaxonomies(): array {
		return [
			[
				'slug'         => 'product_cat',
				'singular'     => 'Product Category',
				'plural'       => 'Product Categories',
				'hierarchical' => true,
				'post_types'   => [ 'product' ],
			],
			[
				'slug'         => 'product_tag',
				'singular'     => 'Product Tag',
				'plural'       => 'Product Tags',
				'hierarchical' => false,
				'post_types'   => [ 'product' ],
			],
		];
	}

	/**
	 * Get ACF field groups.
	 *
	 * @return array
	 */
	public function getAcfFieldGroups(): array {
		return [
			[
				'key'      => 'group_ecommerce_product_details',
				'title'    => 'Product Details',
				'fields'   => [
					[
						'key'           => 'field_product_sku',
						'label'         => 'SKU',
						'name'          => 'product_sku',
						'type'          => 'text',
						'instructions'  => 'Stock Keeping Unit identifier.',
						'required'      => 0,
						'placeholder'   => 'e.g., PROD-001',
					],
					[
						'key'           => 'field_product_price',
						'label'         => 'Price',
						'name'          => 'product_price',
						'type'          => 'number',
						'instructions'  => 'Product price in USD.',
						'required'      => 1,
						'min'           => 0,
						'step'          => '0.01',
						'placeholder'   => '0.00',
					],
					[
						'key'           => 'field_product_sale_price',
						'label'         => 'Sale Price',
						'name'          => 'product_sale_price',
						'type'          => 'number',
						'instructions'  => 'Discounted price during promotions.',
						'required'      => 0,
						'min'           => 0,
						'step'          => '0.01',
					],
					[
						'key'           => 'field_product_highlight',
						'label'         => 'Featured / Highlight',
						'name'          => 'product_highlight',
						'type'          => 'true_false',
						'instructions'  => 'Mark this product as featured.',
						'message'       => 'Show in featured products section',
						'ui'            => 1,
					],
					[
						'key'           => 'field_product_badge',
						'label'         => 'Badge Text',
						'name'          => 'product_badge',
						'type'          => 'text',
						'instructions'  => 'Optional badge (e.g., "New", "Sale", "Best Seller").',
						'placeholder'   => 'New',
						'maxlength'     => 30,
					],
					[
						'key'           => 'field_product_gallery',
						'label'         => 'Gallery Images',
						'name'          => 'product_gallery',
						'type'          => 'gallery',
						'instructions'  => 'Additional product images.',
						'min'           => 0,
						'max'           => 10,
						'preview_size'  => 'medium',
					],
					[
						'key'           => 'field_product_weight',
						'label'         => 'Weight (kg)',
						'name'          => 'product_weight',
						'type'          => 'number',
						'instructions'  => 'Shipping weight in kilograms.',
						'step'          => '0.01',
					],
				],
				'location' => [
					[
						[
							'param'    => 'post_type',
							'operator' => '==',
							'value'    => 'product',
						],
					],
				],
				'menu_order' => 0,
				'position'   => 'acf_after_title',
				'style'      => 'default',
			],
			[
				'key'      => 'group_ecommerce_hero',
				'title'    => 'Homepage Hero Section',
				'fields'   => [
					[
						'key'          => 'field_hero_heading',
						'label'        => 'Hero Heading',
						'name'         => 'hero_heading',
						'type'         => 'text',
						'default_value' => 'Welcome to Our Store',
						'maxlength'    => 100,
					],
					[
						'key'          => 'field_hero_subtext',
						'label'        => 'Hero Subtext',
						'name'         => 'hero_subtext',
						'type'         => 'textarea',
						'default_value' => 'Discover premium products curated just for you.',
						'maxlength'    => 300,
						'new_lines'    => 'br',
					],
					[
						'key'          => 'field_hero_cta',
						'label'        => 'CTA Button Text',
						'name'         => 'hero_cta',
						'type'         => 'text',
						'default_value' => 'Shop Now',
						'maxlength'    => 40,
					],
					[
						'key'          => 'field_hero_cta_url',
						'label'        => 'CTA Button Link',
						'name'         => 'hero_cta_url',
						'type'         => 'link',
					],
					[
						'key'          => 'field_hero_image',
						'label'        => 'Hero Image',
						'name'         => 'hero_image',
						'type'         => 'image',
						'return_format' => 'url',
						'preview_size' => 'large',
					],
				],
				'location' => [
					[
						[
							'param'    => 'page',
							'operator' => '==',
							'value'    => 'front_page',
						],
					],
				],
				'position' => 'normal',
				'style'    => 'seamless',
			],
		];
	}

	/**
	 * Get plugins.
	 *
	 * @return array
	 */
	public function getPlugins(): array {
		return [
			[
				'slug'     => 'woocommerce',
				'source'   => 'wordpress.org',
				'activate' => true,
			],
			[
				'slug'     => 'yith-woocommerce-wishlist',
				'source'   => 'wordpress.org',
				'activate' => true,
			],
			[
				'slug'     => 'woocommerce-gateway-stripe',
				'source'   => 'wordpress.org',
				'activate' => true,
			],
			[
				'slug'     => 'woocommerce-shipping',
				'source'   => 'wordpress.org',
				'activate' => true,
			],
			[
				'slug'     => 'klarna-payments-for-woocommerce',
				'source'   => 'wordpress.org',
				'activate' => false,
			],
		];
	}

	/**
	 * Get menus.
	 *
	 * @return array
	 */
	public function getMenus(): array {
		return [
			[
				'name'     => 'Primary Menu',
				'location' => 'primary',
				'items'    => [
					[ 'title' => 'Home', 'type' => 'page', 'ref' => 'home' ],
					[ 'title' => 'Shop', 'type' => 'page', 'ref' => 'shop' ],
					[ 'title' => 'About', 'type' => 'page', 'ref' => 'about' ],
					[ 'title' => 'Contact', 'type' => 'page', 'ref' => 'contact' ],
					[ 'title' => 'FAQ', 'type' => 'page', 'ref' => 'faq' ],
				],
			],
			[
				'name'     => 'Footer Menu',
				'location' => 'footer',
				'items'    => [
					[ 'title' => 'About Us', 'type' => 'page', 'ref' => 'about' ],
					[ 'title' => 'Terms', 'type' => 'page', 'ref' => 'terms' ],
					[ 'title' => 'Shipping', 'type' => 'page', 'ref' => 'shipping' ],
					[ 'title' => 'Privacy Policy', 'type' => 'page', 'ref' => 'privacy' ],
				],
			],
			[
				'name'     => 'My Account Menu',
				'location' => 'my-account',
				'items'    => [
					[ 'title' => 'My Account', 'type' => 'page', 'ref' => 'my-account' ],
				],
			],
		];
	}

	/**
	 * Get settings.
	 *
	 * @return array
	 */
	public function getSettings(): array {
		return array_merge( parent::getSettings(), [
			'show_on_front'           => 'page',
			'page_on_front'           => 'home',
			'page_for_posts'          => '',
			'woocommerce_shop_page_id'       => 'shop',
			'woocommerce_cart_page_id'       => 'cart',
			'woocommerce_checkout_page_id'   => 'checkout',
			'woocommerce_myaccount_page_id'  => 'my-account',
			'woocommerce_currency'           => 'USD',
			'woocommerce_currency_pos'       => 'left',
			'woocommerce_price_thousand_sep' => ',',
			'woocommerce_price_decimal_sep'  => '.',
			'woocommerce_price_num_decimals' => 2,
			'woocommerce_enable_ajax_add_to_cart' => 'yes',
			'woocommerce_cart_redirect_after_add' => 'yes',
			'woocommerce_enable_reviews'           => 'yes',
			'woocommerce_enable_review_rating'     => 'yes',
			'woocommerce_stock_format'             => 'low_amount',
			'woocommerce_manage_stock'             => 'yes',
			'woocommerce_hold_stock_minutes'       => 60,
			'woocommerce_default_country'          => 'US',
			'woocommerce_calc_taxes'               => 'yes',
			'woocommerce_prices_include_tax'       => 'no',
			'woocommerce_tax_display_shop'         => 'excl',
			'woocommerce_tax_display_cart'         => 'excl',
			'woocommerce_enable_guest_checkout'    => 'yes',
			'woocommerce_enable_signup_and_login_from_checkout' => 'yes',
			'woocommerce_registration_generate_password'       => 'yes',
			'woocommerce_dimension_unit'  => 'in',
			'woocommerce_weight_unit'     => 'lbs',
		] );
	}

	/**
	 * Get roles.
	 *
	 * @return array
	 */
	public function getRoles(): array {
		return [
			[
				'role'         => 'shop_manager',
				'name'         => 'Shop Manager',
				'capabilities' => [
					'read'                      => true,
					'edit_posts'                => true,
					'edit_pages'                => true,
					'edit_others_posts'         => true,
					'publish_posts'             => true,
					'manage_woocommerce'        => true,
					'view_woocommerce_reports'  => true,
				],
			],
		];
	}

	/**
	 * Get users.
	 *
	 * @return array
	 */
	public function getUsers(): array {
		return [
			[
				'username' => 'shopmanager',
				'email'    => 'shop@example.com',
				'role'     => 'shop_manager',
				'password' => null,
			],
		];
	}

	/**
	 * Get demo content.
	 *
	 * @return array
	 */
	public function getDemoContent(): array {
		return [
			'products' => [
				'count'     => 12,
				'categories' => [
					'Electronics',
					'Clothing',
					'Home & Garden',
					'Sports & Outdoors',
				],
				'variations' => true,
			],
			'reviews' => [
				'count_per_product' => 3,
			],
		];
	}

	/**
	 * Get post-install tasks.
	 *
	 * @return array
	 */
	public function getPostInstallTasks(): array {
		return [
			[
				'hook'     => 'ai_after_site_generate',
				'priority' => 10,
				'args'     => [ 'task' => 'woocommerce_setup_pages' ],
			],
			[
				'hook'     => 'ai_after_site_generate',
				'priority' => 20,
				'args'     => [ 'task' => 'woocommerce_setup_tax_rates' ],
			],
			[
				'hook'     => 'ai_after_site_generate',
				'priority' => 30,
				'args'     => [ 'task' => 'woocommerce_setup_shipping_zones' ],
			],
			[
				'hook'     => 'ai_after_site_generate',
				'priority' => 40,
				'args'     => [ 'task' => 'generate_demo_products' ],
			],
		];
	}

	/**
	 * Get widgets.
	 *
	 * @return array
	 */
	public function getWidgets(): array {
		return [
			'sidebar-shop' => [
				[
					'widget'   => 'woocommerce_product_categories',
					'settings' => [ 'title' => 'Categories', 'count' => true, 'hierarchical' => true ],
				],
				[
					'widget'   => 'woocommerce_price_filter',
					'settings' => [ 'title' => 'Filter by Price' ],
				],
				[
					'widget'   => 'woocommerce_top_rated_products',
					'settings' => [ 'title' => 'Top Rated', 'number' => 5 ],
				],
			],
		];
	}
}
