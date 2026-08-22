<?php
/**
 * Blog Blueprint
 *
 * Content-focused blog blueprint with article categories, tags,
 * author pages, newsletter integration, and reading-optimized settings.
 *
 * @package AgencyAutomation\Automation\Blueprint\Types
 * @since   1.0.0
 */

declare(strict_types=1);

namespace AgencyAutomation\Automation\Blueprint\Types;

use AgencyAutomation\Automation\Blueprint\Blueprint;

/**
 * Blog / content site blueprint.
 */
class BlogBlueprint extends Blueprint {

	/**
	 * Constructor.
	 */
	public function __construct() {
		parent::__construct(
			'blog',
			'Blog / Content Site',
			'A content-optimized blog with categories, tags, author archives, and newsletter integration.'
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
				'content'    => 'welcome-hero',
				'template'   => 'front-page',
				'menu_order' => 1,
				'meta'       => [ '_wp_page_template' => 'template-blog-home.php' ],
			],
			[
				'slug'       => 'about',
				'title'      => 'About',
				'content'    => 'about-author',
				'menu_order' => 2,
			],
			[
				'slug'       => 'blog',
				'title'      => 'Articles',
				'content'    => 'blog-archive',
				'menu_order' => 3,
			],
			[
				'slug'       => 'categories',
				'title'      => 'Categories',
				'content'    => 'category-listing',
				'menu_order' => 4,
			],
			[
				'slug'       => 'newsletter',
				'title'      => 'Newsletter',
				'content'    => 'newsletter-signup',
				'menu_order' => 5,
			],
			[
				'slug'       => 'contact',
				'title'      => 'Contact',
				'content'    => 'contact-form',
				'menu_order' => 6,
				'meta'       => [ '_wp_page_template' => 'template-contact.php' ],
			],
			[
				'slug'       => 'privacy',
				'title'      => 'Privacy Policy',
				'content'    => 'privacy-content',
				'menu_order' => 7,
			],
			[
				'slug'       => 'advertise',
				'title'      => 'Advertise With Us',
				'content'    => 'advertise-info',
				'menu_order' => 8,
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
				'slug'        => 'post',
				'singular'    => 'Article',
				'plural'      => 'Articles',
				'supports'    => [ 'title', 'editor', 'thumbnail', 'excerpt', 'author', 'comments', 'custom-fields' ],
				'public'      => true,
				'has_archive' => true,
				'description' => 'Blog articles and content posts.',
				'rewrite'     => [ 'slug' => 'blog', 'with_front' => true ],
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
				'slug'         => 'category',
				'singular'     => 'Category',
				'plural'       => 'Categories',
				'hierarchical' => true,
				'post_types'   => [ 'post' ],
			],
			[
				'slug'         => 'post_tag',
				'singular'     => 'Tag',
				'plural'       => 'Tags',
				'hierarchical' => false,
				'post_types'   => [ 'post' ],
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
				'key'      => 'group_blog_article',
				'title'    => 'Article Settings',
				'fields'   => [
					[
						'key'          => 'field_article_subtitle',
						'label'        => 'Subtitle',
						'name'         => 'article_subtitle',
						'type'         => 'text',
						'placeholder'  => 'A compelling subtitle for the article',
						'maxlength'    => 200,
					],
					[
						'key'          => 'field_article_read_time',
						'label'        => 'Reading Time (minutes)',
						'name'         => 'read_time',
						'type'         => 'number',
						'min'          => 1,
						'max'          => 60,
						'default_value' => 5,
					],
					[
						'key'          => 'field_article_series',
						'label'        => 'Article Series',
						'name'         => 'article_series',
						'type'         => 'taxonomy',
						'taxonomy'     => 'category',
						'field_type'   => 'select',
						'allow_null'   => true,
						'return_format' => 'object',
					],
					[
						'key'          => 'field_article_featured',
						'label'        => 'Featured Article',
						'name'         => 'featured_article',
						'type'         => 'true_false',
						'ui'           => 1,
						'message'      => 'Pin this article to the featured section',
					],
					[
						'key'          => 'field_article_disable_ads',
						'label'        => 'Disable Ads',
						'name'         => 'disable_ads',
						'type'         => 'true_false',
						'ui'           => 1,
						'message'      => 'Hide advertisements on this article',
					],
				],
				'location' => [
					[ [ 'param' => 'post_type', 'operator' => '==', 'value' => 'post' ] ],
				],
				'position' => 'side',
				'style'    => 'default',
			],
			[
				'key'      => 'group_blog_hero',
				'title'    => 'Homepage Hero',
				'fields'   => [
					[
						'key'          => 'field_blog_hero_heading',
						'label'        => 'Hero Heading',
						'name'         => 'hero_heading',
						'type'         => 'text',
						'default_value' => 'Thoughts & Ideas',
						'maxlength'    => 100,
					],
					[
						'key'          => 'field_blog_hero_subtext',
						'label'        => 'Hero Subtext',
						'name'         => 'hero_subtext',
						'type'         => 'textarea',
						'default_value' => 'Exploring ideas at the intersection of technology, design, and business.',
					],
					[
						'key'          => 'field_blog_hero_featured',
						'label'        => 'Featured Post',
						'name'         => 'featured_post',
						'type'         => 'post_object',
						'post_type'    => [ 'post' ],
						'return_format' => 'id',
						'allow_null'   => true,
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
				'slug'     => 'mailchimp-for-wp',
				'source'   => 'wordpress.org',
				'activate' => true,
			],
			[
				'slug'     => 'disqus-comment-system',
				'source'   => 'wordpress.org',
				'activate' => false,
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
					[ 'title' => 'Articles', 'type' => 'page', 'ref' => 'blog' ],
					[ 'title' => 'Categories', 'type' => 'page', 'ref' => 'categories' ],
					[ 'title' => 'About', 'type' => 'page', 'ref' => 'about' ],
					[ 'title' => 'Newsletter', 'type' => 'page', 'ref' => 'newsletter' ],
					[ 'title' => 'Contact', 'type' => 'page', 'ref' => 'contact' ],
				],
			],
			[
				'name'     => 'Footer Menu',
				'location' => 'footer',
				'items'    => [
					[ 'title' => 'About', 'type' => 'page', 'ref' => 'about' ],
					[ 'title' => 'Advertise', 'type' => 'page', 'ref' => 'advertise' ],
					[ 'title' => 'Contact', 'type' => 'page', 'ref' => 'contact' ],
					[ 'title' => 'Privacy Policy', 'type' => 'page', 'ref' => 'privacy' ],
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
			'show_on_front'        => 'page',
			'page_on_front'        => 'home',
			'page_for_posts'       => 'blog',
			'posts_per_page'       => 12,
			'posts_per_rss'        => 20,
			'rss_use_excerpt'      => 1,
			'blogdescription'      => 'Insights and ideas on technology, design, and business.',
			'default_comment_status' => 'open',
			'comments_per_page'    => 50,
			'thread_comments'      => 1,
			'thread_comments_depth' => 3,
			'require_name_email'   => 1,
			'show_avatars'         => 1,
			'avatar_default'       => 'mystery',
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
				'role'         => 'author',
				'name'         => 'Author',
				'capabilities' => [
					'read'           => true,
					'edit_posts'     => true,
					'publish_posts'  => true,
					'delete_posts'   => true,
					'upload_files'   => true,
				],
			],
			[
				'role'         => 'contributor',
				'name'         => 'Contributor',
				'capabilities' => [
					'read'          => true,
					'edit_posts'    => true,
					'delete_posts'  => true,
					'upload_files'  => false,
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
				'username' => 'editor',
				'email'    => 'editor@example.com',
				'role'     => 'editor',
				'password' => null,
			],
			[
				'username' => 'author1',
				'email'    => 'author@example.com',
				'role'     => 'author',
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
			'blog_posts'  => 20,
			'categories'  => [
				'Technology',
				'Design',
				'Business',
				'Productivity',
				'Tutorials',
				'News',
			],
			'comments'    => true,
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
				'args'     => [ 'task' => 'create_categories' ],
			],
			[
				'hook'     => 'ai_after_site_generate',
				'priority' => 20,
				'args'     => [ 'task' => 'generate_blog_posts' ],
			],
			[
				'hook'     => 'ai_after_site_generate',
				'priority' => 30,
				'args'     => [ 'task' => 'setup_mailchimp' ],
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
					'widget'   => 'search',
					'settings' => [ 'title' => 'Search' ],
				],
				[
					'widget'   => 'recent-posts',
					'settings' => [ 'title' => 'Recent Posts', 'number' => 6 ],
				],
				[
					'widget'   => 'categories',
					'settings' => [ 'title' => 'Categories' ],
				],
				[
					'widget'   => 'tag_cloud',
					'settings' => [ 'title' => 'Tags' ],
				],
				[
					'widget'   => 'mailchimp',
					'settings' => [ 'title' => 'Subscribe' ],
				],
			],
		];
	}
}
