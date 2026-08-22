<?php
/**
 * Analytics Table Repository
 *
 * @package ModernTheme\Database
 * @since   1.0.0
 */

declare(strict_types=1);

namespace ModernTheme\Database;

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Repository for the multisite_analytics table.
 *
 * Handles daily visit recording (upsert pattern), aggregated
 * statistics, trending data for sparklines, and period-over-period
 * comparison with percentage change.
 */
class Analytics extends DB {

	/**
	 * Constructor.
	 */
	public function __construct() {
		parent::__construct( 'multisite_analytics' );
	}

	/**
	 * Record a visit (upsert) for a site and optional page on today's date.
	 *
	 * Increments visits and pageviews by 1. If no row exists for today,
	 * a new row is created with visits=1, unique_visitors=1, pageviews=1.
	 *
	 * @param  int         $site_id Site ID.
	 * @param  int|null    $page_id Optional. Page ID.
	 * @param  string|null $date    Optional. Date string in 'Y-m-d' format. Defaults to today.
	 * @return bool|\WP_Error
	 */
	public function record_visit( int $site_id, ?int $page_id = null, ?string $date = null ): bool|\WP_Error {
		if ( null === $date ) {
			$date = current_time( 'Y-m-d' );
		}

		$result = $this->wpdb->query(
			$this->wpdb->prepare(
				"INSERT INTO {$this->table_name}
				 (site_id, page_id, visit_date, visits, unique_visitors, pageviews, created_at)
				 VALUES (%d, %d, %s, 1, 1, 1, NOW())
				 ON DUPLICATE KEY UPDATE
				     visits          = visits + 1,
				     pageviews       = pageviews + 1,
				     unique_visitors = unique_visitors + 1",
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$site_id,
				$page_id,
				$date
			)
		);

		if ( false === $result ) {
			return new \WP_Error(
				'db_record_visit_error',
				esc_html__( 'Failed to record analytics visit: ', 'modern-theme' ) . $this->wpdb->last_error
			);
		}

		return true;
	}

	/**
	 * Get aggregate analytics for a site within a date range.
	 *
	 * @param  int    $site_id    Site ID.
	 * @param  string $start_date Start date (Y-m-d).
	 * @param  string $end_date   End date (Y-m-d).
	 * @return array{
	 *     total_visits: int,
	 *     total_unique_visitors: int,
	 *     total_pageviews: int,
	 *     avg_time_on_page: float,
	 *     avg_bounce_rate: float,
	 *     days_tracked: int
	 * }
	 */
	public function get_site_stats( int $site_id, string $start_date, string $end_date ): array {
		$defaults = [
			'total_visits'          => 0,
			'total_unique_visitors' => 0,
			'total_pageviews'       => 0,
			'avg_time_on_page'      => 0.0,
			'avg_bounce_rate'       => 0.0,
			'days_tracked'          => 0,
		];

		$sql = $this->wpdb->prepare(
			"SELECT
				COALESCE(SUM(visits), 0)          AS total_visits,
				COALESCE(SUM(unique_visitors), 0) AS total_unique_visitors,
				COALESCE(SUM(pageviews), 0)       AS total_pageviews,
				COALESCE(AVG(avg_time_on_page), 0) AS avg_time_on_page,
				COALESCE(AVG(bounce_rate), 0)      AS avg_bounce_rate,
				COUNT(*)                           AS days_tracked
			 FROM {$this->table_name}
			 WHERE site_id = %d
			   AND visit_date >= %s
			   AND visit_date <= %s",
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$site_id,
			$start_date,
			$end_date
		);

		$result = $this->wpdb->get_row( $sql, ARRAY_A );

		if ( null === $result ) {
			return $defaults;
		}

		return [
			'total_visits'          => (int) $result['total_visits'],
			'total_unique_visitors' => (int) $result['total_unique_visitors'],
			'total_pageviews'       => (int) $result['total_pageviews'],
			'avg_time_on_page'      => (float) $result['avg_time_on_page'],
			'avg_bounce_rate'       => (float) $result['avg_bounce_rate'],
			'days_tracked'          => (int) $result['days_tracked'],
		];
	}

	/**
	 * Get analytics for a specific page within a date range.
	 *
	 * @param  int    $page_id    Page ID.
	 * @param  string $start_date Start date (Y-m-d).
	 * @param  string $end_date   End date (Y-m-d).
	 * @return array{
	 *     total_visits: int,
	 *     total_unique_visitors: int,
	 *     total_pageviews: int,
	 *     avg_time_on_page: float,
	 *     avg_bounce_rate: float,
	 *     days_tracked: int
	 * }
	 */
	public function get_page_stats( int $page_id, string $start_date, string $end_date ): array {
		$defaults = [
			'total_visits'          => 0,
			'total_unique_visitors' => 0,
			'total_pageviews'       => 0,
			'avg_time_on_page'      => 0.0,
			'avg_bounce_rate'       => 0.0,
			'days_tracked'          => 0,
		];

		$sql = $this->wpdb->prepare(
			"SELECT
				COALESCE(SUM(visits), 0)          AS total_visits,
				COALESCE(SUM(unique_visitors), 0) AS total_unique_visitors,
				COALESCE(SUM(pageviews), 0)       AS total_pageviews,
				COALESCE(AVG(avg_time_on_page), 0) AS avg_time_on_page,
				COALESCE(AVG(bounce_rate), 0)      AS avg_bounce_rate,
				COUNT(*)                           AS days_tracked
			 FROM {$this->table_name}
			 WHERE page_id = %d
			   AND visit_date >= %s
			   AND visit_date <= %s",
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$page_id,
			$start_date,
			$end_date
		);

		$result = $this->wpdb->get_row( $sql, ARRAY_A );

		if ( null === $result ) {
			return $defaults;
		}

		return [
			'total_visits'          => (int) $result['total_visits'],
			'total_unique_visitors' => (int) $result['total_unique_visitors'],
			'total_pageviews'       => (int) $result['total_pageviews'],
			'avg_time_on_page'      => (float) $result['avg_time_on_page'],
			'avg_bounce_rate'       => (float) $result['avg_bounce_rate'],
			'days_tracked'          => (int) $result['days_tracked'],
		];
	}

	/**
	 * Get the most visited pages for a site within an optional date range.
	 *
	 * @param  int         $site_id    Site ID.
	 * @param  int         $limit      Max results. Default 10.
	 * @param  string|null $start_date Optional. Start date (Y-m-d).
	 * @param  string|null $end_date   Optional. End date (Y-m-d).
	 * @return array<int, array{page_id: int|null, total_visits: int, total_pageviews: int}>
	 */
	public function get_top_pages( int $site_id, int $limit = 10, ?string $start_date = null, ?string $end_date = null ): array {
		$sql = "SELECT
					page_id,
					SUM(visits)    AS total_visits,
					SUM(pageviews) AS total_pageviews
				FROM {$this->table_name}
				WHERE site_id = %d";

		$params = [ $site_id ];

		if ( null !== $start_date ) {
			$sql      .= ' AND visit_date >= %s';
			$params[] = $start_date;
		}

		if ( null !== $end_date ) {
			$sql      .= ' AND visit_date <= %s';
			$params[] = $end_date;
		}

		$sql      .= ' GROUP BY page_id ORDER BY total_visits DESC LIMIT %d';
		$params[] = max( 1, $limit );

		$results = $this->wpdb->get_results(
			$this->wpdb->prepare( $sql, $params ), // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			ARRAY_A
		);

		if ( ! is_array( $results ) ) {
			return [];
		}

		$pages = [];
		foreach ( $results as $row ) {
			$pages[] = [
				'page_id'        => null !== $row['page_id'] ? (int) $row['page_id'] : null,
				'total_visits'   => (int) $row['total_visits'],
				'total_pageviews' => (int) $row['total_pageviews'],
			];
		}

		return $pages;
	}

	/**
	 * Get a summary snapshot for a single date.
	 *
	 * @param  int         $site_id Site ID.
	 * @param  string|null $date    Date string (Y-m-d). Defaults to today.
	 * @return array{
	 *     date: string,
	 *     visits: int,
	 *     unique_visitors: int,
	 *     pageviews: int,
	 *     pages_viewed: int
	 * }
	 */
	public function get_summary( int $site_id, ?string $date = null ): array {
		if ( null === $date ) {
			$date = current_time( 'Y-m-d' );
		}

		$defaults = [
			'date'            => $date,
			'visits'          => 0,
			'unique_visitors' => 0,
			'pageviews'       => 0,
			'pages_viewed'    => 0,
		];

		$sql = $this->wpdb->prepare(
			"SELECT
				COALESCE(SUM(visits), 0)          AS visits,
				COALESCE(SUM(unique_visitors), 0) AS unique_visitors,
				COALESCE(SUM(pageviews), 0)       AS pageviews,
				COUNT(DISTINCT page_id)           AS pages_viewed
			 FROM {$this->table_name}
			 WHERE site_id = %d AND visit_date = %s",
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$site_id,
			$date
		);

		$result = $this->wpdb->get_row( $sql, ARRAY_A );

		if ( null === $result ) {
			return $defaults;
		}

		return [
			'date'            => $date,
			'visits'          => (int) $result['visits'],
			'unique_visitors' => (int) $result['unique_visitors'],
			'pageviews'       => (int) $result['pageviews'],
			'pages_viewed'    => (int) $result['pages_viewed'],
		];
	}

	/**
	 * Get daily visit totals for trend/sparkline display.
	 *
	 * @param  int $site_id Site ID.
	 * @param  int $days    Number of days to look back. Default 30.
	 * @return array<int, array{date: string, visits: int, unique_visitors: int, pageviews: int}>
	 */
	public function get_trend( int $site_id, int $days = 30 ): array {
		$start_date = gmdate( 'Y-m-d', strtotime( "-{$days} days" ) );

		$sql = $this->wpdb->prepare(
			"SELECT
				visit_date       AS date,
				SUM(visits)      AS visits,
				SUM(unique_visitors) AS unique_visitors,
				SUM(pageviews)   AS pageviews
			 FROM {$this->table_name}
			 WHERE site_id = %d AND visit_date >= %s
			 GROUP BY visit_date
			 ORDER BY visit_date ASC",
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$site_id,
			$start_date
		);

		$results = $this->wpdb->get_results( $sql, ARRAY_A );

		if ( ! is_array( $results ) ) {
			return [];
		}

		$trend = [];
		foreach ( $results as $row ) {
			$trend[] = [
				'date'            => $row['date'],
				'visits'          => (int) $row['visits'],
				'unique_visitors' => (int) $row['unique_visitors'],
				'pageviews'       => (int) $row['pageviews'],
			];
		}

		return $trend;
	}

	/**
	 * Compare two date periods and return stats with percentage change.
	 *
	 * @param  int    $site_id    Site ID.
	 * @param  string $start_date Period 1 start (Y-m-d).
	 * @param  string $end_date   Period 1 end (Y-m-d).
	 * @return array{
	 *     current: array,
	 *     comparison: array,
	 *     change: array{visits: float, unique_visitors: float, pageviews: float}
	 * }
	 */
	public function get_comparison( int $site_id, string $start_date, string $end_date ): array {
		$period_length = ( strtotime( $end_date ) - strtotime( $start_date ) ) + DAY_IN_SECONDS;

		$previous_end   = gmdate( 'Y-m-d', strtotime( $start_date ) - DAY_IN_SECONDS );
		$previous_start = gmdate( 'Y-m-d', strtotime( $previous_end ) - (int) $period_length + DAY_IN_SECONDS );

		$current    = $this->get_site_stats( $site_id, $start_date, $end_date );
		$comparison = $this->get_site_stats( $site_id, $previous_start, $previous_end );

		$change = [
			'visits'           => $this->calculate_percentage_change( $current['total_visits'], $comparison['total_visits'] ),
			'unique_visitors'  => $this->calculate_percentage_change( $current['total_unique_visitors'], $comparison['total_unique_visitors'] ),
			'pageviews'        => $this->calculate_percentage_change( $current['total_pageviews'], $comparison['total_pageviews'] ),
		];

		return [
			'current'    => $current,
			'comparison' => $comparison,
			'change'     => $change,
		];
	}

	/**
	 * Calculate percentage change between two numbers.
	 *
	 * Returns 0.0 when the previous value is 0 to avoid division by zero.
	 *
	 * @param  int $current    Current period value.
	 * @param  int $previous   Previous period value.
	 * @return float           Percentage change (e.g. 12.5 for 12.5% increase).
	 */
	private function calculate_percentage_change( int $current, int $previous ): float {
		if ( 0 === $previous ) {
			return 0.0;
		}

		return round( ( ( $current - $previous ) / $previous ) * 100, 2 );
	}
}
