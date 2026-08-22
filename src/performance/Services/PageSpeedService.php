<?php
/**
 * PageSpeed Service
 *
 * Integrates with the Google PageSpeed Insights API (v5) to fetch
 * performance scores, opportunities, diagnostics, and Core Web Vitals
 * for a given URL. Produces structured data suitable for reporting.
 *
 * @package ModernTheme\Performance
 * @since   1.0.0
 */

declare(strict_types=1);

namespace ModernTheme\Performance\Services;

/**
 * Fetches and parses Lighthouse/PageSpeed Insights data.
 */
class PageSpeedService {

	/**
	 * Base URL for the PageSpeed Insights API.
	 *
	 * @var string
	 */
	private const API_BASE = 'https://www.googleapis.com/pagespeedonline/v5/runPagespeed';

	/**
	 * API key (optional; rate-limited without one).
	 *
	 * @var string
	 */
	private string $apiKey;

	/**
	 * HTTP request timeout in seconds.
	 *
	 * @var int
	 */
	private int $timeout;

	/**
	 * Strategy: 'mobile' or 'desktop'.
	 *
	 * @var string
	 */
	private string $strategy;

	/**
	 * Constructor.
	 *
	 * @param string $apiKey   Optional. Google API key. Default ''.
	 * @param int    $timeout  Optional. Request timeout in seconds. Default 30.
	 * @param string $strategy Optional. 'mobile' or 'desktop'. Default 'mobile'.
	 */
	public function __construct(
		string $apiKey = '',
		int $timeout = 30,
		string $strategy = 'mobile'
	) {
		$this->apiKey   = $apiKey;
		$this->timeout  = max( 5, $timeout );
		$this->strategy = 'desktop' === $strategy ? 'desktop' : 'mobile';
	}

	/**
	 * Run a full PageSpeed audit against a URL.
	 *
	 * @param string $url The URL to audit.
	 * @return array<string, mixed> Parsed results.
	 */
	public function audit( string $url ): array {
		$raw = $this->fetchFromApi( $url );

		if ( isset( $raw['error'] ) ) {
			return [
				'success' => false,
				'error'   => $raw['error'],
				'score'   => null,
				'metrics' => [],
			];
		}

		return $this->parseResponse( $raw );
	}

	/**
	 * Fetch raw data from the PageSpeed Insights API.
	 *
	 * @param string $url The URL to audit.
	 * @return array<string, mixed> Decoded API response.
	 */
	private function fetchFromApi( string $url ): array {
		$query_params = [
			'url'      => $url,
			'strategy' => strtoupper( $this->strategy ),
		];

		if ( '' !== $this->apiKey ) {
			$query_params['key'] = $this->apiKey;
		}

		// Build base URL, then append categories separately (avoids duplicate-key loss in http_build_query).
		$request_url = self::API_BASE . '?' . http_build_query( $query_params );
		foreach ( [ 'PERFORMANCE', 'ACCESSIBILITY', 'BEST_PRACTICES', 'SEO' ] as $cat ) {
			$request_url .= '&category=' . $cat;
		}

		$response = wp_remote_get(
			$request_url,
			[
				'timeout' => $this->timeout,
				'headers' => [
					'Accept' => 'application/json',
				],
			]
		);

		if ( is_wp_error( $response ) ) {
			return [
				'error' => sprintf(
					'PageSpeed API request failed: %s',
					$response->get_error_message()
				),
			];
		}

		$status_code = wp_remote_retrieve_response_code( $response );
		if ( 200 !== $status_code ) {
			$body  = wp_remote_retrieve_body( $response );
			$parsed = json_decode( $body, true );
			$message = $parsed['error']['message'] ?? "HTTP {$status_code}";
			return [
				'error' => sprintf( 'PageSpeed API returned error: %s', $message ),
			];
		}

		$body = wp_remote_retrieve_body( $response );
		$data = json_decode( $body, true );

		if ( ! is_array( $data ) ) {
			return [
				'error' => 'Failed to parse PageSpeed API response.',
			];
		}

		return $data;
	}

	/**
	 * Parse the API response into a structured result.
	 *
	 * @param array<string, mixed> $response Raw API response.
	 * @return array<string, mixed> Parsed result.
	 */
	private function parseResponse( array $response ): array {
		$lighthouse_result = $response['lighthouseResult'] ?? [];
		$loading_experience = $response['loadingExperience'] ?? [];

		// Core Web Vitals from field data.
		$cww = $this->extractFieldData( $loading_experience );

		// Extract category scores.
		$categories = $lighthouse_result['categories'] ?? [];
		$scores     = [];

		foreach ( [ 'performance', 'accessibility', 'best-practices', 'seo' ] as $category ) {
			if ( isset( $categories[ $category ]['score'] ) ) {
				$scores[ $category ] = (int) round( $categories[ $category ]['score'] * 100 );
			}
		}

		// Extract audits.
		$audits = $lighthouse_result['audits'] ?? [];

		// Key metrics.
		$metrics = [
			'first_contentful_paint'  => $this->extractNumericAudit( $audits, 'first-contentful-paint' ),
			'largest_contentful_paint' => $this->extractNumericAudit( $audits, 'largest-contentful-paint' ),
			'total_blocking_time'     => $this->extractNumericAudit( $audits, 'total-blocking-time' ),
			'cumulative_layout_shift'  => $this->extractNumericAudit( $audits, 'cumulative-layout-shift' ),
			'speed_index'             => $this->extractNumericAudit( $audits, 'speed-index' ),
			'interactive'             => $this->extractNumericAudit( $audits, 'interactive' ),
		];

		// Opportunities (actionable improvements).
		$opportunities = [];
		$opportunity_audits = $lighthouse_result['audits'] ?? [];
		foreach ( $opportunity_audits as $audit_id => $audit ) {
			if ( isset( $audit['details']['type'] ) && 'opportunity' === $audit['details']['type'] ) {
				$opportunities[] = [
					'id'          => $audit_id,
					'title'       => $audit['title'] ?? '',
					'description' => $audit['description'] ?? '',
					'wasted_ms'   => $audit['numericValue'] ?? 0,
				];
			}
		}

		// Sort opportunities by wasted time descending.
		usort(
			$opportunities,
			function ( array $a, array $b ): int {
				return ( $b['wasted_ms'] ?? 0 ) - ( $a['wasted_ms'] ?? 0 );
			}
		);

		// Diagnostics.
		$diagnostics = [];
		foreach ( $opportunity_audits as $audit_id => $audit ) {
			if ( isset( $audit['details']['type'] ) && 'diagnostic' === $audit['details']['type'] ) {
				if ( isset( $audit['details']['items'] ) ) {
					$diagnostics[] = [
						'id'    => $audit_id,
						'title' => $audit['title'] ?? '',
						'items' => $audit['details']['items'],
					];
				}
			}
		}

		return [
			'success'       => true,
			'score'         => $scores['performance'] ?? null,
			'strategy'      => $this->strategy,
			'scores'        => $scores,
			'core_web_vitals' => $cww,
			'metrics'       => $metrics,
			'opportunities' => $opportunities,
			'diagnostics'   => $diagnostics,
		];
	}

	/**
	 * Extract field data (Core Web Vitals) from loadingExperience.
	 *
	 * @param array<string, mixed> $loadingExperience The loading experience data.
	 * @return array<string, mixed>
	 */
	private function extractFieldData( array $loadingExperience ): array {
		$cww = [];

		$metrics_map = [
			'FIRST_CONTENTFUL_PAINT_MS'   => 'fcp',
			'LARGEST_CONTENTFUL_PAINT_MS'  => 'lcp',
			'FIRST_INPUT_DELAY_MS'         => 'fid',
			'CUMULATIVE_LAYOUT_SHIFT_SCORE' => 'cls',
		];

		$metrics_data = $loadingExperience['metrics'] ?? [];
		foreach ( $metrics_map as $api_key => $our_key ) {
			if ( isset( $metrics_data[ $api_key ] ) ) {
				$percentiles = $metrics_data[ $api_key ]['percentiles'] ?? [];
				$cww[ $our_key ] = [
					'p75'     => $percentiles['p75'] ?? null,
					'overall_category' => $metrics_data[ $api_key ]['category'] ?? 'unknown',
				];
			}
		}

		$overall_category = $loadingExperience['overall_category'] ?? null;
		if ( null !== $overall_category ) {
			$cww['overall_category'] = $overall_category;
		}

		return $cww;
	}

	/**
	 * Extract a numeric audit value from the audits array.
	 *
	 * @param array<string, mixed> $audits  All audits.
	 * @param string               $auditId The audit ID.
	 * @return array<string, mixed>|null Parsed value or null.
	 */
	private function extractNumericAudit( array $audits, string $auditId ): ?array {
		if ( ! isset( $audits[ $auditId ] ) ) {
			return null;
		}

		$audit = $audits[ $auditId ];

		return [
			'display_value' => $audit['displayValue'] ?? null,
			'numeric_value' => $audit['numericValue'] ?? null,
			'score'         => $audit['score'] ?? null,
		];
	}
}
