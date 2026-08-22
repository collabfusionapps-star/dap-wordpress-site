<?php
/**
 * Template Helper Functions
 *
 * Standalone helper functions used throughout the theme templates.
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
 * Retrieve a SVG icon from the theme's sprite sheet.
 *
 * @param string $icon  Icon name (without extension).
 * @param string $class Additional CSS classes.
 * @return string SVG markup or empty string.
 */
function get_svg_icon( string $icon, string $class = '' ): string {
	$sprite = MODERN_THEME_DIR . '/dist/icons.svg';

	if ( ! file_exists( $sprite ) ) {
		return '';
	}

	$class = $class ? "icon icon-{$icon} {$class}" : "icon icon-{$icon}";

	return sprintf(
		'<svg class="%s" aria-hidden="true" focusable="false" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2">
			<use href="%s#icon-%s" />
		</svg>',
		esc_attr( $class ),
		esc_url( MODERN_THEME_URL . '/dist/icons.svg' ),
		esc_attr( $icon )
	);
}

/**
 * Print an SVG icon.
 *
 * @param string $icon  Icon name.
 * @param string $class Additional CSS classes.
 */
function the_svg_icon( string $icon, string $class = '' ): void {
	echo get_svg_icon( $icon, $class ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
}

/**
 * Get a readable reading time for a block of content.
 *
 * @param string $content The content to measure.
 * @return string Human-readable reading time.
 */
function get_reading_time( string $content = '' ): string {
	if ( empty( $content ) ) {
		$content = get_the_content();
	}

	$word_count  = str_word_count( wp_strip_all_tags( $content ) );
	$minutes     = (int) ceil( $word_count / 200 );

	if ( $minutes < 1 ) {
		return __( '< 1 min read', 'modern-theme' );
	}

	/* translators: %d: number of minutes */
	return sprintf( _n( '%d min read', '%d min read', $minutes, 'modern-theme' ), $minutes );
}

/**
 * Get a hero / featured image URL, falling back to a generated gradient.
 *
 * @param int    $post_id Optional post ID. Defaults to current post.
 * @param string $size    Image size slug.
 * @return string Image URL.
 */
function get_hero_image( int $post_id = 0, string $size = 'full' ): string {
	if ( ! $post_id ) {
		$post_id = get_the_ID();
	}

	if ( has_post_thumbnail( $post_id ) ) {
		return (string) get_the_post_thumbnail_url( $post_id, $size );
	}

	// Return a placeholder URL.
	return 'https://placehold.co/1600x900/1e3a5f/ffffff?text=' . urlencode( get_the_title( $post_id ) );
}

/**
 * Check if a sidebar is active and has widgets.
 *
 * @param string $sidebar_id Sidebar ID.
 * @return bool
 */
function has_active_sidebar( string $sidebar_id ): bool {
	return is_active_sidebar( $sidebar_id );
}

/**
 * Get paginated posts for a custom query, with caching.
 *
 * @param array $args WP_Query arguments.
 * @return \WP_Query
 */
function get_cached_posts( array $args ): \WP_Query {
	$cache_key = 'modern_theme_query_' . md5( wp_json_encode( $args ) );
	$results   = get_transient( $cache_key );

	if ( false !== $results ) {
		return $results;
	}

	$query = new \WP_Query( $args );
	set_transient( $cache_key, $query, HOUR_IN_SECONDS );

	return $query;
}
