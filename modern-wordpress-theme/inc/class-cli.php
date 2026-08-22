<?php
/**
 * WP-CLI Commands Class
 *
 * Registers custom WP-CLI commands for common theme workflows:
 *   - `wp modern list-blocks`              — list registered ACF blocks
 *   - `wp modern clear-cache`              — clear theme caches
 *   - `wp modern create-project <title>`   — create a new project post
 *   - `wp modern generate-testimonials <n>` — generate sample testimonials
 *   - `wp modern export-data`              — export structured site data
 *   - `wp modern health-check`             — check theme requirements
 *
 * @package ModernTheme
 * @since   1.0.0
 */

declare(strict_types=1);

namespace ModernTheme;

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WP-CLI command handler.
 */
class CLI {

	/**
	 * Instance (singleton).
	 *
	 * @var self|null
	 */
	private static ?self $instance = null;

	/**
	 * Get singleton instance.
	 */
	public static function get_instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		$this->hooks();
	}

	/**
	 * Register hooks.
	 */
	private function hooks(): void {
		add_action( 'cli_init', [ $this, 'register_commands' ] );
	}

	/**
	 * Register WP-CLI commands using the modern API.
	 */
	public function register_commands(): void {
		if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
			return;
		}

		\WP_CLI::add_command( 'modern list-blocks', [ $this, 'cmd_list_blocks' ] );
		\WP_CLI::add_command( 'modern clear-cache', [ $this, 'cmd_clear_cache' ] );
		\WP_CLI::add_command( 'modern create-project', [ $this, 'cmd_create_project' ] );
		\WP_CLI::add_command( 'modern generate-testimonials', [ $this, 'cmd_generate_testimonials' ] );
		\WP_CLI::add_command( 'modern export-data', [ $this, 'cmd_export_data' ] );
		\WP_CLI::add_command( 'modern health-check', [ $this, 'cmd_health_check' ] );
	}

	// -----------------------------------------------------------------------
	// Command: wp modern list-blocks
	// -----------------------------------------------------------------------

	/**
	 * List all registered ACF blocks.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : Output format. Default: table.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 *   - csv
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp modern list-blocks
	 *     wp modern list-blocks --format=json
	 */
	public function cmd_list_blocks( array $args, array $assoc_args ): void {
		$blocks = [];

		if ( function_exists( 'acf_get_block_types' ) ) {
			$registered = acf_get_block_types();

			foreach ( $registered as $name => $block ) {
				$blocks[] = [
					'Name'   => $name,
					'Title'  => $block['title'] ?? '',
					'Active' => ! empty( $block['active'] ) ? 'Yes' : 'No',
				];
			}
		}

		if ( empty( $blocks ) ) {
			\WP_CLI::warning( 'No ACF blocks are currently registered.' );
			return;
		}

		\WP_CLI\Utils\format_items( $assoc_args['format'], $blocks, [ 'Name', 'Title', 'Active' ] );
	}

	// -----------------------------------------------------------------------
	// Command: wp modern clear-cache
	// -----------------------------------------------------------------------

	/**
	 * Clear theme-related caches.
	 *
	 * Clears: WP object cache, transient cache, and compiles CSS cache.
	 *
	 * ## EXAMPLES
	 *
	 *     wp modern clear-cache
	 */
	public function cmd_clear_cache( array $args, array $assoc_args ): void {
		global $wp_object_cache;

		// Clear WP object cache.
		if ( wp_using_ext_object_cache() && method_exists( $wp_object_cache, 'flush' ) ) {
			$wp_object_cache->flush();
		}

		// Delete theme transients.
		$transients = [
			'modern_theme_featured_projects',
			'modern_theme_testimonials_cache',
		];

		foreach ( $transients as $transient ) {
			delete_transient( $transient );
		}

		\WP_CLI::success( 'Theme caches cleared.' );
	}

	// -----------------------------------------------------------------------
	// Command: wp modern create-project
	// -----------------------------------------------------------------------

	/**
	 * Create a new project post.
	 *
	 * ## OPTIONS
	 *
	 * <title>
	 * : The project title.
	 *
	 * [--content=<content>]
	 * : Project description/content.
	 *
	 * [--type=<type>]
	 * : Project type slug (from project_type taxonomy).
	 *
	 * [--status=<status>]
	 * : Post status. Default: publish.
	 *
	 * ## EXAMPLES
	 *
	 *     wp modern create-project "E-commerce Redesign"
	 *     wp modern create-project "Mobile App" --content="..." --type=web-app --status=draft
	 */
	public function cmd_create_project( array $args, array $assoc_args ): void {
		$title = $args[0];

		$post_id = wp_insert_post(
			[
				'post_title'   => $title,
				'post_content' => $assoc_args['content'] ?? '',
				'post_type'    => 'project',
				'post_status'  => $assoc_args['status'] ?? 'publish',
			],
			true
		);

		if ( is_wp_error( $post_id ) ) {
			\WP_CLI::error( $post_id->get_error_message() );
		}

		if ( isset( $assoc_args['type'] ) ) {
			$term = term_exists( $assoc_args['type'], 'project_type' );
			if ( $term ) {
				wp_set_object_terms( $post_id, (int) $term['term_id'], 'project_type' );
			} else {
				\WP_CLI::warning( sprintf( 'Project type "%s" not found.', $assoc_args['type'] ) );
			}
		}

		\WP_CLI::success( sprintf( 'Project "%s" created (ID: %d).', $title, $post_id ) );
	}

	// -----------------------------------------------------------------------
	// Command: wp modern generate-testimonials
	// -----------------------------------------------------------------------

	/**
	 * Generate sample testimonials for testing.
	 *
	 * ## OPTIONS
	 *
	 * <count>
	 * : Number of testimonials to generate.
	 *
	 * ## EXAMPLES
	 *
	 *     wp modern generate-testimonials 5
	 */
	public function cmd_generate_testimonials( array $args, array $assoc_args ): void {
		$count = min( absint( $args[0] ), 50 );

		$names   = [ 'Alice Johnson', 'Bob Smith', 'Carol Williams', 'Dave Brown', 'Eve Davis' ];
		$companies = [ 'Acme Corp', 'TechStart', 'Webify', 'DataMind', 'CloudNine' ];
		$quotes  = [
			'Outstanding work! The team delivered beyond our expectations.',
			'Professional, timely, and incredibly skilled. Highly recommended.',
			'They transformed our online presence. Our traffic doubled within a month.',
			'A pleasure to work with from start to finish.',
			'Technical expertise combined with creative vision — a rare combination.',
		];

		$created = 0;

		for ( $i = 0; $i < $count; $i++ ) {
			$post_id = wp_insert_post(
				[
					'post_title'   => $names[ array_rand( $names ) ],
					'post_content' => $quotes[ array_rand( $quotes ) ],
					'post_type'    => 'testimonial',
					'post_status'  => 'publish',
				],
				true
			);

			if ( ! is_wp_error( $post_id ) ) {
				update_post_meta( $post_id, 'company', $companies[ array_rand( $companies ) ] );
				update_post_meta( $post_id, 'rating', wp_rand( 4, 5 ) );
				$created++;
			}
		}

		\WP_CLI::success( sprintf( 'Generated %d testimonials.', $created ) );
	}

	// -----------------------------------------------------------------------
	// Command: wp modern export-data
	// -----------------------------------------------------------------------

	/**
	 * Export structured site data as JSON.
	 *
	 * ## OPTIONS
	 *
	 * [--post-types=<post-types>]
	 * : Comma-separated list of post types to export. Default: post,project,testimonial.
	 *
	 * ## EXAMPLES
	 *
	 *     wp modern export-data
	 *     wp modern export-data --post-types=project,testimonial
	 */
	public function cmd_export_data( array $args, array $assoc_args ): void {
		$post_types = ! empty( $assoc_args['post-types'] )
			? explode( ',', $assoc_args['post-types'] )
			: [ 'post', 'project', 'testimonial' ];

		$data = [];

		foreach ( $post_types as $post_type ) {
			$posts = get_posts(
				[
					'post_type'      => trim( $post_type ),
					'posts_per_page' => -1,
					'post_status'    => 'publish',
				]
			);

			$items = [];

			foreach ( $posts as $post ) {
				$item = [
					'id'         => $post->ID,
					'title'      => get_the_title( $post ),
					'slug'       => $post->post_name,
					'date'       => $post->post_date,
					'excerpt'    => get_the_excerpt( $post ),
					'thumbnail'  => get_the_post_thumbnail_url( $post->ID, 'full' ),
					'permalink'  => get_permalink( $post ),
				];

				// Include taxonomies for projects.
				if ( 'project' === $post_type ) {
					$item['types'] = wp_get_post_terms( $post->ID, 'project_type', [ 'fields' => 'names' ] );
					$item['tags']  = wp_get_post_terms( $post->ID, 'project_tag', [ 'fields' => 'names' ] );
				}

				$items[] = $item;
			}

			$data[ $post_type ] = $items;
		}

		\WP_CLI::line( wp_json_encode( $data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) );
	}

	// -----------------------------------------------------------------------
	// Command: wp modern health-check
	// -----------------------------------------------------------------------

	/**
	 * Check theme requirements and configuration.
	 *
	 * ## EXAMPLES
	 *
	 *     wp modern health-check
	 */
	public function cmd_health_check( array $args, array $assoc_args ): void {
		$checks = [];

		// PHP version.
		$php_ok  = version_compare( PHP_VERSION, '8.1', '>=' );
		$checks[] = [
			'Check'   => 'PHP >= 8.1',
			'Status'  => $php_ok ? '✅ Pass' : '❌ Fail',
			'Notes'   => $php_ok ? PHP_VERSION : PHP_VERSION . ' — upgrade required',
		];

		// ACF Pro.
		$acf_ok  = function_exists( 'acf_register_block_type' ) || class_exists( 'ACF' );
		$checks[] = [
			'Check'   => 'ACF Pro active',
			'Status'  => $acf_ok ? '✅ Pass' : '⚠️  Warning',
			'Notes'   => $acf_ok ? 'Detected' : 'ACF blocks will not render',
		];

		// Composer autoloader.
		$composer_ok = file_exists( MODERN_THEME_DIR . '/vendor/autoload.php' );
		$checks[] = [
			'Check'   => 'Composer autoloader',
			'Status'  => $composer_ok ? '✅ Pass' : '⚠️  Warning',
			'Notes'   => $composer_ok ? 'Found' : 'Run `composer install`',
		];

		// Build assets.
		$dist_ok = file_exists( MODERN_THEME_DIR . '/dist/app.js' );
		$checks[] = [
			'Check'   => 'Built assets (dist/)',
			'Status'  => $dist_ok ? '✅ Pass' : '⚠️  Warning',
			'Notes'   => $dist_ok ? 'Found' : 'Run `npm run build`',
		];

		// WP-CLI available.
		$cli_ok = defined( 'WP_CLI' ) && WP_CLI;
		$checks[] = [
			'Check'   => 'WP-CLI context',
			'Status'  => $cli_ok ? '✅ Pass' : 'ℹ️  Info',
			'Notes'   => $cli_ok ? 'Running as WP-CLI command' : 'Not in WP-CLI context',
		];

		// Permalink structure.
		$permalink_ok = '' !== get_option( 'permalink_structure' );
		$checks[] = [
			'Check'   => 'Pretty permalinks',
			'Status'  => $permalink_ok ? '✅ Pass' : '⚠️  Warning',
			'Notes'   => $permalink_ok ? 'Enabled' : 'Set permalinks to something other than Plain',
		];

		\WP_CLI\Utils\format_items( 'table', $checks, [ 'Check', 'Status', 'Notes' ] );
	}
}
