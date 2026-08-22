<?php
/**
 * Deduplication engine with strategy pattern.
 *
 * @package ContentSyndication\Deduplicator
 */

namespace ContentSyndication\Deduplicator;

use ContentSyndication\Models\Source;
use wpdb;

defined( 'ABSPATH' ) || exit;

/**
 * Manages duplicate detection for imported content.
 *
 * Supports two strategies:
 * - content_hash: SHA-256 hash of the post_content
 * - source_url:  Hash of the original source URL (stored in _csynd_source_url meta)
 *
 * @since 1.0.0
 */
class Deduplicator {

	/**
	 * WordPress database abstraction.
	 *
	 * @var wpdb
	 */
	private wpdb $wpdb;

	/**
	 * Hash table name.
	 *
	 * @var string
	 */
	private string $hash_table;

	/**
	 * Hash strategy instances.
	 *
	 * @var array<string, DedupStrategyInterface>
	 */
	private array $strategies;

	/**
	 * Constructor.
	 */
	public function __construct() {
		global $wpdb;
		$this->wpdb       = $wpdb;
		$this->hash_table = $wpdb->base_prefix . 'csynd_dedup_hashes';

		$this->strategies = array(
			'content_hash' => new ContentHashStrategy(),
			'source_url'   => new SourceUrlHashStrategy(),
		);
	}

	/**
	 * Check if content is a duplicate and register it if not.
	 *
	 * @param string $content   Content to check (post_content JSON or source URL).
	 * @param Source $source    The import source.
	 * @param int    $post_id   The post ID after insertion.
	 *
	 * @return bool True if duplicate, false if new.
	 */
	public function check_and_register( string $content, Source $source, int $post_id ): bool {
		$strategy = $this->get_strategy( $source->get_dedup_strategy() );

		if ( null === $strategy ) {
			return false;
		}

		$hash = $strategy->hash( $content, $source );

		if ( $this->is_duplicate( $hash, $source ) ) {
			return true;
		}

		$this->register_hash( $source->get_id(), $hash, $post_id );

		return false;
	}

	/**
	 * Check if content is a duplicate without registering it.
	 *
	 * Useful when you need to check before creating a post, then
	 * call check_and_register() after with the real post_id.
	 *
	 * @since 1.0.0
	 * @param string $content Content to check (post_content JSON or source URL).
	 * @param Source $source  The import source.
	 *
	 * @return bool True if duplicate, false if new.
	 */
	public function check_only( string $content, Source $source ): bool {
		$strategy = $this->get_strategy( $source->get_dedup_strategy() );

		if ( null === $strategy ) {
			return false;
		}

		$hash = $strategy->hash( $content, $source );

		return $this->is_duplicate( $hash, $source );
	}

	/**
	 * Check if a hash already exists within the given scope.
	 *
	 * @param string $hash   The hash value.
	 * @param Source $source The import source.
	 *
	 * @return bool
	 */
	private function is_duplicate( string $hash, Source $source ): bool {
		$table = $this->hash_table;

		if ( 'global' === $source->get_dedup_scope() ) {
			$count = $this->wpdb->get_var(
				$this->wpdb->prepare(
					"SELECT COUNT(*) FROM {$table} WHERE content_hash = %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$hash
				)
			);
		} else {
			$count = $this->wpdb->get_var(
				$this->wpdb->prepare(
					"SELECT COUNT(*) FROM {$table} WHERE source_id = %d AND content_hash = %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$source->get_id(),
					$hash
				)
			);
		}

		return (int) $count > 0;
	}

	/**
	 * Store a hash record.
	 *
	 * @param int    $source_id Source ID.
	 * @param string $hash      Hash value.
	 * @param int    $post_id   Post ID.
	 *
	 * @return void
	 */
	private function register_hash( int $source_id, string $hash, int $post_id ): void {
		$this->wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			$this->hash_table,
			array(
				'source_id'    => $source_id,
				'content_hash' => $hash,
				'post_id'      => $post_id,
				'created_at'   => current_time( 'mysql' ),
			),
			array( '%d', '%s', '%d', '%s' )
		);
	}

	/**
	 * Get the appropriate strategy instance.
	 *
	 * @param string $name Strategy name.
	 *
	 * @return DedupStrategyInterface|null
	 */
	private function get_strategy( string $name ): ?DedupStrategyInterface {
		return $this->strategies[ $name ] ?? null;
	}
}
