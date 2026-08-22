<?php
/**
 * Schema Injector
 *
 * Automatically injects schema.org markup into WordPress pages and posts.
 * Runs on save_post to add schema type metadata, and on wp_head to
 * render JSON-LD. Auto-detects the most appropriate schema type based
 * on content, post type, and categories.
 *
 * @package AgencyAutomation\Schema
 * @since   1.0.0
 */

declare(strict_types=1);

namespace AgencyAutomation\Schema;

/**
 * Auto-injects schema markup into WordPress content.
 */
class SchemaInjector {

	/**
	 * Handle post save — detect schema type and store as meta.
	 *
	 * @param int     $post_id Post ID.
	 * @param \WP_Post $post   Post object.
	 * @param bool     $update Whether this is an existing post being updated.
	 */
	public static function onPostSave( int $post_id, \WP_Post $post, bool $update ): void {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}

		// Auto-detect schema type.
		$schemaType = SchemaGenerator::detectContentType( $post );
		update_post_meta( $post_id, '_schema_type', $schemaType );
		update_post_meta( $post_id, '_schema_generated', current_time( 'mysql' ) );

		// For FAQ pages, extract and store FAQ data.
		if ( 'FAQPage' === $schemaType ) {
			$questions = SchemaGenerator::faqPage( $post );
			if ( $questions && isset( $questions['mainEntity'] ) ) {
				$faqData = [];
				foreach ( $questions['mainEntity'] as $item ) {
					$faqData[] = [
						'question' => $item['name'] ?? '',
						'answer'   => $item['acceptedAnswer']['text'] ?? '',
					];
				}
				update_post_meta( $post_id, '_faq_data', $faqData );
			}
		}

		// Validate schema and log issues.
		self::validateSchema( $post_id, $schemaType );
	}

	/**
	 * Validate that the schema is complete and log missing fields.
	 *
	 * @param int    $post_id    Post ID.
	 * @param string $schemaType Detected schema type.
	 * @return array<int, string> Validation messages.
	 */
	public static function validateSchema( int $post_id, string $schemaType ): array {
		$issues = [];

		// Check for required post data.
		$post = get_post( $post_id );
		if ( ! $post ) {
			return [ 'Post not found' ];
		}

		if ( '' === $post->post_title ) {
			$issues[] = 'Missing headline/title';
		}

		if ( '' === $post->post_excerpt ) {
			$issues[] = 'Missing excerpt/description (important for schema)';
		}

		if ( ! has_post_thumbnail( $post_id ) && in_array( $schemaType, [ 'Article', 'BlogPosting', 'NewsArticle', 'Product' ], true ) ) {
			$issues[] = sprintf( 'No featured image set — schema image will be missing for type %s', $schemaType );
		}

		// Product-specific checks.
		if ( 'Product' === $schemaType ) {
			$price = get_post_meta( $post_id, 'product_price', true );
			if ( ! $price ) {
				$issues[] = 'Product has no price — Offer schema will be incomplete';
			}
		}

		if ( ! empty( $issues ) ) {
			update_post_meta( $post_id, '_schema_issues', $issues );
		}

		return $issues;
	}

	/**
	 * Manually set schema type for a post.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $type    Schema.org type.
	 * @return bool
	 */
	public static function setSchemaType( int $post_id, string $type ): bool {
		$valid = [ 'Article', 'BlogPosting', 'NewsArticle', 'Product', 'FAQPage', 'Recipe', 'Person', 'Event', 'Course', 'Book' ];
		if ( ! in_array( $type, $valid, true ) ) {
			return false;
		}
		return (bool) update_post_meta( $post_id, '_schema_type', $type );
	}

	/**
	 * Get the stored schema type for a post.
	 *
	 * @param int $post_id Post ID.
	 * @return string|null
	 */
	public static function getSchemaType( int $post_id ): ?string {
		$type = get_post_meta( $post_id, '_schema_type', true );
		return $type ?: null;
	}

	/**
	 * Get schema issues for a post.
	 *
	 * @param int $post_id Post ID.
	 * @return array<int, string>
	 */
	public static function getSchemaIssues( int $post_id ): array {
		$issues = get_post_meta( $post_id, '_schema_issues', true );
		return is_array( $issues ) ? $issues : [];
	}
}
