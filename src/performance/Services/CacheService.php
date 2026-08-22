<?php
/**
 * Cache Service
 *
 * Analyzes the current caching setup and provides recommendations for
 * page caching, object caching (Redis/Memcached), CDN integration,
 * browser cache policies, and opcache configuration.
 *
 * @package ModernTheme\Performance
 * @since   1.0.0
 */

declare(strict_types=1);

namespace ModernTheme\Performance\Services;

use ModernTheme\Performance\Report\Recommendation;

/**
 * Evaluates caching infrastructure and recommends improvements.
 */
class CacheService {

	/**
	 * Whether a page caching plugin is detected.
	 *
	 * @var bool|null
	 */
	private ?bool $hasPageCache = null;

	/**
	 * Whether object cache (Redis/Memcached) is detected.
	 *
	 * @var bool|null
	 */
	private ?bool $hasObjectCache = null;

	/**
	 * Constructor.
	 */
	public function __construct() {
		// Detection runs on first analyze() call.
	}

	/**
	 * Analyze the current caching setup.
	 *
	 * @return array<string, mixed> Cache analysis results.
	 */
	public function analyze(): array {
		$this->detectCaching();

		$htaccessCacheHeaders = $this->checkHtaccessCacheHeaders();
		$serverHeaders        = $this->checkServerHeaders();

		return [
			'has_page_cache'         => $this->hasPageCache,
			'has_object_cache'       => $this->hasObjectCache,
			'object_cache_type'      => $this->detectObjectCacheType(),
			'htaccess_cache_headers' => $htaccessCacheHeaders,
			'server_cache_headers'   => $serverHeaders,
			'opcache_enabled'        => function_exists( 'opcache_get_status' )
				? (bool) ini_get( 'opcache.enable' )
				: false,
			'opcache_statistics'     => $this->getOpcacheStats(),
			'wp_cache_constant'      => defined( 'WP_CACHE' ) && WP_CACHE,
		];
	}

	/**
	 * Generate recommendations from the cache analysis.
	 *
	 * @param array<string, mixed> $analysis Analysis results from self::analyze().
	 * @return array<int, Recommendation>
	 */
	public function generateRecommendations( array $analysis ): array {
		$recommendations = [];

		// Page cache.
		if ( ! $analysis['has_page_cache'] ) {
			$recommendations[] = new Recommendation(
				'Enable page caching',
				'No page caching detected. Full-page caching can reduce TTFB by 50-80% for repeat visits and significantly improve LCP.',
				Recommendation::IMPACT_HIGH,
				Recommendation::EFFORT_MEDIUM,
				Recommendation::CATEGORY_CACHING,
				[
					'Install a page caching plugin: WP Rocket, Flying Press, or Cache Enabler.',
					'For server-level caching: configure Nginx FastCGI Cache or Varnish.',
					'Set cache TTL to at least 1 hour for most content, 24h for static pages.',
					'Ensure cache invalidation works on post publish/update.',
				],
				30,
				'ttfb'
			);
		} else {
			$recommendations[] = new Recommendation(
				'Review page cache configuration',
				'Page caching is active. Review the configuration for optimal performance.',
				Recommendation::IMPACT_MEDIUM,
				Recommendation::EFFORT_LOW,
				Recommendation::CATEGORY_CACHING,
				[
					'Ensure cache is segmented by device type if using responsive design.',
					'Enable cache preloading/warming if available.',
					'Check that logged-in users and admin pages are excluded from cache.',
					'Ensure cache TTL is appropriate (min 1 hour for content).',
				],
				5
			);
		}

		// Object cache.
		if ( ! $analysis['has_object_cache'] ) {
			$recommendations[] = new Recommendation(
				'Implement object caching (Redis)',
				'No persistent object cache detected. Object cache dramatically reduces database queries by storing in memory.',
				Recommendation::IMPACT_HIGH,
				Recommendation::EFFORT_MEDIUM,
				Recommendation::CATEGORY_CACHING,
				[
					'Install Redis on the server (or use your hosting provider\'s Redis).',
					'Install the Redis Object Cache plugin (`wp plugin install redis-cache --activate`).',
					'Set `WP_REDIS_HOST`, `WP_REDIS_PORT` in wp-config.php.',
					'Enable object cache: `wp redis enable`.',
				],
				25,
				'ttfb'
			);
		} else {
			$type = $analysis['object_cache_type'] ?? 'unknown';
			$recommendations[] = new Recommendation(
				sprintf( 'Optimize object cache (%s) configuration', $type ),
				sprintf( 'Object cache is active (%s). Tuning can further improve performance.', $type ),
				Recommendation::IMPACT_LOW,
				Recommendation::EFFORT_LOW,
				Recommendation::CATEGORY_CACHING,
				[
					'Monitor cache hit rate (aim for > 80%).',
					'Adjust max memory for Redis (default 256MB, increase for larger sites).',
					'Set an appropriate eviction policy: `allkeys-lru`.',
					'Ensure cache persistence across deployments.',
				],
				3
			);
		}

		// CDN.
		$cdnDetected = $this->detectCdn();
		if ( ! $cdnDetected ) {
			$recommendations[] = new Recommendation(
				'Add a CDN for static assets',
				'No CDN detected. A CDN offloads static asset delivery, reduces server load, and improves global TTFB.',
				Recommendation::IMPACT_HIGH,
				Recommendation::EFFORT_MEDIUM,
				Recommendation::CATEGORY_CACHING,
				[
					'Sign up for a CDN: Cloudflare (free/paid), BunnyCDN, or KeyCDN.',
					'Point your DNS to the CDN or use a plugin to rewrite asset URLs.',
					'Set cache TTL to 1 year for fingerprinted assets (versioned JS/CSS).',
					'Enable Brotli compression on the CDN for smaller file transfers.',
				],
				20,
				'ttfb'
			);
		}

		// Browser caching.
		$cacheHeaders = $analysis['server_cache_headers'];
		if ( empty( $cacheHeaders['cache_control'] ) ) {
			$recommendations[] = new Recommendation(
				'Set browser caching headers',
				'No Cache-Control headers detected. Browser caching reduces repeat-visit load times.',
				Recommendation::IMPACT_MEDIUM,
				Recommendation::EFFORT_LOW,
				Recommendation::CATEGORY_CACHING,
				[
					'Add to .htaccess or nginx config: `location ~* \.(jpg|jpeg|png|gif|ico|css|js)$ { expires 365d; }`.',
					'Set Cache-Control: public, max-age=31536000, immutable for fingerprinted assets.',
					'Set Cache-Control: no-cache for HTML pages (let page cache handle these).',
				],
				8
			);
		}

		// Opcache.
		if ( ! $analysis['opcache_enabled'] ) {
			$recommendations[] = new Recommendation(
				'Enable PHP OpCache',
				'OPcache is disabled. OPcache stores compiled PHP scripts in shared memory, eliminating the need to recompile on every request.',
				Recommendation::IMPACT_HIGH,
				Recommendation::EFFORT_LOW,
				Recommendation::CATEGORY_CACHING,
				[
					'Enable in php.ini: `opcache.enable=1`.',
					'Suggested settings: opcache.memory_consumption=256, opcache.max_accelerated_files=10000.',
					'Set opcache.revalidate_freq=2 to check for file changes every 2 seconds.',
				],
				10,
				'ttfb'
			);
		} else {
			$stats = $analysis['opcache_statistics'] ?? [];
			if ( ! empty( $stats ) && $stats['cache_full'] ) {
				$recommendations[] = new Recommendation(
					'Increase OPcache memory',
					sprintf(
						'OPcache is %d%% full (%s used / %s available). A full cache means scripts are evicted and recompiled.',
						$stats['memory_usage_pct'] ?? 0,
						$this->formatBytes( $stats['used_memory'] ?? 0 ),
						$this->formatBytes( $stats['available_memory'] ?? 0 )
					),
					Recommendation::IMPACT_MEDIUM,
					Recommendation::EFFORT_LOW,
					Recommendation::CATEGORY_CACHING,
					[
						'Increase `opcache.memory_consumption` in php.ini (try 512MB).',
						'Increase `opcache.max_accelerated_files` (try 20000).',
					],
					5
				);
			}
		}

		return $recommendations;
	}

	/**
	 * Detect whether page caching and object caching are active.
	 */
	private function detectCaching(): void {
		// WP_CACHE constant indicates page caching is enabled.
		$this->hasPageCache = defined( 'WP_CACHE' ) && WP_CACHE;

		// Detect popular page caching plugins.
		if ( ! $this->hasPageCache ) {
			$cachePlugins = [
				'wp-rocket/wp-rocket.php',
				'wp-super-cache/wp-cache.php',
				'w3-total-cache/w3-total-cache.php',
				'litespeed-cache/litespeed-cache.php',
				'cache-enabler/cache-enabler.php',
				'comet-cache/comet-cache.php',
				'sg-cachepress/sg-cachepress.php',
				'hummingbird-performance/wp-hummingbird.php',
				'autoptimize/autoptimize.php',
				'flying-press/flying-press.php',
			];

			foreach ( $cachePlugins as $plugin ) {
				if ( is_plugin_active( $plugin ) ) {
					$this->hasPageCache = true;
					break;
				}
			}
		}

		// Check for object cache drop-in.
		$this->hasObjectCache = (bool) wp_using_ext_object_cache();

		// Also check for Redis or Memcached plugins.
		if ( ! $this->hasObjectCache ) {
			$objectCachePlugins = [
				'redis-cache/redis-cache.php',
				'memcached/memcached.php',
			];

			foreach ( $objectCachePlugins as $plugin ) {
				if ( is_plugin_active( $plugin ) ) {
					$this->hasObjectCache = true;
					break;
				}
			}
		}
	}

	/**
	 * Detect which object cache backend is in use.
	 *
	 * @return string 'redis', 'memcached', or 'unknown'.
	 */
	private function detectObjectCacheType(): string {
		if ( defined( 'WP_REDIS_HOST' ) || defined( 'WP_REDIS_SERVERS' ) ) {
			return 'redis';
		}

		if ( class_exists( '\Memcached' ) || defined( 'MEMCACHED_SERVERS' ) ) {
			return 'memcached';
		}

		if ( file_exists( WP_CONTENT_DIR . '/object-cache.php' ) ) {
			return 'drop-in';
		}

		return 'unknown';
	}

	/**
	 * Detect if a CDN is in use by checking common CDN headers or constants.
	 *
	 * @return bool True if a CDN is detected.
	 */
	private function detectCdn(): bool {
		// Check for CDN-related constants.
		if ( defined( 'CDN_ENABLED' ) && CDN_ENABLED ) {
			return true;
		}

		if ( defined( 'WPMU_CDN_URL' ) && '' !== WPMU_CDN_URL ) {
			return true;
		}

		// Check for Cloudflare header.
		if ( isset( $_SERVER['HTTP_CF_RAY'] ) || isset( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ) {
			return true;
		}

		// Check for common CDN plugin constants.
		$cdnConstants = [
			'LSWCP_TAG',
			'BREEZE_CDN_URL',
			'SWCF_CDN_URL',
		];

		foreach ( $cdnConstants as $constant ) {
			if ( defined( $constant ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Check if .htaccess contains cache headers.
	 *
	 * @return bool True if cache headers are found in .htaccess.
	 */
	private function checkHtaccessCacheHeaders(): bool {
		$htaccess = ABSPATH . '.htaccess';
		if ( ! file_exists( $htaccess ) ) {
			return false;
		}

		$content = file_get_contents( $htaccess ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		if ( false === $content ) {
			return false;
		}

		return str_contains( $content, 'EXPIRES' )
			|| str_contains( $content, 'Cache-Control' )
			|| str_contains( $content, 'Header set Cache' );
	}

	/**
	 * Check server response headers for caching directives.
	 *
	 * @return array<string, mixed> Server caching headers.
	 */
	private function checkServerHeaders(): array {
		// In WP-CLI context, we cannot easily check remote headers.
		// Return what we can introspect locally.
		$home_url = home_url( '/' );
		$headers  = [];

		if ( function_exists( 'wp_remote_head' ) ) {
			$response = wp_remote_head( $home_url, [ 'timeout' => 5 ] );
			if ( ! is_wp_error( $response ) ) {
				$headers = wp_remote_retrieve_headers( $response );
			}
		}

		return [
			'cache_control' => $headers['cache-control'] ?? null,
			'expires'       => $headers['expires'] ?? null,
			'pragma'        => $headers['pragma'] ?? null,
			'cf_cache_status' => $headers['cf-cache-status'] ?? null,
		];
	}

	/**
	 * Get OPcache statistics.
	 *
	 * @return array<string, mixed> OPcache stats or empty array.
	 */
	private function getOpcacheStats(): array {
		if ( ! function_exists( 'opcache_get_status' ) ) {
			return [];
		}

		$status = opcache_get_status( false );
		if ( ! is_array( $status ) ) {
			return [];
		}

		$memory = $status['memory_usage'] ?? [];
		$stats  = $status['opcache_statistics'] ?? [];

		$used  = $memory['used_memory'] ?? 0;
		$free  = $memory['free_memory'] ?? 0;
		$total = $used + $free;
		$pct   = $total > 0 ? (int) round( ( $used / $total ) * 100 ) : 0;

		return [
			'memory_usage_pct'   => $pct,
			'used_memory'        => $used,
			'available_memory'   => $free,
			'cached_scripts'     => $stats['num_cached_scripts'] ?? 0,
			'hits'               => $stats['hits'] ?? 0,
			'misses'             => $stats['misses'] ?? 0,
			'cache_full'         => $pct > 90,
			'hit_rate'           => $this->calculateHitRate( $stats ),
		];
	}

	/**
	 * Calculate OPcache hit rate percentage.
	 *
	 * @param array<string, mixed> $stats OPcache statistics.
	 * @return float Hit rate 0-100.
	 */
	private function calculateHitRate( array $stats ): float {
		$hits   = (int) ( $stats['hits'] ?? 0 );
		$misses = (int) ( $stats['misses'] ?? 0 );
		$total  = $hits + $misses;

		if ( 0 === $total ) {
			return 0.0;
		}

		return round( ( $hits / $total ) * 100, 1 );
	}

	/**
	 * Format bytes into a human-readable string.
	 *
	 * @param int $bytes Number of bytes.
	 * @return string Formatted size.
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
