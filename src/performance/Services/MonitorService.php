<?php
/**
 * Monitor Service
 *
 * Provides monitoring dashboard data by aggregating performance metrics
 * over time. Tracks historical data from MetricsStore, runs lightweight
 * health checks, and produces structured data for dashboard display.
 *
 * @package ModernTheme\Performance
 * @since   1.0.0
 */

declare(strict_types=1);

namespace ModernTheme\Performance\Services;

use ModernTheme\Performance\Data\MetricsStore;

/**
 * Aggregates performance monitoring data for dashboard display.
 */
class MonitorService {

	/**
	 * Metrics store for historical data.
	 *
	 * @var MetricsStore
	 */
	private MetricsStore $metricsStore;

	/**
	 * Constructor.
	 *
	 * @param MetricsStore $metricsStore Metrics storage.
	 */
	public function __construct( MetricsStore $metricsStore ) {
		$this->metricsStore = $metricsStore;
	}

	/**
	 * Get the full monitoring dashboard data.
	 *
	 * @param string $url Optional. URL to get data for. Default home URL.
	 * @return array<string, mixed> Dashboard data.
	 */
	public function getDashboardData( string $url = '' ): array {
		if ( '' === $url ) {
			$url = home_url( '/' );
		}

		$latestSnapshot = $this->metricsStore->getLatestSnapshot( $url );

		return [
			'url'           => $url,
			'latest'        => $latestSnapshot['metrics'] ?? [],
			'latest_time'   => $latestSnapshot['timestamp'] ?? null,
			'trends'        => $this->getTrends( $url ),
			'snapshots'     => $this->metricsStore->getSnapshots( $url ),
			'health'        => $this->runHealthChecks(),
			'tracked_urls'  => $this->metricsStore->getTrackedUrls(),
		];
	}

	/**
	 * Get trend data for all tracked metrics.
	 *
	 * @param string $url The URL to get trends for.
	 * @return array<string, array<int, array{timestamp: string, value: mixed}>>
	 */
	public function getTrends( string $url ): array {
		$metricKeys = [
			'performance_score',
			'lcp',
			'fcp',
			'cls',
			'tbt',
			'si',
			'tti',
		];

		$trends = [];
		foreach ( $metricKeys as $key ) {
			$trends[ $key ] = $this->metricsStore->getTrend( $url, $key, 30 );
		}

		return $trends;
	}

	/**
	 * Run lightweight health checks on the WordPress installation.
	 *
	 * @return array<string, mixed> Health check results.
	 */
	public function runHealthChecks(): array {
		global $wpdb;

		return [
			'php_version'           => PHP_VERSION,
			'wp_version'            => get_bloginfo( 'version' ),
			'debug_mode'            => defined( 'WP_DEBUG' ) && WP_DEBUG,
			'cron_health'           => $this->checkCronHealth(),
			'database_size'         => $this->getDatabaseSize( $wpdb ),
			'active_plugins'        => count( get_option( 'active_plugins', [] ) ),
			'memory_limit'          => WP_MEMORY_LIMIT,
			'max_execution_time'    => ini_get( 'max_execution_time' ),
			'upload_max_filesize'   => ini_get( 'upload_max_filesize' ),
			'post_max_size'         => ini_get( 'post_max_size' ),
			'object_cache_enabled'  => wp_using_ext_object_cache(),
			'page_cache_enabled'    => defined( 'WP_CACHE' ) && WP_CACHE,
			'https_active'          => is_ssl(),
			'timezone'              => wp_timezone_string(),
		];
	}

	/**
	 * Check if WordPress cron is running correctly.
	 *
	 * @return array{status: string, last_run: int|null, overdue: bool}
	 */
	private function checkCronHealth(): array {
		$lastRun = (int) get_option( 'cron_last_run', 0 );
		$now     = time();
		$overdue = ( $now - $lastRun ) > 300; // 5 minutes.

		return [
			'status'   => $overdue ? 'warning' : 'ok',
			'last_run' => $lastRun > 0 ? $lastRun : null,
			'overdue'  => $overdue,
		];
	}

	/**
	 * Get the total size of all WordPress tables.
	 *
	 * @param \wpdb $wpdb WordPress database abstraction.
	 * @return array{size_bytes: int, size_formatted: string, table_count: int}
	 */
	private function getDatabaseSize( \wpdb $wpdb ): array {
		$tables = $wpdb->get_results(
			"SELECT table_name, engine, table_rows,
			 ROUND((data_length + index_length) / 1024 / 1024, 2) AS size_mb
			 FROM information_schema.tables
			 WHERE table_schema = DATABASE()
			 ORDER BY (data_length + index_length) DESC",
			ARRAY_A
		);

		if ( ! is_array( $tables ) ) {
			return [
				'size_bytes'     => 0,
				'size_formatted' => '0 MB',
				'table_count'    => 0,
			];
		}

		$totalSize    = 0;
		$tableCount   = 0;

		foreach ( $tables as $table ) {
			if ( isset( $table['table_name'] ) && str_starts_with( $table['table_name'], $wpdb->prefix ) ) {
				$totalSize  += (float) ( $table['size_mb'] ?? 0 );
				$tableCount++;
			}
		}

		$totalBytes = (int) ( $totalSize * 1048576 );

		return [
			'size_bytes'     => $totalBytes,
			'size_formatted' => sprintf( '%.1f MB', $totalSize ),
			'table_count'    => $tableCount,
		];
	}

	/**
	 * Record a metric snapshot from an audit result.
	 *
	 * @param string             $url         The URL audited.
	 * @param array<string, mixed> $auditResult The audit result data.
	 * @return bool True on success.
	 */
	public function recordAudit( string $url, array $auditResult ): bool {
		$metrics = [];

		// Extract key metrics for tracking.
		if ( isset( $auditResult['score'] ) ) {
			$metrics['performance_score'] = $auditResult['score'];
		}

		$pageSpeedMetrics = $auditResult['metrics'] ?? [];
		foreach ( [ 'lcp', 'fcp', 'cls', 'tbt', 'si', 'tti' ] as $metric ) {
			if ( isset( $pageSpeedMetrics[ $metric ] ) ) {
				$metrics[ $metric ] = $pageSpeedMetrics[ $metric ];
			}
		}

		// Core Web Vitals.
		$cww = $auditResult['core_web_vitals'] ?? [];
		foreach ( $cww as $key => $value ) {
			if ( is_array( $value ) && isset( $value['p75'] ) ) {
				$metrics[ "cww_{$key}" ] = $value['p75'];
			} elseif ( is_string( $value ) ) {
				$metrics[ "cww_{$key}" ] = $value;
			}
		}

		// Recommendation counts.
		$recommendations = $auditResult['recommendations'] ?? [];
		$metrics['recommendations_count'] = count( $recommendations );

		return $this->metricsStore->saveSnapshot( $url, $metrics );
	}
}
