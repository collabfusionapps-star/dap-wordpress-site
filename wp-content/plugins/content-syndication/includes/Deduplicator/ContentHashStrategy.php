<?php
/**
 * Content hash dedup strategy.
 *
 * @package ContentSyndication\Deduplicator
 */

namespace ContentSyndication\Deduplicator;

use ContentSyndication\Models\Source;

defined( 'ABSPATH' ) || exit;

/**
 * Hashes the post_content to detect identical content.
 *
 * Useful when the same article may appear in multiple feeds with different URLs.
 *
 * @since 1.0.0
 */
class ContentHashStrategy implements DedupStrategyInterface {

	/**
	 * {@inheritDoc}
	 */
	public function hash( string $content, Source $source ): string {
		$normalized = wp_strip_all_tags( $content, true );
		$normalized = preg_replace( '/\s+/', ' ', $normalized );
		$normalized = trim( $normalized );

		return 'ch:' . hash( 'sha256', $normalized );
	}
}
