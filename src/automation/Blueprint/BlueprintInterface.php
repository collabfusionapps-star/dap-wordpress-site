<?php
/**
 * Blueprint Interface
 *
 * Defines the contract for site blueprints. Each blueprint represents a
 * business type (ecommerce, blog, corporate, membership, landing) and
 * encapsulates all decisions about site structure: pages to create,
 * content to generate, plugins to install, features to enable, and
 * post-install tasks to run.
 *
 * Blueprints are self-contained — they own their full site definition
 * and are serializable for manifest generation.
 *
 * @package AgencyAutomation\Automation\Blueprint
 * @since   1.0.0
 */

declare(strict_types=1);

namespace AgencyAutomation\Automation\Blueprint;

/**
 * Interface that all site blueprints must implement.
 */
interface BlueprintInterface {

	/**
	 * Get the unique slug identifying this blueprint type.
	 *
	 * @return string e.g. 'ecommerce', 'blog', 'corporate'.
	 */
	public function getSlug(): string;

	/**
	 * Get a human-readable label for this blueprint.
	 *
	 * @return string e.g. 'E-Commerce Site', 'Corporate Brochure'.
	 */
	public function getLabel(): string;

	/**
	 * Get a short description of what this blueprint creates.
	 *
	 * @return string
	 */
	public function getDescription(): string;

	/**
	 * Get the recommended PHP memory limit for this site type.
	 *
	 * @return string e.g. '256M', '512M'.
	 */
	public function getMemoryLimit(): string;

	/**
	 * Get the list of page slugs and their metadata to create.
	 *
	 * Each entry:
	 *   'slug'       => string          — page slug
	 *   'title'      => string          — page title
	 *   'template'   => ?string         — page template (null = default)
	 *   'content'    => ?string         — optional seed content or placeholder key
	 *   'featured'   => ?string         — optional featured image URL
	 *   'parent'     => ?string         — parent page slug
	 *   'menu_order' => int             — menu order
	 *   'meta'       => array<string, mixed> — additional meta fields
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function getPages(): array;

	/**
	 * Get the custom post types required by this blueprint.
	 *
	 * Each entry:
	 *   'slug'         => string
	 *   'singular'     => string
	 *   'plural'       => string
	 *   'supports'     => string[]
	 *   'public'       => bool
	 *   'has_archive'  => bool
	 *   'menu_icon'    => ?string
	 *   'description'  => ?string
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function getPostTypes(): array;

	/**
	 * Get the taxonomies required by this blueprint.
	 *
	 * Each entry:
	 *   'slug'         => string
	 *   'singular'     => string
	 *   'plural'       => string
	 *   'hierarchical' => bool
	 *   'post_types'   => string[]
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function getTaxonomies(): array;

	/**
	 * Get ACF field group configurations for this blueprint.
	 *
	 * Each entry is a full ACF field group array as accepted by
	 * acf_add_local_field_group(). Blueprint types define these
	 * statically rather than relying on database-managed groups.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function getAcfFieldGroups(): array;

	/**
	 * Get the list of WordPress plugins to install.
	 *
	 * Entries can be plugin slugs (from .org) or GitHub/URL references:
	 *   'slug'          => string
	 *   'source'        => 'wordpress.org'|'github'|'url'|'local'
	 *   'url'           => ?string       — for 'url' or 'github' sources
	 *   'activate'      => bool          — activate after install
	 *   'config_hook'   => ?string       — optional callback for config
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function getPlugins(): array;

	/**
	 * Get the theme to install and activate.
	 *
	 * @return array{slug: string, source: string, url?: string}
	 */
	public function getTheme(): array;

	/**
	 * Get menu structure to create.
	 *
	 * Each entry:
	 *   'name'     => string   — menu name
	 *   'location' => string   — theme location slug
	 *   'items'    => array<int, array{title: string, type: string, ref?: string}>
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function getMenus(): array;

	/**
	 * Get widget area assignments.
	 *
	 * @return array<string, array<int, array{widget: string, settings: array}>>
	 */
	public function getWidgets(): array;

	/**
	 * Get the site settings / customizer overrides.
	 *
	 * @return array<string, mixed>
	 */
	public function getSettings(): array;

	/**
	 * Get user roles to create.
	 *
	 * Each entry:
	 *   'role'   => string
	 *   'name'   => string
	 *   'capabilities' => array<string, bool>
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function getRoles(): array;

	/**
	 * Get initial users to create.
	 *
	 * Each entry:
	 *   'username' => string
	 *   'email'    => string
	 *   'role'     => string
	 *   'password' => ?string   — null = generated
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function getUsers(): array;

	/**
	 * Get post-install automation tasks unique to this blueprint.
	 *
	 * Each entry:
	 *   'hook'     => string   — the action/task name
	 *   'priority' => int      — execution order
	 *   'args'     => array    — arguments passed to handler
	 *
	 * @return array<int, array{hook: string, priority: int, args: array}>
	 */
	public function getPostInstallTasks(): array;

	/**
	 * Get demo content configuration: sample posts, products, etc.
	 *
	 * @return array<string, mixed>
	 */
	public function getDemoContent(): array;

	/**
	 * Convert the blueprint to a plain array for export / manifest.
	 *
	 * @return array<string, mixed>
	 */
	public function toArray(): array;
}
