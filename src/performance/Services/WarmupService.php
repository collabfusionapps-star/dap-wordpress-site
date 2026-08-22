<?php
/**
 * Warmup Service
 *
 * Warms the page cache after deployments or on demand by visiting a
 * configurable list of URLs. Simulates a real browser user-agent to
 * ensure the full page is cached, not a lightweight version.
 *
 * @package ModernTheme\Performance
 * @since   1.0.0
 */

declare(strict_types=1);

namespace ModernTheme\Performance\Services;

/**
 * Visits URLs to warm the page cache after deployments.
 */
class WarmupService {

	/**
	 * Maximum concurrent requests.
	 *
	 * @var int
	 */
	private int $concurrency;

	/**
	 * HTTP request timeout in seconds.
	 *
	 * @var int
	 */
	private int $timeout;

	/**
	 * Whether to wait for all requests to complete.
	 *
	 * @var bool
	 */
	private bool $waitForCompletion;

	/**
	 * Constructor.
	 *
	 * @param int  $concurrency       Optional. Max concurrent requests. Default 5.
	 * @param int  $timeout           Optional. Request timeout in seconds. Default 10.
	 * @param bool $waitForCompletion Optional. Wait for all. Default true.
	 */
	public function __construct(
		int $concurrency = 5,
		int $timeout = 10,
		bool $waitForCompletion = true
	) {
		$this->concurrency       = max( 1, $concurrency );
		$this->timeout           = max( 2, $timeout );
		$this->waitForCompletion = $waitForCompletion;
	}

	/**
	 * Warm the cache by visiting a list of URLs.
	 *
	 * @param array<int, string> $urls List of absolute URLs to warm.
	 * @return array<string, mixed> Warmup results.
	 */
	public function warmup( array $urls ): array {
		$results = [
			'total'     => count( $urls ),
			'success'   => 0,
			'failed'    => 0,
			'errors'    => [],
			'duration'  => 0,
		];

		if ( empty( $urls ) ) {
			return $results;
		}

		$start    = microtime( true );
		$batches  = array_chunk( $urls, $this->concurrency );

		foreach ( $batches as $batch ) {
			$batchResults = $this->visitBatch( $batch );

			$results['success'] += $batchResults['success'];
			$results['failed']  += $batchResults['failed'];
			$results['errors']   = array_merge( $results['errors'], $batchResults['errors'] );
		}

		$results['duration'] = round( microtime( true ) - $start, 2 );

		return $results;
	}

	/**
	 * Get the default list of URLs to warm.
	 *
	 * Gathers from: home page, core sitemap, popular post types,
	 * and taxonomy archive pages.
	 *
	 * @param int $maxUrls Optional. Maximum URLs to return. Default 100.
	 * @return array<int, string>
	 */
	public function getDefaultUrls( int $maxUrls = 100 ): array {
		$urls = [];

		// Home page.
		$urls[] = home_url( '/' );

		// Core sitemap (if available).
		if ( function_exists( 'wp_sitemaps_get_server' ) ) {
			$sitemap_url = home_url( '/wp-sitemap.xml' );
			$urls[]      = $sitemap_url;
		}

		// Public post types.
		$postTypes = get_post_types( [ 'public' => true ], 'names' );
		$postTypes = array_diff( $postTypes, [ 'attachment' ] );

		foreach ( $postTypes as $postType ) {
			$posts = get_posts(
				[
					'post_type'      => $postType,
					'posts_per_page' => min( 20, $maxUrls ),
					'post_status'    => 'publish',
					'fields'         => 'ids',
				]
			);

			foreach ( $posts as $postId ) {
				$permalink = get_permalink( $postId );
				if ( is_string( $permalink ) ) {
					$urls[] = $permalink;
				}
			}

			// Archive page.
			$archiveLink = get_post_type_archive_link( $postType );
			if ( is_string( $archiveLink ) ) {
				$urls[] = $archiveLink;
			}
		}

		// Taxonomies.
		$taxonomies = get_taxonomies( [ 'public' => true ], 'objects' );

		foreach ( $taxonomies as $taxonomy ) {
			$terms = get_terms(
				[
					'taxonomy'   => $taxonomy->name,
					'hide_empty' => true,
					'number'     => 10,
					'fields'     => 'ids',
				]
			);

			if ( ! is_wp_error( $terms ) ) {
				foreach ( $terms as $termId ) {
					$termLink = get_term_link( (int) $termId, $taxonomy->name );
					if ( is_string( $termLink ) ) {
						$urls[] = $termLink;
					}
				}
			}
		}

		// Deduplicate and trim.
		$urls = array_unique( $urls );
		$urls = array_slice( $urls, 0, $maxUrls );

		return $urls;
	}

	/**
	 * Visit a batch of URLs concurrently.
	 *
	 * @param array<int, string> $urls URLs to visit.
	 * @return array{success: int, failed: int, errors: array<int, string>}
	 */
	private function visitBatch( array $urls ): array {
		$success = 0;
		$failed  = 0;
		$errors  = [];

		foreach ( $urls as $url ) {
			$result = $this->visitUrl( $url );

			if ( $result['success'] ) {
				$success++;
			} else {
				$failed++;
				if ( null !== $result['error'] ) {
					$errors[] = $result['error'];
				}
			}
		}

		return [
			'success' => $success,
			'failed'  => $failed,
			'errors'  => $errors,
		];
	}

	/**
	 * Visit a single URL to warm its cache.
	 *
	 * Uses wp_remote_get with a desktop user-agent to simulate a real visit.
	 *
	 * @param string $url The URL to visit.
	 * @return array{success: bool, error: string|null, status_code: int|null}
	 */
	private function visitUrl( string $url ): array {
		$response = wp_remote_get(
			$url,
			[
				'timeout' => $this->timeout,
				'headers' => [
					'User-Agent' => 'WordPress-Agency-Performance-Warmup/1.0 (cache warmer; like Googlebot)',
					'Accept'     => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
				],
				'sslverify' => true,
				'redirection' => 2,
			]
		);

		if ( is_wp_error( $response ) ) {
			return [
				'success'     => false,
				'error'       => sprintf( '%s — %s', $url, $response->get_error_message() ),
				'status_code' => null,
			];
		}

		$statusCode = wp_remote_retrieve_response_code( $response );

		if ( $statusCode >= 200 && $statusCode < 400 ) {
			return [
				'success'     => true,
				'error'       => null,
				'status_code' => $statusCode,
			];
		}

		return [
			'success'     => false,
			'error'       => sprintf( '%s returned HTTP %d', $url, $statusCode ),
			'status_code' => $statusCode,
		];
	}

	/**
	 * Validate that a URL is properly formatted.
	 *
	 * @param string $url The URL to validate.
	 * @return bool True if valid.
	 */
	public function isValidUrl( string $url ): bool {
		return str_starts_with( $url, 'http://' ) || str_starts_with( $url, 'https://' );
	}
}
