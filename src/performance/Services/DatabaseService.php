<?php
/**
 * Database Service
 *
 * Analyzes the WordPress database for performance issues: slow queries,
 * table overhead, missing indexes, autoloaded option bloat, transient
 * accumulation, and post meta bloat. Generates actionable recommendations.
 *
 * @package ModernTheme\Performance
 * @since   1.0.0
 */

declare(strict_types=1);

namespace ModernTheme\Performance\Services;

use ModernTheme\Performance\Report\Recommendation;

/**
 * Scans the WordPress database and recommends optimizations.
 */
class DatabaseService {

	/**
	 * Threshold in bytes before recommending autoload optimization.
	 *
	 * @var int
	 */
	private int $autoloadThreshold;

	/**
	 * Max number of transients before cleanup is recommended.
	 *
	 * @var int
	 */
	private int $transientThreshold;

	/**
	 * Max post revisions per post before cleanup is recommended.
	 *
	 * @var int
	 */
	private int $revisionThreshold;

	/**
	 * Constructor.
	 *
	 * @param int $autoloadThreshold  Optional. Autoload size threshold in bytes. Default 524288 (512KB).
	 * @param int $transientThreshold Optional. Max transients. Default 500.
	 * @param int $revisionThreshold  Optional. Max revisions per post. Default 10.
	 */
	public function __construct(
		int $autoloadThreshold = 524288,
		int $transientThreshold = 500,
		int $revisionThreshold = 10
	) {
		$this->autoloadThreshold  = $autoloadThreshold;
		$this->transientThreshold = $transientThreshold;
		$this->revisionThreshold  = $revisionThreshold;
	}

	/**
	 * Run a full database analysis.
	 *
	 * @return array<string, mixed> Analysis results.
	 */
	public function analyze(): array {
		global $wpdb;

		$results = [
			'tables'             => [],
			'autoloaded_options' => [],
			'transients'         => [],
			'revisions'          => [],
			'post_meta_bloat'    => [],
			'missing_indexes'    => [],
		];

		$results['tables']          = $this->analyzeTables( $wpdb );
		$results['autoloaded_options'] = $this->analyzeAutoloadedOptions( $wpdb );
		$results['transients']      = $this->analyzeTransients( $wpdb );
		$results['revisions']       = $this->analyzeRevisions( $wpdb );
		$results['post_meta_bloat']  = $this->analyzePostMetaBloat( $wpdb );
		$results['missing_indexes']  = $this->checkMissingIndexes( $wpdb );

		return $results;
	}

	/**
	 * Generate recommendations from the database analysis.
	 *
	 * @param array<string, mixed> $analysis Analysis results from self::analyze().
	 * @return array<int, Recommendation>
	 */
	public function generateRecommendations( array $analysis ): array {
		$recommendations = [];

		// Check table overhead.
		$totalOverhead = 0;
		foreach ( $analysis['tables'] as $table ) {
			$totalOverhead += $table['overhead_bytes'] ?? 0;
		}
		if ( $totalOverhead > 10485760 ) { // 10 MB.
			$recommendations[] = new Recommendation(
				'Optimize database tables with overhead',
				sprintf(
					'Database tables have %s of overhead. Running OPTIMIZE TABLE can reclaim disk space and improve performance.',
					$this->formatBytes( $totalOverhead )
				),
				Recommendation::IMPACT_MEDIUM,
				Recommendation::EFFORT_LOW,
				Recommendation::CATEGORY_DATABASE,
				[
					'Run `wp db optimize` to reclaim overhead space.',
					'Schedule weekly maintenance with `wp cron event` or a server cron job.',
					'Consider using InnoDB engine for all tables (check with `wp db tables`).',
				],
				5
			);
		}

		// Check autoloaded options.
		$autoloadData = $analysis['autoloaded_options'];
		$autoloadSize = $autoloadData['total_size_bytes'] ?? 0;
		if ( $autoloadSize > $this->autoloadThreshold ) {
			$recommendations[] = new Recommendation(
				'Reduce autoloaded options size',
				sprintf(
					'Autoloaded options total %s. Every pageload fetches all of these. Large autoload hurts TTFB.',
					$this->formatBytes( $autoloadSize )
				),
				Recommendation::IMPACT_HIGH,
				Recommendation::EFFORT_MEDIUM,
				Recommendation::CATEGORY_DATABASE,
				[
					'Identify large autoloaded options: `SELECT option_name, LENGTH(option_value) FROM wp_options WHERE autoload = "yes" ORDER BY LENGTH(option_value) DESC LIMIT 20`.',
					'Change non-essential options to `autoload="no"` using `wp option update <name> --autoload=no`.',
					'Review plugins that store large blobs in autoloaded options.',
					'Use transients or custom tables for large data instead.',
				],
				15,
				'ttfb'
			);
		}

		// Check transients.
		$transientData = $analysis['transients'];
		if ( $transientData['count'] > $this->transientThreshold ) {
			$recommendations[] = new Recommendation(
				'Clean up expired transients',
				sprintf(
					'The options table contains %d transients. Expired transients accumulate and bloat the database.',
					$transientData['count']
				),
				Recommendation::IMPACT_MEDIUM,
				Recommendation::EFFORT_LOW,
				Recommendation::CATEGORY_DATABASE,
				[
					'Run `wp transient delete --expired` to clear expired transients.',
					'Run `wp transient delete --all` to clear all transients (safer during low traffic).',
					'Install an object cache (Redis) to prevent transients hitting the database.',
				],
				5
			);
		}

		// Check revisions.
		$revisionData = $analysis['revisions'];
		if ( $revisionData['total_revisions'] > 0 ) {
			$averageRevisions = $revisionData['total_revisions'] / max( 1, $revisionData['posts_with_revisions'] );
			if ( $averageRevisions > $this->revisionThreshold ) {
				$recommendations[] = new Recommendation(
					'Limit post revisions',
					sprintf(
						'Average of %.1f revisions per post (total %d). Excessive revisions bloat wp_posts.',
						$averageRevisions,
						$revisionData['total_revisions']
					),
					Recommendation::IMPACT_LOW,
					Recommendation::EFFORT_LOW,
					Recommendation::CATEGORY_DATABASE,
					[
						sprintf( 'Add `define("WP_POST_REVISIONS", %d);` to wp-config.php.', $this->revisionThreshold ),
						'Remove existing excess revisions: `wp post delete $(wp db query "SELECT ID FROM wp_posts WHERE post_type=\'revision\' AND post_date < NOW() - INTERVAL 30 DAY" --skip-column-names) --force`.',
						'Schedule a monthly cleanup cron job.',
					],
					2
				);
			}
		}

		// Check post meta bloat.
		$metaBloat = $analysis['post_meta_bloat'];
		if ( $metaBloat['total_rows'] > 100000 ) {
			$recommendations[] = new Recommendation(
				'Optimize post meta storage',
				sprintf(
					'The postmeta table has %s rows across %d posts. Heavy meta queries slow down the site.',
					number_format_i18n( $metaBloat['total_rows'] ),
					$metaBloat['posts_with_meta']
				),
				Recommendation::IMPACT_MEDIUM,
				Recommendation::EFFORT_HIGH,
				Recommendation::CATEGORY_DATABASE,
				[
					'Review plugins that store excessive meta data (e.g., page builders, SEO plugins).',
					'Use `wp post meta list` to inspect meta keys with the most rows.',
					'Consider moving large meta data to a custom table for better indexing.',
					'Add an index on meta_key + post_id if missing.',
				],
				8
			);
		}

		// Check missing indexes.
		foreach ( $analysis['missing_indexes'] as $missing ) {
			$recommendations[] = new Recommendation(
				sprintf( 'Add missing index: %s', $missing['suggestion'] ),
				sprintf(
					'Table `%s` is missing an index for efficient queries. Full table scans slow down page loads.',
					$missing['table']
				),
				Recommendation::IMPACT_HIGH,
				Recommendation::EFFORT_MEDIUM,
				Recommendation::CATEGORY_DATABASE,
				[
					sprintf( 'Run: `ALTER TABLE %s ADD INDEX %s;`', $missing['table'], $missing['index_name'] ),
					'Test query performance before and after with EXPLAIN.',
					'Use a plugin like Query Monitor to identify slow queries.',
				],
				12
			);
		}

		return $recommendations;
	}

	/**
	 * Analyze database table health.
	 *
	 * @param \wpdb $wpdb WordPress database abstraction.
	 * @return array<int, array{name: string, engine: string, rows: int, overhead_bytes: int}>
	 */
	private function analyzeTables( \wpdb $wpdb ): array {
		$tables = $wpdb->get_results(
			$wpdb->prepare(
				'SHOW TABLE STATUS FROM `%s`',
				DB_NAME
			),
			ARRAY_A
		);

		// SHOW TABLE STATUS doesn't support prepare for DB_NAME; use raw.
		$tables = $wpdb->get_results( 'SHOW TABLE STATUS', ARRAY_A );

		if ( ! is_array( $tables ) ) {
			return [];
		}

		$wp_prefix = $wpdb->prefix;
		$results   = [];

		foreach ( $tables as $table ) {
			$name = $table['Name'] ?? '';
			if ( str_starts_with( $name, $wp_prefix ) ) {
				$results[] = [
					'name'           => $name,
					'engine'         => $table['Engine'] ?? 'Unknown',
					'rows'           => (int) ( $table['Rows'] ?? 0 ),
					'overhead_bytes'  => (int) ( $table['Data_free'] ?? 0 ),
				];
			}
		}

		return $results;
	}

	/**
	 * Analyze autoloaded options.
	 *
	 * @param \wpdb $wpdb WordPress database abstraction.
	 * @return array{total_size_bytes: int, options: array<int, array{name: string, size_bytes: int}>}
	 */
	private function analyzeAutoloadedOptions( \wpdb $wpdb ): array {
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT option_name, LENGTH(option_value) AS option_size
				FROM {$wpdb->options}
				WHERE autoload = 'yes'
				ORDER BY option_size DESC
				LIMIT 50"
			),
			ARRAY_A
		);

		$rows   = is_array( $rows ) ? $rows : [];
		$total  = 0;
		$opts   = [];

		foreach ( $rows as $row ) {
			$size   = (int) ( $row['option_size'] ?? 0 );
			$total += $size;
			$opts[] = [
				'name'      => $row['option_name'] ?? '',
				'size_bytes' => $size,
			];
		}

		return [
			'total_size_bytes' => $total,
			'options'           => $opts,
		];
	}

	/**
	 * Analyze transients.
	 *
	 * @param \wpdb $wpdb WordPress database abstraction.
	 * @return array{count: int, expired_count: int, sample: array<int, string>}
	 */
	private function analyzeTransients( \wpdb $wpdb ): array {
		$like = $wpdb->esc_like( '_transient_' ) . '%';
		$count = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE %s",
				$like
			)
		);

		$expired = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE %s AND option_value < UNIX_TIMESTAMP()",
				$wpdb->esc_like( '_transient_timeout_' ) . '%'
			)
		);

		$sample = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s ORDER BY RAND() LIMIT 10",
				$like
			)
		);

		return [
			'count'         => $count,
			'expired_count' => $expired,
			'sample'        => is_array( $sample ) ? $sample : [],
		];
	}

	/**
	 * Analyze post revisions.
	 *
	 * @param \wpdb $wpdb WordPress database abstraction.
	 * @return array{total_revisions: int, posts_with_revisions: int}
	 */
	private function analyzeRevisions( \wpdb $wpdb ): array {
		$total = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'revision'"
			)
		);

		$posts = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(DISTINCT post_parent) FROM {$wpdb->posts} WHERE post_type = 'revision'"
			)
		);

		return [
			'total_revisions'     => $total,
			'posts_with_revisions' => $posts,
		];
	}

	/**
	 * Analyze post meta bloat.
	 *
	 * @param \wpdb $wpdb WordPress database abstraction.
	 * @return array{total_rows: int, posts_with_meta: int, top_keys: array<int, array{meta_key: string, count: int}>}
	 */
	private function analyzePostMetaBloat( \wpdb $wpdb ): array {
		$total = (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->postmeta}" )
		);

		$posts = (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT COUNT(DISTINCT post_id) FROM {$wpdb->postmeta}" )
		);

		$topKeys = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT meta_key, COUNT(*) AS cnt
				FROM {$wpdb->postmeta}
				WHERE meta_key IS NOT NULL
				GROUP BY meta_key
				ORDER BY cnt DESC
				LIMIT 20"
			),
			ARRAY_A
		);

		return [
			'total_rows'     => $total,
			'posts_with_meta' => $posts,
			'top_keys'        => is_array( $topKeys ) ? $topKeys : [],
		];
	}

	/**
	 * Check for common missing indexes on WordPress core tables.
	 *
	 * @param \wpdb $wpdb WordPress database abstraction.
	 * @return array<int, array{table: string, index_name: string, suggestion: string}>
	 */
	private function checkMissingIndexes( \wpdb $wpdb ): array {
		$missing       = [];
		$suggestedIndexes = [
			"{$wpdb->postmeta}" => [
				[
					'columns'   => 'meta_key, post_id',
					'name'      => 'meta_key_post_id',
					'suggestion' => 'postmeta on (meta_key, post_id)',
				],
			],
			"{$wpdb->comments}" => [
				[
					'columns'   => 'comment_post_ID, comment_approved',
					'name'      => 'comment_post_approved',
					'suggestion' => 'comments on (comment_post_ID, comment_approved)',
				],
			],
		];

		foreach ( $suggestedIndexes as $table => $indexes ) {
			foreach ( $indexes as $index ) {
				if ( ! $this->indexExists( $wpdb, $table, $index['name'] ) ) {
					$missing[] = [
						'table'      => $table,
						'index_name' => $index['name'],
						'suggestion' => $index['suggestion'],
					];
				}
			}
		}

		return $missing;
	}

	/**
	 * Check if an index exists on a table.
	 *
	 * @param \wpdb  $wpdb      WordPress database abstraction.
	 * @param string $table     Table name.
	 * @param string $indexName Index name to check.
	 * @return bool True if the index exists.
	 */
	private function indexExists( \wpdb $wpdb, string $table, string $indexName ): bool {
		$indexes = $wpdb->get_results(
			$wpdb->prepare( "SHOW INDEX FROM `{$table}` WHERE Key_name = %s", $indexName ),
			ARRAY_A
		);
		return is_array( $indexes ) && count( $indexes ) > 0;
	}

	/**
	 * Format bytes into a human-readable string.
	 *
	 * @param int $bytes Number of bytes.
	 * @return string Formatted size (e.g., "1.5 MB").
	 */
	private function formatBytes( int $bytes ): string {
		if ( $bytes >= 1073741824 ) {
			return sprintf( '%.1f GB', $bytes / 1073741824 );
		}
		if ( $bytes >= 1048576 ) {
			return sprintf( '%.1f MB', $bytes / 1048576 );
		}
		if ( $bytes >= 1024 ) {
			return sprintf( '%.1f KB', $bytes / 1024 );
		}
		return sprintf( '%d B', $bytes );
	}
}
