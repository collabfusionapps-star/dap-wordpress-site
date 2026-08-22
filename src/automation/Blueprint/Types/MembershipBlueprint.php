<?php
/**
 * Membership Blueprint
 *
 * Membership / subscription site blueprint with member management,
 * content restriction, payment integration, and tiered access levels.
 *
 * @package AgencyAutomation\Automation\Blueprint\Types
 * @since   1.0.0
 */

declare(strict_types=1);

namespace AgencyAutomation\Automation\Blueprint\Types;

use AgencyAutomation\Automation\Blueprint\Blueprint;

/**
 * Membership site blueprint.
 */
class MembershipBlueprint extends Blueprint {

	/**
	 * Constructor.
	 */
	public function __construct() {
		parent::__construct(
			'membership',
			'Membership Site',
			'A subscription-based membership site with tiered access, member management, and payment integration.'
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
	 * Get pages.
	 *
	 * @return array
	 */
	public function getPages(): array {
		return [
			[
				'slug'       => 'home',
				'title'      => 'Home',
				'content'    => 'membership-hero',
				'template'   => 'front-page',
				'menu_order' => 1,
				'meta'       => [ '_wp_page_template' => 'template-front.php' ],
			],
			[
				'slug'       => 'pricing',
				'title'      => 'Pricing & Plans',
				'content'    => 'pricing-table',
				'menu_order' => 2,
			],
			[
				'slug'       => 'members',
				'title'      => 'Member Dashboard',
				'content'    => '[member_dashboard]',
				'menu_order' => 3,
			],
			[
				'slug'       => 'my-account',
				'title'      => 'My Account',
				'content'    => '[member_account]',
				'menu_order' => 4,
			],
			[
				'slug'       => 'register',
				'title'      => 'Register',
				'content'    => '[member_registration_form]',
				'menu_order' => 5,
			],
			[
				'slug'       => 'login',
				'title'      => 'Login',
				'content'    => '[member_login_form]',
				'menu_order' => 6,
			],
			[
				'slug'       => 'lost-password',
				'title'      => 'Lost Password',
				'content'    => '[member_lost_password]',
				'menu_order' => 7,
			],
			[
				'slug'       => 'library',
				'title'      => 'Content Library',
				'content'    => 'members-content-library',
				'menu_order' => 8,
			],
			[
				'slug'       => 'about',
				'title'      => 'About',
				'content'    => 'about-membership',
				'menu_order' => 9,
			],
			[
				'slug'       => 'blog',
				'title'      => 'Blog',
				'content'    => 'blog-archive',
				'menu_order' => 10,
			],
			[
				'slug'       => 'contact',
				'title'      => 'Contact',
				'content'    => 'contact-form',
				'menu_order' => 11,
				'meta'       => [ '_wp_page_template' => 'template-contact.php' ],
			],
			[
				'slug'       => 'terms',
				'title'      => 'Terms & Conditions',
				'content'    => 'terms-content',
				'menu_order' => 12,
			],
			[
				'slug'       => 'privacy',
				'title'      => 'Privacy Policy',
				'content'    => 'privacy-content',
				'menu_order' => 13,
			],
		];
	}

	/**
	 * Get post types.
	 *
	 * @return array
	 */
	public function getPostTypes(): array {
		return [
			[
				'slug'        => 'member_resource',
				'singular'    => 'Member Resource',
				'plural'      => 'Member Resources',
				'supports'    => [ 'title', 'editor', 'thumbnail', 'excerpt', 'comments', 'custom-fields' ],
				'public'      => true,
				'has_archive' => true,
				'menu_icon'   => 'dashicons-lock',
				'description' => 'Premium content available to members only.',
				'rewrite'     => [ 'slug' => 'resources', 'with_front' => true ],
			],
			[
				'slug'        => 'membership_level',
				'singular'    => 'Membership Level',
				'plural'      => 'Membership Levels',
				'supports'    => [ 'title', 'editor', 'page-attributes' ],
				'public'      => false,
				'has_archive' => false,
				'menu_icon'   => 'dashicons-awards',
				'description' => 'Membership tier definitions.',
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
				'slug'         => 'resource_category',
				'singular'     => 'Resource Category',
				'plural'       => 'Resource Categories',
				'hierarchical' => true,
				'post_types'   => [ 'member_resource' ],
			],
			[
				'slug'         => 'resource_tag',
				'singular'     => 'Resource Tag',
				'plural'       => 'Resource Tags',
				'hierarchical' => false,
				'post_types'   => [ 'member_resource' ],
			],
			[
				'slug'         => 'level_requirement',
				'singular'     => 'Required Level',
				'plural'       => 'Required Levels',
				'hierarchical' => false,
				'post_types'   => [ 'member_resource', 'post' ],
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
				'key'      => 'group_membership_level',
				'title'    => 'Membership Level Configuration',
				'fields'   => [
					[
						'key'           => 'field_level_price',
						'label'         => 'Price (Monthly)',
						'name'          => 'level_price',
						'type'          => 'number',
						'required'      => 1,
						'min'           => 0,
						'step'          => '0.01',
						'placeholder'   => '9.99',
					],
					[
						'key'           => 'field_level_yearly_price',
						'label'         => 'Price (Yearly)',
						'name'          => 'level_yearly_price',
						'type'          => 'number',
						'min'           => 0,
						'step'          => '0.01',
						'placeholder'   => '99.99',
					],
					[
						'key'           => 'field_level_trial_days',
						'label'         => 'Free Trial Days',
						'name'          => 'trial_days',
						'type'          => 'number',
						'min'           => 0,
						'default_value' => 0,
					],
					[
						'key'           => 'field_level_features',
						'label'         => 'Features Included',
						'name'          => 'level_features',
						'type'          => 'repeater',
						'min'           => 1,
						'max'           => 20,
						'layout'        => 'table',
						'sub_fields'    => [
							[
								'key'           => 'field_level_feature_text',
								'label'         => 'Feature',
								'name'          => 'feature_text',
								'type'          => 'text',
								'required'      => 1,
								'placeholder'   => 'Unlimited access to all resources',
							],
						],
					],
					[
						'key'           => 'field_level_badge',
						'label'         => 'Level Badge Color',
						'name'          => 'level_badge_color',
						'type'          => 'color_picker',
						'default_value' => '#4F46E5',
					],
					[
						'key'           => 'field_level_sort',
						'label'         => 'Display Order',
						'name'          => 'level_sort_order',
						'type'          => 'number',
						'min'           => 0,
						'default_value' => 0,
					],
				],
				'location' => [
					[ [ 'param' => 'post_type', 'operator' => '==', 'value' => 'membership_level' ] ],
				],
				'position' => 'acf_after_title',
				'style'    => 'default',
			],
			[
				'key'      => 'group_membership_resource',
				'title'    => 'Resource Access Settings',
				'fields'   => [
					[
						'key'           => 'field_resource_required_level',
						'label'         => 'Required Membership Level',
						'name'          => 'required_level',
						'type'          => 'post_object',
						'post_type'     => [ 'membership_level' ],
						'return_format' => 'id',
						'required'      => 1,
					],
					[
						'key'           => 'field_resource_downloadable',
						'label'         => 'Downloadable',
						'name'          => 'is_downloadable',
						'type'          => 'true_false',
						'ui'            => 1,
						'message'       => 'Allow members to download this resource',
					],
					[
						'key'           => 'field_resource_file',
						'label'         => 'Download File',
						'name'          => 'download_file',
						'type'          => 'file',
						'conditional'   => [
							[
								'field'    => 'field_resource_downloadable',
								'operator' => '==',
								'value'    => '1',
							],
						],
					],
					[
						'key'           => 'field_resource_expires',
						'label'         => 'Access Expires (days)',
						'name'          => 'access_expires_days',
						'type'          => 'number',
						'instructions'  => 'Leave empty for permanent access.',
						'min'           => 1,
						'placeholder'   => '30',
					],
				],
				'location' => [
					[ [ 'param' => 'post_type', 'operator' => '==', 'value' => 'member_resource' ] ],
				],
				'position' => 'acf_after_title',
				'style'    => 'default',
			],
			[
				'key'      => 'group_membership_home',
				'title'    => 'Homepage Hero & CTA',
				'fields'   => [
					[
						'key'          => 'field_memb_hero_heading',
						'label'        => 'Hero Heading',
						'name'         => 'hero_heading',
						'type'         => 'text',
						'default_value' => 'Join Our Community',
						'maxlength'    => 100,
					],
					[
						'key'          => 'field_memb_hero_subtext',
						'label'        => 'Hero Subtext',
						'name'         => 'hero_subtext',
						'type'         => 'textarea',
						'default_value' => 'Get access to exclusive resources, expert content, and a community of like-minded professionals.',
					],
					[
						'key'          => 'field_memb_hero_cta',
						'label'        => 'Primary CTA Text',
						'name'         => 'hero_cta_text',
						'type'         => 'text',
						'default_value' => 'View Plans',
					],
					[
						'key'          => 'field_memb_hero_image',
						'label'        => 'Hero Background',
						'name'         => 'hero_image',
						'type'         => 'image',
						'return_format' => 'url',
					],
					[
						'key'          => 'field_memb_stats',
						'label'        => 'Social Proof Stats',
						'name'         => 'stats',
						'type'         => 'repeater',
						'min'          => 0,
						'max'          => 4,
						'sub_fields'   => [
							[
								'key'   => 'field_memb_stat_label',
								'label' => 'Label',
								'name'  => 'label',
								'type'  => 'text',
							],
							[
								'key'   => 'field_memb_stat_value',
								'label' => 'Value',
								'name'  => 'value',
								'type'  => 'text',
							],
						],
					],
				],
				'location' => [
					[ [ 'param' => 'page', 'operator' => '==', 'value' => 'front_page' ] ],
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
				'slug'     => 'paid-memberships-pro',
				'source'   => 'wordpress.org',
				'activate' => true,
			],
			[
				'slug'     => 'pmpro-email-templates',
				'source'   => 'wordpress.org',
				'activate' => true,
			],
			[
				'slug'     => 'pmpro-roles',
				'source'   => 'wordpress.org',
				'activate' => true,
			],
			[
				'slug'     => 'woocommerce-payments',
				'source'   => 'wordpress.org',
				'activate' => true,
			],
			[
				'slug'     => 'contact-form-7',
				'source'   => 'wordpress.org',
				'activate' => true,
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
					[ 'title' => 'Pricing', 'type' => 'page', 'ref' => 'pricing' ],
					[ 'title' => 'Content Library', 'type' => 'page', 'ref' => 'library' ],
					[ 'title' => 'Blog', 'type' => 'page', 'ref' => 'blog' ],
				],
			],
			[
				'name'     => 'Member Menu',
				'location' => 'member',
				'items'    => [
					[ 'title' => 'Dashboard', 'type' => 'page', 'ref' => 'members' ],
					[ 'title' => 'My Account', 'type' => 'page', 'ref' => 'my-account' ],
					[ 'title' => 'Logout', 'type' => 'custom', 'ref' => '#logout' ],
				],
			],
			[
				'name'     => 'Footer Menu',
				'location' => 'footer',
				'items'    => [
					[ 'title' => 'About', 'type' => 'page', 'ref' => 'about' ],
					[ 'title' => 'Contact', 'type' => 'page', 'ref' => 'contact' ],
					[ 'title' => 'Terms', 'type' => 'page', 'ref' => 'terms' ],
					[ 'title' => 'Privacy', 'type' => 'page', 'ref' => 'privacy' ],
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
			'show_on_front'          => 'page',
			'page_on_front'          => 'home',
			'page_for_posts'         => 'blog',
			'blogdescription'        => 'Exclusive content for our members.',
			'users_can_register'     => 1,
			'default_role'           => 'subscriber',
			'pmpro_ready'            => 1,
			'pmpro_default_level'    => 0,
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
				'role'         => 'member',
				'name'         => 'Member',
				'capabilities' => [
					'read'                      => true,
					'level_1'                   => true,
					'pmpro_memberships'         => true,
				],
			],
			[
				'role'         => 'premium_member',
				'name'         => 'Premium Member',
				'capabilities' => [
					'read'                      => true,
					'level_1'                   => true,
					'level_2'                   => true,
					'pmpro_memberships'         => true,
					'pmpro_downloads'           => true,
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
				'username' => 'member1',
				'email'    => 'member@example.com',
				'role'     => 'member',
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
			'levels'         => [
				[ 'name' => 'Basic', 'price' => 9.99, 'features' => [ 'Access to basic resources', 'Monthly newsletter', 'Community access' ] ],
				[ 'name' => 'Pro', 'price' => 19.99, 'features' => [ 'Everything in Basic', 'Unlimited resource access', 'Downloadable content', 'Priority support' ] ],
				[ 'name' => 'Enterprise', 'price' => 49.99, 'features' => [ 'Everything in Pro', '1-on-1 coaching', 'Custom integrations', 'API access', 'White-label resources' ] ],
			],
			'resources'      => 15,
			'resource_cats'  => [ 'Guides', 'Templates', 'Courses', 'Tools', 'Case Studies' ],
			'blog_posts'     => 10,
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
				'args'     => [ 'task' => 'create_membership_levels' ],
			],
			[
				'hook'     => 'ai_after_site_generate',
				'priority' => 20,
				'args'     => [ 'task' => 'create_resource_categories' ],
			],
			[
				'hook'     => 'ai_after_site_generate',
				'priority' => 30,
				'args'     => [ 'task' => 'generate_member_resources' ],
			],
			[
				'hook'     => 'ai_after_site_generate',
				'priority' => 40,
				'args'     => [ 'task' => 'setup_pmpro_pages' ],
			],
			[
				'hook'     => 'ai_after_site_generate',
				'priority' => 50,
				'args'     => [ 'task' => 'generate_blog_posts' ],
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
			'sidebar-1' => [
				[
					'widget'   => 'recent-posts',
					'settings' => [ 'title' => 'Latest Resources', 'number' => 5 ],
				],
				[
					'widget'   => 'custom_html',
					'settings' => [
						'title' => 'Join Today',
						'content' => '<div class="p-4 bg-indigo-50 rounded-lg text-center"><h3>Not a member yet?</h3><p>Get access to all our premium content.</p><a href="/pricing" class="button">View Plans</a></div>',
					],
				],
			],
		];
	}
}
