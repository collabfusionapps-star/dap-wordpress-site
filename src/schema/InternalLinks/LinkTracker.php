<?php
/**
 * Link Tracker
 *
 * Tracks internal link effectiveness — clicks, hover time, and
 * conversions. Stores engagement data per link to optimize anchor
 * text and placement over time.
 *
 * @package AgencyAutomation\Schema\InternalLinks
 * @since   1.0.0
 */

declare(strict_types=1);

namespace AgencyAutomation\Schema\InternalLinks;

/**
 * Tracks and reports on internal link performance.
 */
class LinkTracker {

	/**
	 * Option key for click tracking data.
	 *
	 * @var string
	 */
	private static string $trackingOptionKey = 'ai_link_tracking';

	/**
	 * Initialize the tracker.
	 */
	public static function init(): void {
		add_action( 'wp_enqueue_scripts', [ self::class, 'enqueueTracking' ] );
		add_action( 'wp_ajax_ai_link_click', [ self::class, 'handleClick' ] );
		add_action( 'wp_ajax_nopriv_ai_link_click', [ self::class, 'handleClick' ] );
	}

	/**
	 * Enqueue the click tracking script.
	 */
	public static function enqueueTracking(): void {
		// Minimal inline script — no external dependency.
		wp_add_inline_script(
			'jquery',
			'jQuery(document).on("click", "a.ai-internal-link", function(e){' .
			'  var $link = jQuery(this);' .
			'  jQuery.ajax({' .
			'    url: "' . admin_url( 'admin-ajax.php' ) . '",' .
			'    method: "POST",' .
			'    data: {' .
			'      action: "ai_link_click",' .
			'      source: $link.data("link-source"),' .
			'      target: $link.data("link-target"),' .
			'      href: $link.attr("href"),' .
			'      nonce: "' . wp_create_nonce( 'ai_link_track' ) . '"' .
			'    }' .
			'  });' .
			'});'
		);
	}

	/**
	 * Handle AJAX click tracking.
	 */
	public static function handleClick(): void {
		if ( ! wp_verify_nonce( $_POST['nonce'] ?? '', 'ai_link_track' ) ) {
			wp_send_json_error( 'Invalid nonce' );
		}

		$sourceId = (int) ( $_POST['source'] ?? 0 );
		$targetId = (int) ( $_POST['target'] ?? 0 );

		if ( 0 === $sourceId || 0 === $targetId ) {
			wp_send_json_error( 'Invalid link data' );
		}

		$tracking = self::getTracking();
		$key      = $sourceId . '_' . $targetId;

		if ( ! isset( $tracking[ $key ] ) ) {
			$tracking[ $key ] = [
				'source_id' => $sourceId,
				'target_id' => $targetId,
				'clicks'    => 0,
				'first_click' => null,
				'last_click'  => null,
			];
		}

		$tracking[ $key ]['clicks']++;
		$tracking[ $key ]['last_click'] = current_time( 'mysql' );

		if ( null === $tracking[ $key ]['first_click'] ) {
			$tracking[ $key ]['first_click'] = current_time( 'mysql' );
		}

		update_option( self::$trackingOptionKey, $tracking, false );
		wp_send_json_success( 'Tracked' );
	}

	/**
	 * Get click tracking data.
	 *
	 * @return array
	 */
	public static function getTracking(): array {
		$tracking = get_option( self::$trackingOptionKey, [] );
		return is_array( $tracking ) ? $tracking : [];
	}

	/**
	 * Get click stats for a specific source/target pair.
	 *
	 * @param int $sourceId Source post ID.
	 * @param int $targetId Target post ID.
	 * @return array{clicks: int, first_click: string|null, last_click: string|null}
	 */
	public static function getLinkStats( int $sourceId, int $targetId ): array {
		$tracking = self::getTracking();
		$key      = $sourceId . '_' . $targetId;
		return $tracking[ $key ] ?? [
			'clicks'      => 0,
			'first_click' => null,
			'last_click'  => null,
		];
	}

	/**
	 * Get a report of top-performing internal links.
	 *
	 * @param int $limit Number of top links.
	 * @return array
	 */
	public static function getTopLinks( int $limit = 20 ): array {
		$tracking = self::getTracking();

		usort( $tracking, function ( array $a, array $b ): int {
			return ( $b['clicks'] ?? 0 ) <=> ( $a['clicks'] ?? 0 );
		});

		$results = [];
		foreach ( array_slice( $tracking, 0, $limit ) as $entry ) {
			$sourceTitle = get_the_title( $entry['source_id'] );
			$targetTitle = get_the_title( $entry['target_id'] );

			if ( $sourceTitle && $targetTitle ) {
				$results[] = [
					'source'        => $sourceTitle,
					'source_id'     => $entry['source_id'],
					'target'        => $targetTitle,
					'target_id'     => $entry['target_id'],
					'clicks'        => $entry['clicks'],
					'first_click'   => $entry['first_click'],
					'last_click'    => $entry['last_click'],
				];
			}
		}

		return $results;
	}

	/**
	 * Get a summary report.
	 *
	 * @return array{total_tracked_links: int, total_clicks: int, avg_clicks_per_link: float}
	 */
	public static function getSummary(): array {
		$tracking = self::getTracking();
		$totalClicks = 0;

		foreach ( $tracking as $entry ) {
			$totalClicks += $entry['clicks'] ?? 0;
		}

		return [
			'total_tracked_links' => count( $tracking ),
			'total_clicks'        => $totalClicks,
			'avg_clicks_per_link' => count( $tracking ) > 0 ? round( $totalClicks / count( $tracking ), 2 ) : 0.0,
		];
	}
}
