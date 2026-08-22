<?php
/**
 * JSON parser with configurable field mapping.
 *
 * @package ContentSyndication\Parser
 */

namespace ContentSyndication\Parser;

use ContentSyndication\Contracts\ParserInterface;
use ContentSyndication\Exceptions\ParseException;

defined( 'ABSPATH' ) || exit;

/**
 * Parses JSON feeds into post arrays using dot-notation field mapping.
 *
 * @since 1.0.0
 */
class JsonParser implements ParserInterface {

	/**
	 * Maximum nesting depth for array access.
	 *
	 * @var int
	 */
	private int $max_depth;

	/**
	 * Constructor.
	 *
	 * @param int $max_depth Maximum array nesting depth.
	 */
	public function __construct( int $max_depth = 10 ) {
		$this->max_depth = $max_depth;
	}

	/**
	 * {@inheritDoc}
	 */
	public function parse( string $raw, array $field_mapping ): array {
		$data = json_decode( $raw, true );

		if ( JSON_ERROR_NONE !== json_last_error() ) {
			throw new ParseException(
				sprintf(
					/* translators: %s: JSON error message */
					__( 'JSON parse error: %s', 'content-syndication' ),
					json_last_error_msg()
				),
				0,
				null,
				substr( $raw, 0, 500 )
			);
		}

		// Normalize to a list of items.
		$items = $this->extract_item_list( $data, $field_mapping );

		if ( empty( $items ) ) {
			return array();
		}

		$posts = array();
		foreach ( $items as $index => $item ) {
			try {
				$post = $this->map_item_to_post( $item, $field_mapping, $index );
				if ( $post ) {
					$posts[] = $post;
				}
			} catch ( ParseException $e ) {
				// Skip malformed items; log downstream.
				continue;
			}
		}

		return $posts;
	}

	/**
	 * Extract the list of items from the decoded JSON.
	 *
	 * Supports:
	 * - Direct array: [{...}, {...}]
	 * - Wrapped: { "data": [...] }, { "items": [...] }, { "results": [...] }
	 * - Dot-notation path in field_mapping['_item_path']
	 *
	 * @param array $data          Decoded JSON.
	 * @param array $field_mapping Field mapping config.
	 *
	 * @return array List of item arrays.
	 */
	private function extract_item_list( array $data, array $field_mapping ): array {
		// Explicit item path takes precedence.
		if ( ! empty( $field_mapping['_item_path'] ) ) {
			$items = $this->dot_get( $data, $field_mapping['_item_path'] );
			return is_array( $items ) ? $items : array( $items );
		}

		// Direct array.
		if ( $this->is_indexed_array( $data ) ) {
			return $data;
		}

		// Common wrapper keys.
		foreach ( array( 'data', 'items', 'results', 'records', 'entries', 'posts', 'articles' ) as $key ) {
			if ( isset( $data[ $key ] ) && is_array( $data[ $key ] ) ) {
				return $data[ $key ];
			}
		}

		// Single item wrapped in an object.
		return array( $data );
	}

	/**
	 * Map a single data item to a WordPress post array.
	 *
	 * @param array $item          Item data.
	 * @param array $field_mapping Field mapping config.
	 * @param int   $index         Item index.
	 *
	 * @return array|null Post data or null if required fields missing.
	 */
	private function map_item_to_post( array $item, array $field_mapping, int $index ): ?array {
		$post = array();

		// Map fields using dot-notation.
		$field_map = $field_mapping['fields'] ?? $field_mapping;

		// Required: post_title.
		$title = $this->resolve_field( $item, $field_map, 'post_title', '' );
		if ( empty( $title ) ) {
			return null;
		}
		$post['post_title'] = sanitize_text_field( $title );

		// Map content.
		$post['post_content'] = $this->resolve_field( $item, $field_map, 'post_content', '' );

		// Optional fields.
		if ( $excerpt = $this->resolve_field( $item, $field_map, 'post_excerpt', '' ) ) {
			$post['post_excerpt'] = sanitize_textarea_field( $excerpt );
		}

		if ( $date = $this->resolve_field( $item, $field_map, 'post_date', '' ) ) {
			$post['post_date'] = gmdate( 'Y-m-d H:i:s', strtotime( $date ) );
			$post['post_date_gmt'] = get_gmt_from_date( $post['post_date'] );
		}

		if ( $slug = $this->resolve_field( $item, $field_map, 'post_name', '' ) ) {
			$post['post_name'] = sanitize_title( $slug );
		}

		// Meta fields.
		$meta = array();
		if ( ! empty( $field_map['_meta'] ) ) {
			foreach ( $field_map['_meta'] as $meta_key => $source_path ) {
				$value = $this->dot_get( $item, $source_path );
				if ( null !== $value ) {
					$meta[ sanitize_key( $meta_key ) ] = is_string( $value ) ? sanitize_text_field( $value ) : $value;
				}
			}
		}
		if ( ! empty( $meta ) ) {
			$post['meta_input'] = $meta;
		}

		// Featured image.
		if ( $image_url = $this->resolve_field( $item, $field_map, 'featured_image', '' ) ) {
			$post['featured_image_url'] = esc_url_raw( $image_url );
		}

		// Taxonomy mapping.
		if ( ! empty( $field_map['_tax'] ) ) {
			$tax_input = array();
			foreach ( $field_map['_tax'] as $taxonomy => $source_path ) {
				$terms = $this->dot_get( $item, $source_path );
				if ( is_string( $terms ) ) {
					$terms = array( $terms );
				}
				if ( is_array( $terms ) ) {
					$tax_input[ sanitize_key( $taxonomy ) ] = array_map( 'sanitize_text_field', $terms );
				}
			}
			if ( ! empty( $tax_input ) ) {
				$post['tax_input'] = $tax_input;
			}
		}

		// Store original source URL for dedup.
		if ( $source_url = $this->resolve_field( $item, $field_map, 'source_url', '' ) ) {
			$post['_csynd_source_url'] = esc_url_raw( $source_url );
		}

		return $post;
	}

	/**
	 * Resolve a field value from item data using the mapping config.
	 *
	 * Supports:
	 * - Direct key: "title"
	 * - Dot notation: "meta.source.title"
	 * - Template string: "Prefix: {{ title }}"
	 *
	 * @param array  $item      Item data.
	 * @param array  $field_map Field mapping.
	 * @param string $field     Target WP field name.
	 * @param mixed  $default   Default value.
	 *
	 * @return mixed
	 */
	private function resolve_field( array $item, array $field_map, string $field, $default = '' ) {
		if ( ! isset( $field_map[ $field ] ) ) {
			return $default;
		}

		$source = $field_map[ $field ];

		// Template string with {{ path }} placeholders.
		if ( is_string( $source ) && str_contains( $source, '{{' ) ) {
			return preg_replace_callback( '/\{\{(.+?)\}\}/', function ( $matches ) use ( $item ) {
				return $this->dot_get( $item, trim( $matches[1] ), '' );
			}, $source );
		}

		if ( is_string( $source ) ) {
			return $this->dot_get( $item, $source, $default );
		}

		return $default;
	}

	/**
	 * Get a value from a nested array using dot notation.
	 *
	 * @param array  $data    The array.
	 * @param string $path    Dot-separated path (e.g., "meta.source.title").
	 * @param mixed  $default Default value.
	 *
	 * @return mixed
	 */
	private function dot_get( array $data, string $path, $default = null ) {
		if ( '' === $path ) {
			return $default;
		}

		$current = $data;
		$segments = explode( '.', $path );
		$depth   = 0;

		foreach ( $segments as $segment ) {
			++$depth;
			if ( $depth > $this->max_depth ) {
				return $default;
			}

			if ( is_array( $current ) && array_key_exists( $segment, $current ) ) {
				$current = $current[ $segment ];
			} else {
				return $default;
			}
		}

		return $current;
	}

	/**
	 * Check if an array is indexed (sequential integers).
	 *
	 * @param array $arr Array to check.
	 *
	 * @return bool
	 */
	private function is_indexed_array( array $arr ): bool {
		if ( empty( $arr ) ) {
			return false;
		}
		return array_keys( $arr ) === range( 0, count( $arr ) - 1 );
	}
}
