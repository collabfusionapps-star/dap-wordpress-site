<?php
/**
 * Metrics Store
 *
 * Persistent storage for historical performance metrics using WordPress
 * options API. Stores snapshots of key metrics keyed by date for trend
 * analysis and monitoring dashboards.
 *
 * @package ModernTheme\Performance
 * @since   1.0.0
 */

declare(strict_types=1);

namespace ModernTheme\Performance\Data;

/**
 * Stores and retrieves historical performance metrics.
 */
class MetricsStore {

	/**
	 * Option key prefix for stored metrics.
	 *
	 * @var string
	 */
	private string $optionPrefix;

	/**
	 * Maximum number of historical snapshots to retain.
	 *
	 * @var int
	 */
	private int $maxHistory;

	/**
	 * Constructor.
	 *
	 * @param string $optionPrefix Optional. Option key prefix. Default 'perf_metrics_'.
	 * @param int    $maxHistory   Optional. Max snapshots to retain. Default 90.
	 */
	public function __construct(
		string $optionPrefix = 'perf_metrics_',
		int $maxHistory = 90
	) {
		$this->optionPrefix = $optionPrefix;
		$this->maxHistory   = max( 1, $maxHistory );
	}

	/**
	 * Save a metrics snapshot for a given URL.
	 *
	 * @param string               $url     The URL the metrics belong to.
	 * @param array<string, mixed> $metrics Associative array of metric key => value.
	 * @return bool True on success.
	 */
	public function saveSnapshot( string $url, array $metrics ): bool {
		$key    = $this->getOptionKey( $url );
		$data   = get_option( $key, [] );
		$data[] = [
			'timestamp' => current_time( 'c' ),
			'metrics'   => $metrics,
		];

		// Trim to max history.
		if ( count( $data ) > $this->maxHistory ) {
			$data = array_slice( $data, -$this->maxHistory, $this->maxHistory );
		}

		return update_option( $key, $data, false );
	}

	/**
	 * Retrieve all metric snapshots for a given URL.
	 *
	 * @param string $url The URL to retrieve metrics for.
	 * @return array<int, array{timestamp: string, metrics: array<string, mixed>}>
	 */
	public function getSnapshots( string $url ): array {
		$data = get_option( $this->getOptionKey( $url ), [] );
		return is_array( $data ) ? $data : [];
	}

	/**
	 * Get the latest snapshot for a URL.
	 *
	 * @param string $url The URL to retrieve the latest snapshot for.
	 * @return array{timestamp: string, metrics: array<string, mixed>}|null
	 */
	public function getLatestSnapshot( string $url ): ?array {
		$snapshots = $this->getSnapshots( $url );
		if ( empty( $snapshots ) ) {
			return null;
		}
		return $snapshots[ count( $snapshots ) - 1 ];
	}

	/**
	 * Get a trend (latest N values for a specific metric key) for a URL.
	 *
	 * @param string $url       The URL.
	 * @param string $metricKey The metric key to extract.
	 * @param int    $limit     Optional. Number of most recent values. Default 10.
	 * @return array<int, array{timestamp: string, value: mixed}>
	 */
	public function getTrend( string $url, string $metricKey, int $limit = 10 ): array {
		$snapshots = $this->getSnapshots( $url );
		$trend     = [];

		// Take from the end (most recent) up to $limit.
		$snapshots = array_slice( $snapshots, -$limit, $limit );

		foreach ( $snapshots as $snapshot ) {
			if ( array_key_exists( $metricKey, $snapshot['metrics'] ) ) {
				$trend[] = [
					'timestamp' => $snapshot['timestamp'],
					'value'     => $snapshot['metrics'][ $metricKey ],
				];
			}
		}

		return $trend;
	}

	/**
	 * Delete all snapshots for a given URL.
	 *
	 * @param string $url The URL to purge.
	 * @return bool True on success.
	 */
	public function deleteSnapshots( string $url ): bool {
		return delete_option( $this->getOptionKey( $url ) );
	}

	/**
	 * Get a list of all URLs that have stored metrics.
	 *
	 * @return array<int, string>
	 */
	public function getTrackedUrls(): array {
		global $wpdb;

		$like   = $wpdb->esc_like( $this->optionPrefix ) . '%';
		$keys   = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s",
				$like
			)
		);

		$urls = [];
		foreach ( $keys as $key ) {
			$url = substr( $key, strlen( $this->optionPrefix ) );
			$url = maybe_unserialize( $url );
			if ( is_string( $url ) && '' !== $url ) {
				$urls[] = $url;
			}
		}

		return array_unique( $urls );
	}

	/**
	 * Build the option key for a URL.
	 *
	 * @param string $url The URL to build a key for.
	 * @return string The option key.
	 */
	private function getOptionKey( string $url ): string {
		return $this->optionPrefix . md5( $url );
	}
}
