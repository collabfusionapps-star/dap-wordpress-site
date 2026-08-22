<?php
/**
 * Landing Page Blueprint
 *
 * Single-page or micro-site landing page blueprint optimized for lead
 * generation, product launches, or event registration. Minimal pages,
 * maximum conversion focus.
 *
 * @package AgencyAutomation\Automation\Blueprint\Types
 * @since   1.0.0
 */

declare(strict_types=1);

namespace AgencyAutomation\Automation\Blueprint\Types;

use AgencyAutomation\Automation\Blueprint\Blueprint;

/**
 * Landing page / micro-site blueprint.
 */
class LandingBlueprint extends Blueprint {

	/**
	 * Constructor.
	 */
	public function __construct() {
		parent::__construct(
			'landing',
			'Landing Page',
			'A conversion-focused landing page or micro-site with lead capture, testimonials, and a single CTA.'
		);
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
				'content'    => 'landing-hero',
				'template'   => 'front-page',
				'menu_order' => 1,
				'meta'       => [ '_wp_page_template' => 'template-landing.php' ],
			],
			[
				'slug'       => 'thank-you',
				'title'      => 'Thank You',
				'content'    => 'thank-you-message',
				'menu_order' => 2,
			],
			[
				'slug'       => 'privacy',
				'title'      => 'Privacy Policy',
				'content'    => 'privacy-content',
				'menu_order' => 3,
			],
		];
	}

	/**
	 * Get post types.
	 *
	 * @return array
	 */
	public function getPostTypes(): array {
		return [];
	}

	/**
	 * Get taxonomies.
	 *
	 * @return array
	 */
	public function getTaxonomies(): array {
		return [];
	}

	/**
	 * Get ACF field groups.
	 *
	 * @return array
	 */
	public function getAcfFieldGroups(): array {
		return [
			[
				'key'      => 'group_landing_hero',
				'title'    => 'Hero Section',
				'fields'   => [
					[
						'key'          => 'field_landing_hero_heading',
						'label'        => 'Hero Heading',
						'name'         => 'hero_heading',
						'type'         => 'text',
						'required'     => 1,
						'default_value' => 'Transform Your Business Today',
						'maxlength'    => 80,
					],
					[
						'key'          => 'field_landing_hero_subheading',
						'label'        => 'Hero Subheading',
						'name'         => 'hero_subheading',
						'type'         => 'textarea',
						'default_value' => 'Join thousands of satisfied customers who have already made the switch.',
						'maxlength'    => 200,
					],
					[
						'key'          => 'field_landing_cta_text',
						'label'        => 'Primary CTA Text',
						'name'         => 'cta_text',
						'type'         => 'text',
						'required'     => 1,
						'default_value' => 'Get Started Free',
						'maxlength'    => 40,
					],
					[
						'key'          => 'field_landing_cta_url',
						'label'        => 'Primary CTA Link',
						'name'         => 'cta_url',
						'type'         => 'text',
						'default_value' => '#signup',
						'placeholder'   => '#signup or https://...',
					],
					[
						'key'          => 'field_landing_hero_image',
						'label'        => 'Hero Image / Video URL',
						'name'         => 'hero_media',
						'type'         => 'image',
						'return_format' => 'url',
						'instructions'  => 'Hero image or thumbnail for background video.',
						'preview_size'  => 'large',
					],
					[
						'key'          => 'field_landing_hero_video',
						'label'        => 'Hero Background Video URL',
						'name'         => 'hero_video_url',
						'type'         => 'url',
						'instructions'  => 'Optional: MP4 video URL for the background.',
						'placeholder'   => 'https://example.com/hero.mp4',
					],
				],
				'location' => [
					[ [ 'param' => 'page', 'operator' => '==', 'value' => 'front_page' ] ],
				],
				'position' => 'normal',
				'style'    => 'seamless',
			],
			[
				'key'      => 'group_landing_features',
				'title'    => 'Features Section',
				'fields'   => [
					[
						'key'          => 'field_landing_features_heading',
						'label'        => 'Section Heading',
						'name'         => 'features_heading',
						'type'         => 'text',
						'default_value' => 'Why Choose Us',
					],
					[
						'key'          => 'field_landing_features',
						'label'        => 'Features',
						'name'         => 'features',
						'type'         => 'repeater',
						'min'          => 3,
						'max'          => 8,
						'layout'       => 'block',
						'sub_fields'   => [
							[
								'key'   => 'field_landing_feature_icon',
								'label' => 'Icon',
								'name'  => 'icon',
								'type'  => 'text',
								'placeholder' => 'dashicons-chart-bar',
							],
							[
								'key'   => 'field_landing_feature_title',
								'label' => 'Title',
								'name'  => 'title',
								'type'  => 'text',
								'required' => 1,
							],
							[
								'key'   => 'field_landing_feature_desc',
								'label' => 'Description',
								'name'  => 'description',
								'type'  => 'textarea',
								'rows'  => 3,
							],
						],
					],
				],
				'location' => [
					[ [ 'param' => 'page', 'operator' => '==', 'value' => 'front_page' ] ],
				],
				'position' => 'normal',
				'style'    => 'default',
			],
			[
				'key'      => 'group_landing_testimonials',
				'title'    => 'Testimonials Section',
				'fields'   => [
					[
						'key'          => 'field_landing_testimonials_heading',
						'label'        => 'Section Heading',
						'name'         => 'testimonials_heading',
						'type'         => 'text',
						'default_value' => 'What Our Customers Say',
					],
					[
						'key'          => 'field_landing_testimonials',
						'label'        => 'Testimonials',
						'name'         => 'testimonials',
						'type'         => 'repeater',
						'min'          => 1,
						'max'          => 6,
						'sub_fields'   => [
							[
								'key'   => 'field_landing_test_quote',
								'label' => 'Quote',
								'name'  => 'quote',
								'type'  => 'textarea',
								'required' => 1,
								'rows'  => 3,
							],
							[
								'key'   => 'field_landing_test_author',
								'label' => 'Author Name',
								'name'  => 'author',
								'type'  => 'text',
								'required' => 1,
							],
							[
								'key'   => 'field_landing_test_role',
								'label' => 'Author Title / Company',
								'name'  => 'role',
								'type'  => 'text',
							],
							[
								'key'   => 'field_landing_test_avatar',
								'label' => 'Author Photo',
								'name'  => 'avatar',
								'type'  => 'image',
								'preview_size' => 'thumbnail',
								'return_format' => 'url',
							],
							[
								'key'   => 'field_landing_test_rating',
								'label' => 'Rating',
								'name'  => 'rating',
								'type'  => 'select',
								'choices' => [
									'5' => '★★★★★',
									'4' => '★★★★☆',
									'3' => '★★★☆☆',
								],
							],
						],
					],
				],
				'location' => [
					[ [ 'param' => 'page', 'operator' => '==', 'value' => 'front_page' ] ],
				],
				'position' => 'normal',
				'style'    => 'default',
			],
			[
				'key'      => 'group_landing_cta',
				'title'    => 'Final CTA Section',
				'fields'   => [
					[
						'key'          => 'field_landing_final_cta_heading',
						'label'        => 'Heading',
						'name'         => 'final_cta_heading',
						'type'         => 'text',
						'required'     => 1,
						'default_value' => 'Ready to Get Started?',
					],
					[
						'key'          => 'field_landing_final_cta_subtext',
						'label'        => 'Subtext',
						'name'         => 'final_cta_subtext',
						'type'         => 'textarea',
						'default_value' => 'No credit card required. Start your free trial today.',
					],
					[
						'key'          => 'field_landing_final_cta_text',
						'label'        => 'Button Text',
						'name'         => 'final_cta_text',
						'type'         => 'text',
						'required'     => 1,
						'default_value' => 'Start Free Trial',
					],
					[
						'key'          => 'field_landing_final_cta_url',
						'label'        => 'Button Link',
						'name'         => 'final_cta_url',
						'type'         => 'text',
						'default_value' => '#signup',
					],
				],
				'location' => [
					[ [ 'param' => 'page', 'operator' => '==', 'value' => 'front_page' ] ],
				],
				'position' => 'normal',
				'style'    => 'seamless',
			],
			[
				'key'      => 'group_landing_footer',
				'title'    => 'Footer Settings',
				'fields'   => [
					[
						'key'          => 'field_landing_footer_text',
						'label'        => 'Footer Text',
						'name'         => 'footer_text',
						'type'         => 'textarea',
						'default_value' => '© 2026 Company Name. All rights reserved.',
					],
					[
						'key'          => 'field_landing_social_links',
						'label'        => 'Social Links',
						'name'         => 'social_links',
						'type'         => 'repeater',
						'max'          => 5,
						'sub_fields'   => [
							[
								'key'   => 'field_landing_social_platform',
								'label' => 'Platform',
								'name'  => 'platform',
								'type'  => 'select',
								'choices' => [
									'facebook'  => 'Facebook',
									'twitter'   => 'Twitter / X',
									'linkedin'  => 'LinkedIn',
									'instagram' => 'Instagram',
									'youtube'   => 'YouTube',
								],
							],
							[
								'key'   => 'field_landing_social_url',
								'label' => 'URL',
								'name'  => 'url',
								'type'  => 'url',
							],
						],
					],
				],
				'location' => [
					[ [ 'param' => 'page', 'operator' => '==', 'value' => 'front_page' ] ],
				],
				'position' => 'side',
				'style'    => 'default',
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
			[
				'slug'     => 'mailchimp-for-wp',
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
				'name'     => 'Landing Menu',
				'location' => 'primary',
				'items'    => [
					[ 'title' => 'Features', 'type' => 'custom', 'ref' => '#features' ],
					[ 'title' => 'Testimonials', 'type' => 'custom', 'ref' => '#testimonials' ],
					[ 'title' => 'Pricing', 'type' => 'custom', 'ref' => '#pricing' ],
					[ 'title' => 'FAQ', 'type' => 'custom', 'ref' => '#faq' ],
					[ 'title' => 'Get Started', 'type' => 'custom', 'ref' => '#signup' ],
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
			'show_on_front'   => 'page',
			'page_on_front'   => 'home',
			'blog_public'     => 1,
			'blogdescription' => '',
		] );
	}

	/**
	 * Get demo content.
	 *
	 * @return array
	 */
	public function getDemoContent(): array {
		return [
			'features'     => 6,
			'testimonials' => 3,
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
				'args'     => [ 'task' => 'create_contact_form' ],
			],
			[
				'hook'     => 'ai_after_site_generate',
				'priority' => 20,
				'args'     => [ 'task' => 'generate_demo_features' ],
			],
		];
	}
}
