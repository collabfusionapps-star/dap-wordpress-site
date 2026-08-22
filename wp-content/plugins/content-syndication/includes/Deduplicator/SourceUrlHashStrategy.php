<?php
/**
 * Source URL hash dedup strategy.
 *
 * @package ContentSyndication\Deduplicator
 */

namespace ContentSyndication\Deduplicator;

use ContentSyndication\Models\Source;

defined( 'ABSPATH' ) || exit;

/**
 * Hashes the original source URL to detect duplicates.
 *
 * Relies on the _csynd_source_url meta being set during import.
 *
 * @since 1.0.0
 */
class SourceUrlHashStrategy implements DedupStrategyInterface {

	/**
	 * {@inheritDoc}
	 */
	public function hash( string $content, Source $source ): string {
		// When checking before insert, content is the source URL.
		$url = trim( $content );

		if ( empty( $url ) ) {
			// Fall back to content hash if no URL available.
			return 'ch:' . hash( 'sha256', $content );
		}

		return 'su:' . hash( 'sha256', $url );
	}
}
