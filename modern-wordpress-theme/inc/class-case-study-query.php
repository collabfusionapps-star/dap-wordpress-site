<?php
/**
 * Case Study Query Class
 *
 * Builds the Case Study listing query with Featured-first ordering and a
 * hard performance cap. Deliberately NOT hooked into 'init' like the other
 * classes in this directory — it's a static helper called directly from
 * archive-case_study.php, which keeps it independently unit-testable
 * without booting CPT/ACF registration.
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
 * Case Study listing query builder with a built-in performance guard.
 */
class Case_Study_Query {

	/**
	 * Hard ceiling on how many Case Studies a single listing query may return.
	 */
	public const MAX_RESULTS = 50;

	/**
	 * Get the Case Study listing query — Featured posts first, capped at
	 * MAX_RESULTS. If more than MAX_RESULTS published Case Studies exist,
	 * fires _doing_it_wrong() so the overrun shows up in debug.log instead
	 * of silently degrading page performance.
	 */
	public static function get_case_studies(): \WP_Query {
		$total_published = self::count_published();

		if ( $total_published > self::MAX_RESULTS ) {
			_doing_it_wrong(
				__METHOD__,
				sprintf(
					'The Case Study listing query would return %1$d posts, exceeding the %2$d-post performance cap. Results have been truncated to %2$d. Add pagination or filtering before this grows further.',
					$total_published,
					self::MAX_RESULTS
				),
				'1.0.0'
			);
		}

		return new \WP_Query(
			[
				'post_type'      => 'case_study',
				'post_status'    => 'publish',
				'posts_per_page' => self::MAX_RESULTS,
				'orderby'        => [
					'featured_clause' => 'DESC',
					'date'            => 'DESC',
				],
				// 'relation' => 'OR' with both EXISTS and NOT EXISTS clauses
				// is the standard WP trick for "order by this meta value,
				// but don't drop posts that never had it saved" — a plain
				// EXISTS-only clause would INNER JOIN and silently exclude
				// any Case Study without a stored 'featured' value (e.g.
				// one inserted directly via wp_insert_post/WP-CLI rather
				// than saved through the ACF admin field).
				'meta_query'     => [
					'relation'         => 'OR',
					'featured_clause'  => [
						'key'     => 'featured',
						'compare' => 'EXISTS',
					],
					[
						'key'     => 'featured',
						'compare' => 'NOT EXISTS',
					],
				],
			]
		);
	}

	/**
	 * Count published Case Studies via wp_count_posts() — never an
	 * unbounded WP_Query/get_posts() just to find out how many there are.
	 */
	private static function count_published(): int {
		$counts = wp_count_posts( 'case_study' );
		return isset( $counts->publish ) ? (int) $counts->publish : 0;
	}
}
