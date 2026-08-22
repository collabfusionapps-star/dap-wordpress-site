<?php
/**
 * QA Command
 *
 * WP-CLI commands for content quality assurance. Run comprehensive
 * checks on posts, view scores, and generate site-wide QA reports.
 *
 * ## USAGE
 *
 *     wp ai qa run <post_id>
 *     wp ai qa check-all [--post-type=<type>]
 *     wp ai qa report [--format=<format>]
 *     wp ai qa score <post_id>
 *
 * @package AgencyAutomation\Schema\Command
 * @since   1.0.0
 */

declare(strict_types=1);

namespace AgencyAutomation\Schema\Command;

use AgencyAutomation\Schema\QA\QAEngine;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit;
}

/**
 * Runs content quality assurance checks.
 */
class QACommand {

	/**
	 * Run QA checks on a specific post.
	 *
	 * ## OPTIONS
	 *
	 * <post_id>
	 * : The post ID to check.
	 *
	 * [--format=<format>]
	 * : Output format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 *   - score
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp ai qa run 123
	 *     wp ai qa run 123 --format=json
	 */
	public function run( array $args, array $assoc_args ): void {
		$postId = (int) ( $args[0] ?? 0 );
		$format = $assoc_args['format'] ?? 'table';

		if ( 0 === $postId ) {
			\WP_CLI::error( 'A post ID is required.' );
		}

		$engine = new QAEngine();
		$result = $engine->run( $postId );

		if ( 'json' === $format ) {
			\WP_CLI::line( wp_json_encode( $result, JSON_PRETTY_PRINT ) );
			return;
		}

		\WP_CLI::log( sprintf( 'QA Results for: %s (ID: %d)', get_the_title( $postId ), $postId ) );
		\WP_CLI::log( '' );
		\WP_CLI::log( sprintf( 'Score: %d/%d (%.0f%%)',
			$result['pass'],
			$result['pass'] + $result['fail'] + $result['warn'],
			$result['pass'] / max( 1, $result['pass'] + $result['fail'] + $result['warn'] ) * 100
		) );

		if ( 'score' === $format ) {
			return;
		}

		\WP_CLI::log( '' );
		\WP_CLI::log( sprintf( 'Pass: %d | Fail: %d | Warnings: %d', $result['pass'], $result['fail'], $result['warn'] ) );
		\WP_CLI::log( '' );

		if ( ! empty( $result['results'] ) ) {
			$rows = [];
			foreach ( $result['results'] as $r ) {
				$icon = 'pass' === $r['status'] ? '✓' : ( 'fail' === $r['status'] ? '✗' : '⚠' );
				$rows[] = [
					'Status'  => $icon,
					'Check'   => $r['check'],
					'Message' => $r['message'],
					'Importance' => $r['severity'] ?? 'medium',
				];
			}
			\WP_CLI\Utils\format_items( 'table', $rows, [ 'Status', 'Check', 'Message', 'Importance' ] );
		}
	}

	/**
	 * Run QA on all content.
	 *
	 * ## OPTIONS
	 *
	 * [--post-type=<post-type>]
	 * : Post type to check. Default: all public post types.
	 *
	 * ## EXAMPLES
	 *
	 *     wp ai qa check-all
	 *     wp ai qa check-all --post-type=post
	 */
	public function checkAll( array $args, array $assoc_args ): void {
		$postType = $assoc_args['post-type'] ?? get_post_types( [ 'public' => true ] );
		$postTypes = is_array( $postType ) ? $postType : [ $postType ];

		\WP_CLI::log( 'Running QA checks across all content...' );

		$engine   = new QAEngine();
		$total    = 0;
		$avgScore = 0;

		foreach ( $postTypes as $pt ) {
			$query = new \WP_Query( [
				'post_type'      => $pt,
				'post_status'    => 'publish',
				'posts_per_page' => 500,
				'fields'         => 'ids',
			] );

			if ( $query->have_posts() ) {
				foreach ( $query->posts as $pid ) {
					$result   = $engine->run( $pid );
					$score    = $result['pass'] / max( 1, $result['pass'] + $result['fail'] + $result['warn'] ) * 100;
					$avgScore += $score;
					$total++;
				}
				\WP_CLI::log( sprintf( '  Checked %d %s posts...', count( $query->posts ), $pt ) );
			}
			wp_reset_postdata();
		}

		$avgScore = $total > 0 ? $avgScore / $total : 0;

		\WP_CLI::log( '' );
		\WP_CLI::success( sprintf( 'QA complete: %d posts checked, average score: %.1f%%', $total, $avgScore ) );
	}

	/**
	 * Generate a site-wide QA report.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : Output format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp ai qa report
	 *     wp ai qa report --format=json
	 */
	public function report( array $args, array $assoc_args ): void {
		$format = $assoc_args['format'] ?? 'table';

		$query = new \WP_Query( [
			'post_type'      => get_post_types( [ 'public' => true ] ),
			'post_status'    => 'publish',
			'posts_per_page' => 500,
			'fields'         => 'ids',
			'meta_key'       => '_qa_score',
			'orderby'        => 'meta_value_num',
			'order'          => 'ASC',
		] );

		if ( ! $query->have_posts() ) {
			\WP_CLI::warning( 'No QA data found. Run "wp ai qa check-all" first.' );
			return;
		}

		$total  = 0;
		$scores = [];
		$failing = 0;

		foreach ( $query->posts as $pid ) {
			$score = QAEngine::getScore( $pid ) ?: 0;
			$scores[] = $score;
			$total++;
			if ( $score < 60 ) {
				$failing++;
			}
		}

		$avg = $total > 0 ? array_sum( $scores ) / $total : 0;
		sort( $scores );
		$median = $scores[ (int) ( $total / 2 ) ] ?? 0;

		if ( 'json' === $format ) {
			\WP_CLI::line( wp_json_encode( [
				'total_checked' => $total,
				'average_score' => round( $avg, 1 ),
				'median_score'  => round( $median, 1 ),
				'failing_posts' => $failing,
				'pass_rate'     => $total > 0 ? round( ( $total - $failing ) / $total * 100, 1 ) : 0,
			], JSON_PRETTY_PRINT ) );
			return;
		}

		\WP_CLI::log( 'QA Report' );
		\WP_CLI::log( str_repeat( '-', 50 ) );
		\WP_CLI::log( sprintf( 'Total posts checked: %d', $total ) );
		\WP_CLI::log( sprintf( 'Average QA score:    %.1f%%', $avg ) );
		\WP_CLI::log( sprintf( 'Median QA score:     %.1f%%', $median ) );
		\WP_CLI::log( sprintf( 'Failing (< 60%%):     %d posts', $failing ) );
		\WP_CLI::log( sprintf( 'Pass rate:           %.1f%%', $total > 0 ? ( $total - $failing ) / $total * 100 : 0 ) );
	}

	/**
	 * Get the QA score for a post.
	 *
	 * ## OPTIONS
	 *
	 * <post_id>
	 * : The post ID.
	 *
	 * ## EXAMPLES
	 *
	 *     wp ai qa score 123
	 */
	public function score( array $args, array $assoc_args ): void {
		$postId = (int) ( $args[0] ?? 0 );

		if ( 0 === $postId ) {
			\WP_CLI::error( 'A post ID is required.' );
		}

		$score = QAEngine::getScore( $postId );
		$last  = get_post_meta( $postId, '_qa_last_run', true );

		\WP_CLI::log( sprintf( 'QA Score for "%s" (ID: %d): %.0f%%', get_the_title( $postId ), $postId, $score ) );
		if ( $last ) {
			\WP_CLI::log( sprintf( 'Last checked: %s', $last ) );
		}
	}
}
