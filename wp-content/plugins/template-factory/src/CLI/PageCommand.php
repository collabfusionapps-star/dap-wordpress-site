<?php
/**
 * WP-CLI commands for page generation from templates.
 *
 * @package TemplateFactory\CLI
 * @since   1.0.0
 */

namespace WPAgency\TemplateFactory\CLI;

use WPAgency\TemplateFactory\Registry\TemplateRegistry;
use WPAgency\TemplateFactory\Generator\TemplateGenerator;
use WPAgency\TemplateFactory\Renderer\TemplateRenderer;

defined( 'ABSPATH' ) || exit;

/**
 * WP-CLI command: wp factory page <action>
 *
 * Generate and update pages from templates.
 *
 * ## EXAMPLE
 *
 *     wp factory page generate landing-page --count=3
 *     wp factory page update landing-page
 *
 * @since 1.0.0
 */
class PageCommand {

	/**
	 * Template registry instance.
	 *
	 * @var TemplateRegistry
	 */
	private TemplateRegistry $registry;

	/**
	 * Template generator instance.
	 *
	 * @var TemplateGenerator
	 */
	private TemplateGenerator $generator;

	/**
	 * Template renderer instance.
	 *
	 * @var TemplateRenderer
	 */
	private TemplateRenderer $renderer;

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 * @param TemplateRegistry  $registry  Template registry.
	 * @param TemplateGenerator $generator Template generator.
	 * @param TemplateRenderer  $renderer  Template renderer.
	 */
	public function __construct( TemplateRegistry $registry, TemplateGenerator $generator, TemplateRenderer $renderer ) {
		$this->registry  = $registry;
		$this->generator = $generator;
		$this->renderer  = $renderer;
	}

	/**
	 * Generate pages from a template.
	 *
	 * ## OPTIONS
	 *
	 * <template>
	 * : Template ID or slug.
	 *
	 * [--count=<count>]
	 * : Number of placeholder pages to generate. Default: 1.
	 *
	 * [--title-prefix=<prefix>]
	 * : Prefix for auto-generated page titles.
	 *
	 * [--pages=<file>]
	 * : JSON file with an array of page definitions (title, slug, content, meta).
	 *
	 * [--post-status=<status>]
	 * : Status for generated pages. Default: publish.
	 *
	 * ## EXAMPLES
	 *
	 *     wp factory page generate landing-page --count=3 --title-prefix="Campaign"
	 *     wp factory page generate services --pages=./service-pages.json --post-status=draft
	 *
	 * @since 1.0.0
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative flags.
	 * @return void
	 */
	public function generate( array $args, array $assoc_args ): void {
		$identifier = $args[0] ?? '';
		if ( empty( $identifier ) ) {
			\WP_CLI::error( __( 'Please provide a template ID or slug.', 'template-factory' ) );
		}

		$template = is_numeric( $identifier )
			? $this->registry->get( (int) $identifier )
			: $this->registry->get_by_slug( $identifier );

		if ( ! $template ) {
			\WP_CLI::error( sprintf( __( 'Template "%s" not found.', 'template-factory' ), $identifier ) );
		}

		\WP_CLI::line( sprintf( __( 'Generating pages from template: %s', 'template-factory' ), $template['name'] ) );

		$options = array(
			'post_status' => $assoc_args['post-status'] ?? 'publish',
			'post_author' => get_current_user_id(),
		);

		// Load custom page definitions from file.
		if ( ! empty( $assoc_args['pages'] ) ) {
			$pages_file = $assoc_args['pages'];
			if ( ! file_exists( $pages_file ) ) {
				\WP_CLI::error( sprintf( __( 'Pages file not found: %s', 'template-factory' ), $pages_file ) );
			}

			$pages = json_decode( file_get_contents( $pages_file ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			if ( empty( $pages ) || ! is_array( $pages ) ) {
				\WP_CLI::error( __( 'Invalid pages file: expected an array of page definitions.', 'template-factory' ) );
			}

			$results = array(
				'success'  => 0,
				'failed'   => 0,
				'page_ids' => array(),
				'errors'   => array(),
			);

			$progress = \WP_CLI\Utils\make_progress_bar( __( 'Generating pages', 'template-factory' ), count( $pages ) );

			foreach ( $pages as $page_def ) {
				try {
					$post_id = wp_insert_post( array(
						'post_title'   => $page_def['title'] ?? '',
						'post_content' => $page_def['content'] ?? '',
						'post_type'    => $page_def['post_type'] ?? 'page',
						'post_status'  => $options['post_status'],
						'post_author'  => $options['post_author'],
						'meta_input'   => array_merge(
							$page_def['meta'] ?? array(),
							array(
								'_tfactory_template_id' => $template['id'],
								'_tfactory_generated'   => current_time( 'mysql' ),
							)
						),
					), true );

					if ( is_wp_error( $post_id ) ) {
						$results['failed']++;
						$results['errors'][] = $post_id->get_error_message();
					} else {
						$results['success']++;
						$results['page_ids'][] = $post_id;
					}
				} catch ( \Exception $e ) {
					$results['failed']++;
					$results['errors'][] = $e->getMessage();
				}
				$progress->tick();
			}

			$progress->finish();

		} else {
			// Generate placeholder pages.
			$count = (int) ( $assoc_args['count'] ?? 1 );
			$count = min( max( $count, 1 ), 500 );

			$title_prefix = $assoc_args['title-prefix'] ?? $template['name'];

			$progress = \WP_CLI\Utils\make_progress_bar( __( 'Generating pages', 'template-factory' ), $count );

			$results = array( 'success' => 0, 'failed' => 0, 'page_ids' => array(), 'errors' => array() );

			for ( $i = 0; $i < $count; $i++ ) {
				$page_title = sprintf( '%s — Page %d', $title_prefix, $i + 1 );

				try {
					$post_id = wp_insert_post( array(
						'post_title'   => $page_title,
						'post_content' => $template['config']['page_template']['content'] ?? '',
						'post_type'    => $template['config']['page_template']['post_type'] ?? 'page',
						'post_status'  => $options['post_status'],
						'post_author'  => $options['post_author'],
						'meta_input'   => array(
							'_tfactory_template_id' => $template['id'],
							'_tfactory_generated'   => current_time( 'mysql' ),
						),
					), true );

					if ( is_wp_error( $post_id ) ) {
						$results['failed']++;
						$results['errors'][] = $post_id->get_error_message();
					} else {
						$results['success']++;
						$results['page_ids'][] = $post_id;
					}
				} catch ( \Exception $e ) {
					$results['failed']++;
					$results['errors'][] = $e->getMessage();
				}
				$progress->tick();
			}

			$progress->finish();
		}

		// Report results.
		\WP_CLI::success(
			sprintf(
				__( 'Generated %d pages (%d succeeded, %d failed).', 'template-factory' ),
				count( $results['page_ids'] ),
				$results['success'],
				$results['failed']
			)
		);

		if ( ! empty( $results['errors'] ) ) {
			foreach ( array_slice( $results['errors'], 0, 5 ) as $error ) {
				\WP_CLI::warning( $error );
			}
			if ( count( $results['errors'] ) > 5 ) {
				\WP_CLI::line( sprintf( __( '... and %d more error(s).', 'template-factory' ), count( $results['errors'] ) - 5 ) );
			}
		}
	}

	/**
	 * Update existing pages that were generated from the given template.
	 *
	 * ## OPTIONS
	 *
	 * <template>
	 * : Template ID or slug.
	 *
	 * [--dry-run]
	 * : Show what would change without making changes.
	 *
	 * [--fields=<fields>]
	 * : Comma-separated list of fields to update (title, content, meta).
	 *   Default: content.
	 *
	 * ## EXAMPLES
	 *
	 *     wp factory page update landing-page --dry-run
	 *     wp factory page update services --fields=content
	 *
	 * @since 1.0.0
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative flags.
	 * @return void
	 */
	public function update( array $args, array $assoc_args ): void {
		$identifier = $args[0] ?? '';
		if ( empty( $identifier ) ) {
			\WP_CLI::error( __( 'Please provide a template ID or slug.', 'template-factory' ) );
		}

		$template = is_numeric( $identifier )
			? $this->registry->get( (int) $identifier )
			: $this->registry->get_by_slug( $identifier );

		if ( ! $template ) {
			\WP_CLI::error( sprintf( __( 'Template "%s" not found.', 'template-factory' ), $identifier ) );
		}

		$dry_run  = ! empty( $assoc_args['dry-run'] );
		$fields   = ! empty( $assoc_args['fields'] ) ? explode( ',', $assoc_args['fields'] ) : array( 'content' );

		$pages = get_posts( array(
			'post_type'      => 'any',
			'posts_per_page' => -1,
			'meta_key'       => '_tfactory_template_id',
			'meta_value'     => (string) $template['id'],
			'fields'         => 'ids',
		) );

		if ( empty( $pages ) ) {
			\WP_CLI::warning( __( 'No pages found generated from this template.', 'template-factory' ) );
			return;
		}

		if ( $dry_run ) {
			\WP_CLI::line( sprintf( __( 'Would update %d page(s).', 'template-factory' ), count( $pages ) ) );
			\WP_CLI::line( sprintf( __( 'Fields to update: %s', 'template-factory' ), implode( ', ', $fields ) ) );
			return;
		}

		$progress = \WP_CLI\Utils\make_progress_bar( __( 'Updating pages', 'template-factory' ), count( $pages ) );
		$updated  = 0;

		foreach ( $pages as $page_id ) {
			$update_data = array( 'ID' => $page_id );

			if ( in_array( 'content', $fields, true ) ) {
				$update_data['post_content'] = $template['config']['page_template']['content'] ?? '';
			}

			if ( in_array( 'title', $fields, true ) ) {
				$update_data['post_title'] = $template['name'];
			}

			$result = wp_update_post( $update_data, true );
			if ( ! is_wp_error( $result ) ) {
				$updated++;
			}

			$progress->tick();
		}

		$progress->finish();
		\WP_CLI::success( sprintf( __( 'Updated %d page(s).', 'template-factory' ), $updated ) );
	}
}
