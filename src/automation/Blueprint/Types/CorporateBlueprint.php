<?php
/**
 * Corporate Blueprint
 *
 * Professional corporate website blueprint with services, portfolio,
 * team pages, testimonials, and lead generation contact forms.
 *
 * @package AgencyAutomation\Automation\Blueprint\Types
 * @since   1.0.0
 */

declare(strict_types=1);

namespace AgencyAutomation\Automation\Blueprint\Types;

use AgencyAutomation\Automation\Blueprint\Blueprint;

/**
 * Corporate / business site blueprint.
 */
class CorporateBlueprint extends Blueprint {

	/**
	 * Constructor.
	 */
	public function __construct() {
		parent::__construct(
			'corporate',
			'Corporate Website',
			'A professional corporate site with services, portfolio, team, testimonials, and lead capture.'
		);
	}

	/**
	 * Get the memory limit.
	 *
	 * @return string
	 */
	public function getMemoryLimit(): string {
		return '256M';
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
				'template'   => 'front-page',
				'content'    => 'corporate-hero',
				'menu_order' => 1,
				'meta'       => [ '_wp_page_template' => 'template-front.php' ],
			],
			[
				'slug'       => 'about',
				'title'      => 'About Us',
				'content'    => 'about-company',
				'menu_order' => 2,
			],
			[
				'slug'       => 'services',
				'title'      => 'Our Services',
				'content'    => 'services-overview',
				'menu_order' => 3,
			],
			[
				'slug'       => 'portfolio',
				'title'      => 'Portfolio',
				'content'    => 'portfolio-grid',
				'menu_order' => 4,
			],
			[
				'slug'       => 'team',
				'title'      => 'Our Team',
				'content'    => 'team-members',
				'menu_order' => 5,
			],
			[
				'slug'       => 'testimonials',
				'title'      => 'Testimonials',
				'content'    => 'testimonial-cards',
				'menu_order' => 6,
			],
			[
				'slug'       => 'careers',
				'title'      => 'Careers',
				'content'    => 'careers-content',
				'menu_order' => 7,
			],
			[
				'slug'       => 'blog',
				'title'      => 'Blog',
				'content'    => 'blog-archive',
				'menu_order' => 8,
			],
			[
				'slug'       => 'contact',
				'title'      => 'Contact Us',
				'content'    => 'contact-form',
				'menu_order' => 9,
				'meta'       => [ '_wp_page_template' => 'template-contact.php' ],
			],
			[
				'slug'       => 'faq',
				'title'      => 'FAQ',
				'content'    => 'faq-content',
				'menu_order' => 10,
			],
			[
				'slug'       => 'privacy',
				'title'      => 'Privacy Policy',
				'content'    => 'privacy-content',
				'menu_order' => 11,
			],
			[
				'slug'       => 'terms',
				'title'      => 'Terms of Service',
				'content'    => 'terms-content',
				'menu_order' => 12,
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
				'slug'        => 'service',
				'singular'    => 'Service',
				'plural'      => 'Services',
				'supports'    => [ 'title', 'editor', 'thumbnail', 'excerpt', 'page-attributes' ],
				'public'      => true,
				'has_archive' => false,
				'menu_icon'   => 'dashicons-admin-generic',
				'description' => 'Services offered by the company.',
				'rewrite'     => [ 'slug' => 'service', 'with_front' => true ],
			],
			[
				'slug'        => 'portfolio',
				'singular'    => 'Portfolio Item',
				'plural'      => 'Portfolio',
				'supports'    => [ 'title', 'editor', 'thumbnail', 'excerpt', 'page-attributes' ],
				'public'      => true,
				// has_archive/rewrite intentionally do NOT reuse the 'portfolio'
				// slug — the blueprint also creates a static Page at that same
				// slug (see getPages()), and WordPress resolves the collision
				// by 301-redirecting the CPT archive to the homepage instead of
				// erroring, which silently breaks the Portfolio page entirely.
				// Found by actually generating this blueprint end-to-end.
				'has_archive' => false,
				'menu_icon'   => 'dashicons-portfolio',
				'description' => 'Showcase of completed projects and work.',
				'rewrite'     => [ 'slug' => 'portfolio-item', 'with_front' => true ],
			],
			[
				'slug'        => 'team_member',
				'singular'    => 'Team Member',
				'plural'      => 'Team Members',
				'supports'    => [ 'title', 'editor', 'thumbnail', 'page-attributes' ],
				'public'      => true,
				'has_archive' => false,
				'menu_icon'   => 'dashicons-groups',
				'description' => 'Company team members.',
				'rewrite'     => [ 'slug' => 'team', 'with_front' => true ],
			],
			[
				'slug'        => 'testimonial',
				'singular'    => 'Testimonial',
				'plural'      => 'Testimonials',
				'supports'    => [ 'title', 'editor', 'page-attributes' ],
				'public'      => false,
				'has_archive' => false,
				'menu_icon'   => 'dashicons-format-quote',
				'description' => 'Client testimonials and reviews.',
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
				'slug'         => 'service_category',
				'singular'     => 'Service Category',
				'plural'       => 'Service Categories',
				'hierarchical' => true,
				'post_types'   => [ 'service' ],
			],
			[
				'slug'         => 'portfolio_category',
				'singular'     => 'Project Category',
				'plural'       => 'Project Categories',
				'hierarchical' => true,
				'post_types'   => [ 'portfolio' ],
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
				'key'      => 'group_corporate_team',
				'title'    => 'Team Member Details',
				'fields'   => [
					[
						'key'           => 'field_team_position',
						'label'         => 'Position / Title',
						'name'          => 'position',
						'type'          => 'text',
						'required'      => 1,
						'placeholder'   => 'e.g., CEO, Lead Developer',
					],
					[
						'key'           => 'field_team_email',
						'label'         => 'Email Address',
						'name'          => 'email',
						'type'          => 'email',
						'placeholder'   => 'name@company.com',
					],
					[
						'key'           => 'field_team_phone',
						'label'         => 'Phone',
						'name'          => 'phone',
						'type'          => 'text',
						'placeholder'   => '+1 (555) 123-4567',
					],
					[
						'key'           => 'field_team_linkedin',
						'label'         => 'LinkedIn URL',
						'name'          => 'linkedin_url',
						'type'          => 'url',
						'placeholder'   => 'https://linkedin.com/in/username',
					],
					[
						'key'           => 'field_team_bio_short',
						'label'         => 'Short Bio',
						'name'          => 'bio_short',
						'type'          => 'textarea',
						'maxlength'     => 300,
						'rows'          => 3,
					],
				],
				'location' => [
					[ [ 'param' => 'post_type', 'operator' => '==', 'value' => 'team_member' ] ],
				],
				'position' => 'acf_after_title',
				'style'    => 'default',
			],
			[
				'key'      => 'group_corporate_service',
				'title'    => 'Service Details',
				'fields'   => [
					[
						'key'          => 'field_service_icon',
						'label'        => 'Service Icon',
						'name'         => 'service_icon',
						'type'         => 'text',
						'instructions'  => 'Dashicon or Font Awesome class.',
						'placeholder'  => 'dashicons-chart-bar',
					],
					[
						'key'          => 'field_service_featured',
						'label'        => 'Featured Service',
						'name'         => 'featured_service',
						'type'         => 'true_false',
						'ui'           => 1,
						'message'      => 'Show on homepage as featured service',
					],
					[
						'key'          => 'field_service_price',
						'label'        => 'Starting Price',
						'name'         => 'starting_price',
						'type'         => 'text',
						'placeholder'  => 'Custom pricing / Starting at $X,XXX',
					],
				],
				'location' => [
					[ [ 'param' => 'post_type', 'operator' => '==', 'value' => 'service' ] ],
				],
				'position' => 'acf_after_title',
				'style'    => 'default',
			],
			[
				'key'      => 'group_corporate_portfolio',
				'title'    => 'Project Details',
				'fields'   => [
					[
						'key'          => 'field_portfolio_url',
						'label'        => 'Project URL',
						'name'         => 'project_url',
						'type'         => 'url',
						'placeholder'  => 'https://example.com',
					],
					[
						'key'          => 'field_portfolio_client',
						'label'        => 'Client Name',
						'name'         => 'client_name',
						'type'         => 'text',
						'placeholder'  => 'Client Name',
					],
					[
						'key'          => 'field_portfolio_date',
						'label'        => 'Completion Date',
						'name'         => 'completion_date',
						'type'         => 'date_picker',
						'return_format' => 'F Y',
					],
					[
						'key'          => 'field_portfolio_gallery',
						'label'        => 'Project Gallery',
						'name'         => 'project_gallery',
						'type'         => 'gallery',
						'min'          => 1,
						'max'          => 20,
						'preview_size' => 'medium',
					],
				],
				'location' => [
					[ [ 'param' => 'post_type', 'operator' => '==', 'value' => 'portfolio' ] ],
				],
				'position' => 'acf_after_title',
				'style'    => 'default',
			],
			[
				'key'      => 'group_corporate_testimonial',
				'title'    => 'Testimonial Details',
				'fields'   => [
					[
						'key'          => 'field_testimonial_author',
						'label'        => 'Author Name',
						'name'         => 'author_name',
						'type'         => 'text',
						'required'     => 1,
						'placeholder'  => 'Jane Doe',
					],
					[
						'key'          => 'field_testimonial_company',
						'label'        => 'Company / Role',
						'name'         => 'author_company',
						'type'         => 'text',
						'placeholder'  => 'CEO, Example Corp',
					],
					[
						'key'          => 'field_testimonial_rating',
						'label'        => 'Rating',
						'name'         => 'rating',
						'type'         => 'select',
						'choices'      => [
							'5' => '★★★★★ (5)',
							'4' => '★★★★☆ (4)',
							'3' => '★★★☆☆ (3)',
						],
						'default_value' => '5',
					],
					[
						'key'          => 'field_testimonial_avatar',
						'label'        => 'Author Photo',
						'name'         => 'author_avatar',
						'type'         => 'image',
						'preview_size' => 'thumbnail',
						'return_format' => 'id',
					],
				],
				'location' => [
					[ [ 'param' => 'post_type', 'operator' => '==', 'value' => 'testimonial' ] ],
				],
				'position' => 'acf_after_title',
				'style'    => 'default',
			],
			[
				'key'      => 'group_corporate_home_hero',
				'title'    => 'Homepage Hero',
				'fields'   => [
					[
						'key'          => 'field_corp_hero_heading',
						'label'        => 'Hero Heading',
						'name'         => 'hero_heading',
						'type'         => 'text',
						'default_value' => 'We Build Digital Solutions',
						'maxlength'    => 100,
					],
					[
						'key'          => 'field_corp_hero_subtext',
						'label'        => 'Hero Subtext',
						'name'         => 'hero_subtext',
						'type'         => 'textarea',
						'default_value' => 'We help businesses transform their digital presence with cutting-edge technology and strategic thinking.',
					],
					[
						'key'          => 'field_corp_hero_cta_text',
						'label'        => 'Primary CTA Text',
						'name'         => 'hero_cta_text',
						'type'         => 'text',
						'default_value' => 'Get Started',
					],
					[
						'key'          => 'field_corp_hero_cta_link',
						'label'        => 'Primary CTA Link',
						'name'         => 'hero_cta_link',
						'type'         => 'link',
					],
					[
						'key'          => 'field_corp_hero_image',
						'label'        => 'Hero Background Image',
						'name'         => 'hero_image',
						'type'         => 'image',
						'return_format' => 'url',
						'preview_size' => 'large',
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
				'slug'     => 'contact-form-7',
				'source'   => 'wordpress.org',
				'activate' => true,
			],
			[
				'slug'     => 'flamingo',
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
					[ 'title' => 'About', 'type' => 'page', 'ref' => 'about' ],
					[ 'title' => 'Services', 'type' => 'page', 'ref' => 'services' ],
					[ 'title' => 'Portfolio', 'type' => 'page', 'ref' => 'portfolio' ],
					[ 'title' => 'Blog', 'type' => 'page', 'ref' => 'blog' ],
					[ 'title' => 'Contact', 'type' => 'page', 'ref' => 'contact' ],
				],
			],
			[
				'name'     => 'Footer Services',
				'location' => 'footer',
				'items'    => [
					[ 'title' => 'Services', 'type' => 'page', 'ref' => 'services' ],
					[ 'title' => 'Portfolio', 'type' => 'page', 'ref' => 'portfolio' ],
					[ 'title' => 'FAQ', 'type' => 'page', 'ref' => 'faq' ],
					[ 'title' => 'Careers', 'type' => 'page', 'ref' => 'careers' ],
				],
			],
			[
				'name'     => 'Footer Legal',
				'location' => 'footer-legal',
				'items'    => [
					[ 'title' => 'Privacy Policy', 'type' => 'page', 'ref' => 'privacy' ],
					[ 'title' => 'Terms of Service', 'type' => 'page', 'ref' => 'terms' ],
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
			'show_on_front'  => 'page',
			'page_on_front'  => 'home',
			'page_for_posts' => 'blog',
			'blogdescription' => 'Insights, news, and updates from our team.',
		] );
	}

	/**
	 * Get roles.
	 *
	 * @return array
	 */
	public function getRoles(): array {
		return [];
	}

	/**
	 * Get users.
	 *
	 * @return array
	 */
	public function getUsers(): array {
		return [];
	}

	/**
	 * Get demo content.
	 *
	 * @return array
	 */
	public function getDemoContent(): array {
		return [
			'team_members'   => 6,
			'services'       => 8,
			'portfolio'      => 10,
			'testimonials'   => 6,
			'blog_posts'     => 12,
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
				'args'     => [ 'task' => 'generate_team_members' ],
			],
			[
				'hook'     => 'ai_after_site_generate',
				'priority' => 20,
				'args'     => [ 'task' => 'generate_services' ],
			],
			[
				'hook'     => 'ai_after_site_generate',
				'priority' => 30,
				'args'     => [ 'task' => 'generate_portfolio' ],
			],
			[
				'hook'     => 'ai_after_site_generate',
				'priority' => 40,
				'args'     => [ 'task' => 'generate_testimonials' ],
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
					'settings' => [ 'title' => 'Latest Posts', 'number' => 5 ],
				],
				[
					'widget'   => 'categories',
					'settings' => [ 'title' => 'Categories' ],
				],
			],
			'footer-1' => [
				[
					'widget'   => 'text',
					'settings' => [
						'title' => 'About Us',
						'text'  => 'We are a leading digital agency helping businesses grow online.',
						'filter' => true,
					],
				],
			],
		];
	}
}
