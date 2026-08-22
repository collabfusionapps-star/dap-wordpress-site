<?php
/**
 * Blueprint Base Class
 *
 * Provides a structured definition for a site blueprint — a reusable
 * configuration template describing every aspect of a WordPress site:
 * pages, post types, taxonomies, ACF fields, plugins, theme, menus,
 * widgets, settings, roles, users, demo content, and post-install tasks.
 *
 * Blueprints are immutable after construction and can be serialized
 * for manifest generation or inspection via `wp ai blueprint list`.
 *
 * @package AgencyAutomation\Automation\Blueprint
 * @since   1.0.0
 */

declare(strict_types=1);

namespace AgencyAutomation\Automation\Blueprint;

/**
 * Abstract blueprint providing default implementations.
 */
abstract class Blueprint implements BlueprintInterface {

	/**
	 * Blueprint slug.
	 *
	 * @var string
	 */
	protected string $slug;

	/**
	 * Blueprint label.
	 *
	 * @var string
	 */
	protected string $label;

	/**
	 * Blueprint description.
	 *
	 * @var string
	 */
	protected string $description;

	/**
	 * Constructor.
	 *
	 * @param string $slug        Unique identifier.
	 * @param string $label       Human-readable name.
	 * @param string $description Short description.
	 */
	public function __construct( string $slug, string $label, string $description ) {
		$this->slug        = $slug;
		$this->label       = $label;
		$this->description = $description;
	}

	/**
	 * Get the slug.
	 *
	 * @return string
	 */
	public function getSlug(): string {
		return $this->slug;
	}

	/**
	 * Get the label.
	 *
	 * @return string
	 */
	public function getLabel(): string {
		return $this->label;
	}

	/**
	 * Get the description.
	 *
	 * @return string
	 */
	public function getDescription(): string {
		return $this->description;
	}

	/**
	 * Default memory limit.
	 *
	 * @return string
	 */
	public function getMemoryLimit(): string {
		return '256M';
	}

	/**
	 * Default: no custom post types.
	 *
	 * @return array
	 */
	public function getPostTypes(): array {
		return [];
	}

	/**
	 * Default: no custom taxonomies.
	 *
	 * @return array
	 */
	public function getTaxonomies(): array {
		return [];
	}

	/**
	 * Default: no ACF field groups.
	 *
	 * @return array
	 */
	public function getAcfFieldGroups(): array {
		return [];
	}

	/**
	 * Default theme uses the agency's modern theme.
	 *
	 * @return array{slug: string, source: string}
	 */
	public function getTheme(): array {
		return [
			'slug'   => 'modern-wordpress-theme',
			'source' => 'local',
		];
	}

	/**
	 * Default: no custom menus.
	 *
	 * @return array
	 */
	public function getMenus(): array {
		return [];
	}

	/**
	 * Default: no widgets.
	 *
	 * @return array
	 */
	public function getWidgets(): array {
		return [];
	}

	/**
	 * Default settings.
	 *
	 * @return array<string, mixed>
	 */
	public function getSettings(): array {
		return [
			'timezone_string'      => 'UTC',
			'date_format'          => 'F j, Y',
			'time_format'          => 'g:i a',
			'posts_per_page'       => 10,
			'show_on_front'        => 'posts',
			'page_on_front'        => 0,
			'page_for_posts'       => 0,
			'permalink_structure'  => '/%postname%/',
			'blogdescription'      => $this->label,
			'blog_public'          => 1,
			'thumbnail_size_w'     => 1200,
			'thumbnail_size_h'     => 628,
			'medium_size_w'        => 768,
			'medium_size_h'        => 0,
			'large_size_w'         => 1920,
			'large_size_h'         => 0,
			'uploads_use_yearmonth_folders' => 1,
		];
	}

	/**
	 * Default: no custom roles.
	 *
	 * @return array
	 */
	public function getRoles(): array {
		return [];
	}

	/**
	 * Default: admin-only.
	 *
	 * @return array
	 */
	public function getUsers(): array {
		return [];
	}

	/**
	 * Default: no post-install tasks.
	 *
	 * @return array
	 */
	public function getPostInstallTasks(): array {
		return [];
	}

	/**
	 * Default: no demo content.
	 *
	 * @return array
	 */
	public function getDemoContent(): array {
		return [];
	}

	/**
	 * Convert blueprint to a plain array.
	 *
	 * @return array<string, mixed>
	 */
	public function toArray(): array {
		return [
			'slug'              => $this->slug,
			'label'             => $this->label,
			'description'       => $this->description,
			'memory_limit'      => $this->getMemoryLimit(),
			'pages'             => $this->getPages(),
			'post_types'        => $this->getPostTypes(),
			'taxonomies'        => $this->getTaxonomies(),
			'acf_field_groups'  => $this->getAcfFieldGroups(),
			'plugins'           => $this->getPlugins(),
			'theme'             => $this->getTheme(),
			'menus'             => $this->getMenus(),
			'widgets'           => $this->getWidgets(),
			'settings'          => $this->getSettings(),
			'roles'             => $this->getRoles(),
			'users'             => $this->getUsers(),
			'post_install_tasks' => $this->getPostInstallTasks(),
			'demo_content'      => $this->getDemoContent(),
		];
	}
}
