<?php
/**
 * Post factory.
 *
 * @package ContentSyndication\Post
 */

namespace ContentSyndication\Post;

use ContentSyndication\Exceptions\PostInsertException;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Creates and updates WordPress posts from syndicated data.
 *
 * @since 1.0.0
 */
class PostFactory {

	/**
	 * Insert or update a post from parsed data.
	 *
	 * @param array $post_data Post data array (post_title, post_content, etc.).
	 * @param int   $source_id Source ID for meta tracking.
	 *
	 * @return int Post ID.
	 *
	 * @throws PostInsertException On failure.
	 */
	public function create( array $post_data, int $source_id ): int {
		$defaults = array(
			'post_type'   => 'post',
			'post_status' => 'draft',
			'post_author' => 0,
			'meta_input'  => array(),
		);

		$post_data = array_merge( $defaults, $post_data );

		// Strip internal keys.
		$featured_image_url = $post_data['featured_image_url'] ?? '';
		$source_url         = $post_data['_csynd_source_url'] ?? '';
		unset( $post_data['featured_image_url'], $post_data['_csynd_source_url'] );

		// Track syndication meta.
		$post_data['meta_input']['_csynd_source_id']   = (int) $source_id;
		$post_data['meta_input']['_csynd_imported_at'] = current_time( 'mysql' );

		if ( $source_url ) {
			$post_data['meta_input']['_csynd_source_url'] = $source_url;
		}

		// Sanitize tax_input — WordPress expects integer term IDs or term names.
		$tax_input = array();
		if ( ! empty( $post_data['tax_input'] ) && is_array( $post_data['tax_input'] ) ) {
			$tax_input = $post_data['tax_input'];
		}
		unset( $post_data['tax_input'] );

		// Remove empty meta.
		if ( ! empty( $post_data['meta_input'] ) ) {
			$post_data['meta_input'] = array_filter( $post_data['meta_input'] );
		}

		$post_id = wp_insert_post( $post_data, true );

		if ( is_wp_error( $post_id ) ) {
			throw new PostInsertException(
				esc_html( $post_id->get_error_message() ),
				(int) $post_id->get_error_code(),
				null,
				$post_id->get_error_data()
			);
		}

		// Assign taxonomies.
		if ( ! empty( $tax_input ) ) {
			foreach ( $tax_input as $taxonomy => $terms ) {
				if ( taxonomy_exists( $taxonomy ) && is_array( $terms ) ) {
					$term_ids = array();
					foreach ( $terms as $term ) {
						$existing = term_exists( $term, $taxonomy );
						if ( $existing && isset( $existing['term_id'] ) ) {
							$term_ids[] = (int) $existing['term_id'];
						} else {
							$created = wp_insert_term( $term, $taxonomy );
							if ( ! is_wp_error( $created ) && isset( $created['term_id'] ) ) {
								$term_ids[] = (int) $created['term_id'];
							}
						}
					}
					if ( ! empty( $term_ids ) ) {
						wp_set_post_terms( $post_id, $term_ids, $taxonomy );
					}
				}
			}
		}

		// Sideload featured image.
		if ( $featured_image_url ) {
			$this->set_featured_image( $post_id, $featured_image_url );
		}

		return $post_id;
	}

	/**
	 * Sideload an image from a URL and set as featured image.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $image_url Image URL.
	 *
	 * @return int|false Attachment ID on success, false on failure.
	 */
	private function set_featured_image( int $post_id, string $image_url ) {
		// Skip if the post already has a featured image.
		if ( has_post_thumbnail( $post_id ) ) {
			return false;
		}

		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$attachment_id = media_sideload_image( $image_url, $post_id, null, 'id' );

		if ( is_wp_error( $attachment_id ) ) {
			return false;
		}

		set_post_thumbnail( $post_id, $attachment_id );

		return $attachment_id;
	}
}
