<?php
/**
 * Schema Command
 *
 * WP-CLI commands for managing schema.org markup. Generate, validate,
 * clear, and inspect structured data for any post or across the site.
 *
 * ## USAGE
 *
 *     wp ai schema generate <post_id>
 *     wp ai schema validate <post_id>
 *     wp ai schema check-all
 *     wp ai schema type <post_id> <type>
 *
 * @package AgencyAutomation\Schema\Command
 * @since   1.0.0
 */

declare(strict_types=1);

namespace AgencyAutomation\Schema\Command;

use AgencyAutomation\Schema\SchemaGenerator;
use AgencyAutomation\Schema\SchemaInjector;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit;
}

/**
 * Manages schema.org structured data markup.
 */
class SchemaCommand {

	/**
	 * Generate and display schema JSON-LD for a post.
	 *
	 * ## OPTIONS
	 *
	 * <post_id>
	 * : The post ID to generate schema for.
	 *
	 * [--output=<output>]
	 * : Output format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 *   - html
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp ai schema generate 123
	 *     wp ai schema generate 123 --output=json
	 */
	public function generate( array $args, array $assoc_args ): void {
		$postId = (int) ( $args[0] ?? 0 );
		$output = $assoc_args['output'] ?? 'table';

		if ( 0 === $postId ) {
			\WP_CLI::error( 'A post ID is required.' );
		}

		$post = get_post( $postId );
		if ( ! $post ) {
			\WP_CLI::error( sprintf( 'Post %d not found.', $postId ) );
		}

		$schema = SchemaGenerator::forCurrentPost();

		if ( null === $schema ) {
			\WP_CLI::warning( 'No schema generated for this post.' );
			return;
		}

		if ( 'json' === $output ) {
			\WP_CLI::line( wp_json_encode( $schema, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) );
			return;
		}

		\WP_CLI::log( sprintf( 'Schema for: %s (ID: %d)', get_the_title( $post ), $postId ) );
		\WP_CLI::log( sprintf( 'Schema type: %s', $schema['@type'] ?? 'Unknown' ) );
		\WP_CLI::log( '' );

		$rows = [];
		foreach ( $schema as $key => $value ) {
			if ( is_array( $value ) ) {
				$rows[] = [ 'Key' => $key, 'Value' => wp_json_encode( $value, JSON_UNESCAPED_SLASHES ) ];
			} else {
				$rows[] = [ 'Key' => $key, 'Value' => (string) $value ];
			}
		}
		\WP_CLI\Utils\format_items( 'table', $rows, [ 'Key', 'Value' ] );
	}

	/**
	 * Validate schema markup for a post.
	 *
	 * ## OPTIONS
	 *
	 * <post_id>
	 * : The post ID to validate.
	 *
	 * ## EXAMPLES
	 *
	 *     wp ai schema validate 123
	 */
	public function validate( array $args, array $assoc_args ): void {
		$postId = (int) ( $args[0] ?? 0 );

		if ( 0 === $postId ) {
			\WP_CLI::error( 'A post ID is required.' );
		}

		$issues = SchemaInjector::getSchemaIssues( $postId );
		$type   = SchemaInjector::getSchemaType( $postId );

		if ( $type ) {
			\WP_CLI::log( sprintf( 'Schema type: %s', $type ) );
		} else {
			\WP_CLI::warning( 'No schema type set.' );
		}

		if ( empty( $issues ) ) {
			\WP_CLI::success( sprintf( 'Post %d schema is valid.', $postId ) );
		} else {
			\WP_CLI::warning( sprintf( 'Schema issues for post %d:', $postId ) );
			foreach ( $issues as $issue ) {
				\WP_CLI::log( sprintf( '  - %s', $issue ) );
			}
		}
	}

	/**
	 * Check schema coverage across all content.
	 *
	 * ## OPTIONS
	 *
	 * [--post-type=<post-type>]
	 * : Post type to check. Default: all public post types.
	 *
	 * ## EXAMPLES
	 *
	 *     wp ai schema check-all
	 *     wp ai schema check-all --post-type=post
	 */
	public function checkAll( array $args, array $assoc_args ): void {
		$postType = $assoc_args['post-type'] ?? get_post_types( [ 'public' => true ] );
		$postTypes = is_array( $postType ) ? $postType : [ $postType ];

		$total     = 0;
		$withSchema = 0;
		$issues    = 0;

		foreach ( $postTypes as $pt ) {
			$query = new \WP_Query( [
				'post_type'      => $pt,
				'post_status'    => 'publish',
				'posts_per_page' => 500,
				'fields'         => 'ids',
			] );

			if ( $query->have_posts() ) {
				foreach ( $query->posts as $pid ) {
					$total++;
					$type = SchemaInjector::getSchemaType( $pid );
					if ( $type ) {
						$withSchema++;
					}
					$postIssues = SchemaInjector::getSchemaIssues( $pid );
					if ( ! empty( $postIssues ) ) {
						$issues++;
					}
				}
			}
			wp_reset_postdata();
		}

		\WP_CLI::log( sprintf( 'Schema Coverage Report:' ) );
		\WP_CLI::log( sprintf( '  Total posts:     %d', $total ) );
		\WP_CLI::log( sprintf( '  With schema:     %d (%.1f%%)', $withSchema, $total > 0 ? $withSchema / $total * 100 : 0 ) );
		\WP_CLI::log( sprintf(  '  With issues:     %d', $issues ) );
		\WP_CLI::log( sprintf( '  Without schema:  %d', $total - $withSchema ) );
	}

	/**
	 * Set the schema type for a post.
	 *
	 * ## OPTIONS
	 *
	 * <post_id>
	 * : The post ID.
	 *
	 * <type>
	 * : Schema type: Article, BlogPosting, NewsArticle, Product, FAQPage, Recipe.
	 *
	 * ## EXAMPLES
	 *
	 *     wp ai schema type 123 Product
	 */
	public function type( array $args, array $assoc_args ): void {
		$postId = (int) ( $args[0] ?? 0 );
		$type   = $args[1] ?? '';

		if ( 0 === $postId || '' === $type ) {
			\WP_CLI::error( 'Usage: wp ai schema type <post_id> <type>' );
		}

		$result = SchemaInjector::setSchemaType( $postId, $type );
		if ( $result ) {
			\WP_CLI::success( sprintf( 'Schema type for post %d set to %s.', $postId, $type ) );
		} else {
			\WP_CLI::error( sprintf( 'Invalid schema type: %s. Valid: Article, BlogPosting, NewsArticle, Product, FAQPage, Recipe', $type ) );
		}
	}
}
