<?php
/**
 * Dedup strategy interface.
 *
 * @package ContentSyndication\Deduplicator
 */

namespace ContentSyndication\Deduplicator;

use ContentSyndication\Models\Source;

defined( 'ABSPATH' ) || exit;

/**
 * Contract for deduplication hashing strategies.
 */
interface DedupStrategyInterface {

	/**
	 * Generate a hash for dedup comparison.
	 *
	 * @param string $content The content to hash (raw text or URL).
	 * @param Source $source  The import source for context.
	 *
	 * @return string Hash string.
	 */
	public function hash( string $content, Source $source ): string;
}
