<?php
/**
 * Performance Command
 *
 * Main WP-CLI command for the performance optimization system. Provides
 * subcommands for auditing, reporting, monitoring, and cache warming.
 *
 * ## USAGE
 *
 *     wp perf audit <url> [--strategy=<strategy>] [--format=<format>]
 *     wp perf report <url> [--format=<format>]
 *     wp perf monitor [--url=<url>] [--format=<format>]
 *     wp perf warmup [--urls=<urls>] [--concurrency=<n>]
 *
 * @package ModernTheme\Performance
 * @since   1.0.0
 */

declare(strict_types=1);

namespace ModernTheme\Performance\Command;

use ModernTheme\Performance\Data\MetricsStore;
use ModernTheme\Performance\Report\Recommendation;
use ModernTheme\Performance\Report\ReportBuilder;
use ModernTheme\Performance\Report\ReportFormatter;
use ModernTheme\Performance\Services\AssetService;
use ModernTheme\Performance\Services\CacheService;
use ModernTheme\Performance\Services\DatabaseService;
use ModernTheme\Performance\Services\ImageService;
use ModernTheme\Performance\Services\MonitorService;
use ModernTheme\Performance\Services\PageSpeedService;
use ModernTheme\Performance\Services\WarmupService;

// Prevent direct access.
if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit;
}

/**
 * WordPress performance audit and optimization commands.
 */
class PerfCommand {

	/**
	 * Run a complete performance audit on a URL.
	 *
	 * Analyzes page speed, database health, assets, images, and caching
	 * configuration. Produces a structured report with prioritized
	 * recommendations.
	 *
	 * ## OPTIONS
	 *
	 * <url>
	 * : The URL to audit (e.g., https://example.com).
	 *
	 * [--strategy=<strategy>]
	 * : Lighthouse strategy. Default: mobile.
	 * ---
	 * default: mobile
	 * options:
	 *   - mobile
	 *   - desktop
	 * ---
	 *
	 * [--format=<format>]
	 * : Output format. Default: table.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 *   - html
	 * ---
	 *
	 * [--skip-pagespeed]
	 * : Skip the PageSpeed Insights API check (offline mode).
	 *
	 * [--skip-database]
	 * : Skip the database analysis.
	 *
	 * [--skip-assets]
	 * : Skip the asset analysis.
	 *
	 * [--skip-images]
	 * : Skip the image analysis.
	 *
	 * [--skip-caching]
	 * : Skip the caching analysis.
	 *
	 * ## EXAMPLES
	 *
	 *     wp perf audit https://example.com
	 *     wp perf audit https://example.com --strategy=desktop --format=json
	 *     wp perf audit https://example.com --skip-pagespeed
	 */
	public function audit( array $args, array $assoc_args ): void {
		$url = $args[0] ?? '';

		if ( '' === $url ) {
			\WP_CLI::error( 'A URL is required. Usage: wp perf audit <url>' );
		}

		$format    = $assoc_args['format'] ?? 'table';
		$strategy  = $assoc_args['strategy'] ?? 'mobile';

		\WP_CLI::log( sprintf( 'Starting performance audit for: %s', $url ) );
		\WP_CLI::log( sprintf( 'Strategy: %s | Format: %s', $strategy, $format ) );
		\WP_CLI::log( '' );

		$builder = new ReportBuilder();
		$builder->setUrl( $url );
		$builder->setMetadata( 'strategy', $strategy );
		$builder->setMetadata( 'wp_version', get_bloginfo( 'version' ) );
		$builder->setMetadata( 'php_version', PHP_VERSION );

		$allScores  = [];
		$startTime  = microtime( true );

		// -----------------------------------------------------------------------
		// 1. PageSpeed Analysis
		// -----------------------------------------------------------------------
		if ( ! isset( $assoc_args['skip-pagespeed'] ) ) {
			\WP_CLI::log( 'Fetching PageSpeed Insights data...' );
			try {
				$config        = $this->getConfig();
				$apiKey        = $config['pagespeed']['api_key'] ?? '';
				$pageSpeed     = new PageSpeedService( $apiKey, 30, $strategy );
				$psResult      = $pageSpeed->audit( $url );

				if ( $psResult['success'] ) {
					$builder->setMetric( 'performance_score', $psResult['score'] );
					$builder->setMetric( 'lcp', $psResult['metrics']['largest_contentful_paint']['display_value'] ?? 'N/A' );
					$builder->setMetric( 'fcp', $psResult['metrics']['first_contentful_paint']['display_value'] ?? 'N/A' );
					$builder->setMetric( 'cls', $psResult['metrics']['cumulative_layout_shift']['display_value'] ?? 'N/A' );
					$builder->setMetric( 'tbt', $psResult['metrics']['total_blocking_time']['display_value'] ?? 'N/A' );
					$builder->setMetric( 'si', $psResult['metrics']['speed_index']['display_value'] ?? 'N/A' );

					$builder->setMetrics( $psResult['scores'] ?? [] );
					$builder->setMetric( 'core_web_vitals', $psResult['core_web_vitals'] ?? [] );

					if ( null !== $psResult['score'] ) {
						$allScores[] = $psResult['score'];
					}

					// Generate recommendations from opportunities.
					$this->addPageSpeedRecommendations( $builder, $psResult );

					\WP_CLI::success( sprintf(
						'PageSpeed score: %d/100',
						$psResult['score'] ?? 'N/A'
					) );
				} else {
					$builder->addError( sprintf( 'PageSpeed API: %s', $psResult['error'] ?? 'Unknown error' ) );
					\WP_CLI::warning( sprintf( 'PageSpeed API error: %s', $psResult['error'] ?? 'Unknown error' ) );
				}
			} catch ( \Throwable $e ) {
				$builder->addError( sprintf( 'PageSpeed exception: %s', $e->getMessage() ) );
				\WP_CLI::warning( sprintf( 'PageSpeed analysis failed: %s', $e->getMessage() ) );
			}
		} else {
			\WP_CLI::log( 'Skipping PageSpeed analysis (--skip-pagespeed).' );
		}

		// -----------------------------------------------------------------------
		// 2. Database Analysis
		// -----------------------------------------------------------------------
		if ( ! isset( $assoc_args['skip-database'] ) ) {
			\WP_CLI::log( 'Analyzing database...' );
			try {
				$database  = new DatabaseService();
				$dbAnalysis = $database->analyze();
				$dbRecs    = $database->generateRecommendations( $dbAnalysis );

				$builder->addRecommendations( $dbRecs );
				$builder->setMetric( 'db_tables', count( $dbAnalysis['tables'] ) );
				$builder->setMetric( 'db_autoload_size', $dbAnalysis['autoloaded_options']['total_size_bytes'] ?? 0 );
				$builder->setMetric( 'db_transients', $dbAnalysis['transients']['count'] ?? 0 );
				$builder->setMetric( 'db_revisions', $dbAnalysis['revisions']['total_revisions'] ?? 0 );

				\WP_CLI::success( sprintf(
					'Database: %d tables, %d transients, %d KB autoload',
					count( $dbAnalysis['tables'] ),
					$dbAnalysis['transients']['count'] ?? 0,
					(int) ( ( $dbAnalysis['autoloaded_options']['total_size_bytes'] ?? 0 ) / 1024 )
				) );
			} catch ( \Throwable $e ) {
				$builder->addError( sprintf( 'Database analysis error: %s', $e->getMessage() ) );
				\WP_CLI::warning( sprintf( 'Database analysis failed: %s', $e->getMessage() ) );
			}
		} else {
			\WP_CLI::log( 'Skipping database analysis (--skip-database).' );
		}

		// -----------------------------------------------------------------------
		// 3. Asset Analysis
		// -----------------------------------------------------------------------
		if ( ! isset( $assoc_args['skip-assets'] ) ) {
			\WP_CLI::log( 'Analyzing frontend assets...' );
			try {
				$assets    = new AssetService();
				$asAnalysis = $assets->analyze();
				$asRecs    = $assets->generateRecommendations( $asAnalysis );

				$builder->addRecommendations( $asRecs );
				$builder->setMetric( 'assets_scripts', $asAnalysis['total_scripts'] ?? 0 );
				$builder->setMetric( 'assets_styles', $asAnalysis['total_styles'] ?? 0 );
				$builder->setMetric( 'assets_header_scripts', $asAnalysis['header_scripts'] ?? 0 );

				\WP_CLI::success( sprintf(
					'Assets: %d scripts, %d styles, %d in header',
					$asAnalysis['total_scripts'] ?? 0,
					$asAnalysis['total_styles'] ?? 0,
					$asAnalysis['header_scripts'] ?? 0
				) );
			} catch ( \Throwable $e ) {
				$builder->addError( sprintf( 'Asset analysis error: %s', $e->getMessage() ) );
				\WP_CLI::warning( sprintf( 'Asset analysis failed: %s', $e->getMessage() ) );
			}
		} else {
			\WP_CLI::log( 'Skipping asset analysis (--skip-assets).' );
		}

		// -----------------------------------------------------------------------
		// 4. Image Analysis
		// -----------------------------------------------------------------------
		if ( ! isset( $assoc_args['skip-images'] ) ) {
			\WP_CLI::log( 'Analyzing images...' );
			try {
				$images    = new ImageService();
				$imAnalysis = $images->analyze( 100 );
				$imRecs    = $images->generateRecommendations( $imAnalysis );

				$builder->addRecommendations( $imRecs );
				$builder->setMetric( 'images_scanned', $imAnalysis['total_scanned'] ?? 0 );
				$builder->setMetric( 'images_oversized', count( $imAnalysis['oversized'] ?? [] ) );
				$builder->setMetric( 'images_missing_webp', count( $imAnalysis['no_webp'] ?? [] ) );
				$builder->setMetric( 'images_missing_alt', $imAnalysis['total_missing_alt'] ?? 0 );

				\WP_CLI::success( sprintf(
					'Images: %d scanned, %d oversized, %d missing WebP',
					$imAnalysis['total_scanned'] ?? 0,
					count( $imAnalysis['oversized'] ?? [] ),
					count( $imAnalysis['no_webp'] ?? [] )
				) );
			} catch ( \Throwable $e ) {
				$builder->addError( sprintf( 'Image analysis error: %s', $e->getMessage() ) );
				\WP_CLI::warning( sprintf( 'Image analysis failed: %s', $e->getMessage() ) );
			}
		} else {
			\WP_CLI::log( 'Skipping image analysis (--skip-images).' );
		}

		// -----------------------------------------------------------------------
		// 5. Caching Analysis
		// -----------------------------------------------------------------------
		if ( ! isset( $assoc_args['skip-caching'] ) ) {
			\WP_CLI::log( 'Analyzing caching configuration...' );
			try {
				$cache    = new CacheService();
				$caAnalysis = $cache->analyze();
				$caRecs   = $cache->generateRecommendations( $caAnalysis );

				$builder->addRecommendations( $caRecs );
				$builder->setMetric( 'cache_page_cache', $caAnalysis['has_page_cache'] ?? false );
				$builder->setMetric( 'cache_object_cache', $caAnalysis['has_object_cache'] ?? false );
				$builder->setMetric( 'cache_opcache', $caAnalysis['opcache_enabled'] ?? false );
				$builder->setMetric( 'cache_wp_cache_const', $caAnalysis['wp_cache_constant'] ?? false );

				\WP_CLI::success( sprintf(
					'Caching: page=%s, object=%s, opcache=%s',
					$caAnalysis['has_page_cache'] ? 'yes' : 'no',
					$caAnalysis['has_object_cache'] ? 'yes' : 'no',
					$caAnalysis['opcache_enabled'] ? 'yes' : 'no'
				) );
			} catch ( \Throwable $e ) {
				$builder->addError( sprintf( 'Caching analysis error: %s', $e->getMessage() ) );
				\WP_CLI::warning( sprintf( 'Caching analysis failed: %s', $e->getMessage() ) );
			}
		} else {
			\WP_CLI::log( 'Skipping caching analysis (--skip-caching).' );
		}

		// -----------------------------------------------------------------------
		// Finalize Score
		// -----------------------------------------------------------------------
		if ( ! empty( $allScores ) ) {
			$averageScore = (int) round( array_sum( $allScores ) / count( $allScores ) );
			$builder->setScore( $averageScore );
		}

		$elapsed = round( microtime( true ) - $startTime, 2 );
		$builder->setMetadata( 'duration_seconds', $elapsed );
		$builder->setMetadata( 'command', 'audit' );

		// Build and output the report.
		$report = $builder->build();

		\WP_CLI::log( '' );
		\WP_CLI::log( sprintf( 'Audit completed in %.1f seconds.', $elapsed ) );
		\WP_CLI::log( '' );

		$this->outputReport( $report, $format );

		// Record metrics. Non-fatal — a storage failure shouldn't fail an
		// otherwise-successful audit — but it must still be visible.
		try {
			$monitor = new MonitorService( new MetricsStore() );
			$monitor->recordAudit( $url, $report );
		} catch ( \Throwable $e ) {
			\WP_CLI::warning( sprintf( 'Failed to record audit metrics: %s', $e->getMessage() ) );
		}
	}

	/**
	 * Generate a formatted report from stored metrics.
	 *
	 * ## OPTIONS
	 *
	 * [<url>]
	 * : The URL to generate a report for. Defaults to home URL.
	 *
	 * [--format=<format>]
	 * : Output format. Default: table.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 *   - html
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp perf report
	 *     wp perf report https://example.com --format=html
	 */
	public function report( array $args, array $assoc_args ): void {
		$url    = $args[0] ?? home_url( '/' );
		$format = $assoc_args['format'] ?? 'table';

		$monitor = new MonitorService( new MetricsStore() );
		$data    = $monitor->getDashboardData( $url );

		if ( 'json' === $format ) {
			$formatter = new ReportFormatter();
			\WP_CLI::line( $formatter->formatJson( $data ) );
		} elseif ( 'html' === $format ) {
			$formatter = new ReportFormatter();
			\WP_CLI::line( $formatter->formatHtml( $data ) );
		} else {
			$latest = $data['latest'] ?? [];

			\WP_CLI::log( sprintf( 'Performance Report for: %s', $data['url'] ) );
			\WP_CLI::log( str_repeat( '-', 72 ) );
			\WP_CLI::log( sprintf( 'Latest snapshot: %s', $data['latest_time'] ?? 'No data' ) );

			if ( ! empty( $latest ) ) {
				\WP_CLI::log( '' );
				\WP_CLI::log( 'Latest Metrics:' );
				$rows = [];
				foreach ( $latest as $key => $value ) {
					$display = is_scalar( $value ) ? (string) $value : wp_json_encode( $value );
					$rows[]  = [ 'Metric' => $key, 'Value' => $display ];
				}
				\WP_CLI\Utils\format_items( 'table', $rows, [ 'Metric', 'Value' ] );
			}

			\WP_CLI::log( '' );
			\WP_CLI::log( sprintf( 'Tracked URLs: %d', count( $data['tracked_urls'] ?? [] ) ) );
			\WP_CLI::log( sprintf( 'Snapshots stored: %d', count( $data['snapshots'] ?? [] ) ) );
			\WP_CLI::log( '' );
			\WP_CLI::log( 'Health Check:' );
			$this->displayHealth( $data['health'] ?? [] );
		}
	}

	/**
	 * Display the monitoring dashboard with trends and health data.
	 *
	 * ## OPTIONS
	 *
	 * [--url=<url>]
	 * : The URL to monitor. Defaults to home URL.
	 *
	 * [--format=<format>]
	 * : Output format. Default: table.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp perf monitor
	 *     wp perf monitor --url=https://example.com --format=json
	 */
	public function monitor( array $args, array $assoc_args ): void {
		$url    = $assoc_args['url'] ?? home_url( '/' );
		$format = $assoc_args['format'] ?? 'table';

		$monitor     = new MonitorService( new MetricsStore() );
		$dashboard   = $monitor->getDashboardData( $url );
		$health      = $dashboard['health'] ?? [];

		if ( 'json' === $format ) {
			$formatter = new ReportFormatter();
			\WP_CLI::line( $formatter->formatJson( $dashboard ) );
			return;
		}

		// Table output.
		\WP_CLI::log( '=== PERFORMANCE MONITOR DASHBOARD ===' );
		\WP_CLI::log( sprintf( 'URL: %s', $dashboard['url'] ) );
		\WP_CLI::log( sprintf( 'Last updated: %s', $dashboard['latest_time'] ?? 'Never' ) );
		\WP_CLI::log( '' );

		// Latest metrics.
		$latest = $dashboard['latest'] ?? [];
		if ( ! empty( $latest ) ) {
			\WP_CLI::log( 'Current Metrics:' );
			$rows = [];
			foreach ( $latest as $key => $value ) {
				if ( is_scalar( $value ) ) {
					$rows[] = [ 'Metric' => $key, 'Value' => (string) $value ];
				}
			}
			\WP_CLI\Utils\format_items( 'table', $rows, [ 'Metric', 'Value' ] );
			\WP_CLI::log( '' );
		}

		// Health.
		\WP_CLI::log( 'System Health:' );
		$this->displayHealth( $health );

		// Tracked URLs.
		$tracked = $dashboard['tracked_urls'] ?? [];
		\WP_CLI::log( sprintf( 'Tracked URLs: %d', count( $tracked ) ) );
		if ( ! empty( $tracked ) ) {
			foreach ( $tracked as $tu ) {
				\WP_CLI::log( sprintf( '  - %s (snapshots: %d)', $tu, count( $dashboard['snapshots'] ?? [] ) ) );
			}
		}
	}

	/**
	 * Warm the page cache by visiting URLs.
	 *
	 * ## OPTIONS
	 *
	 * [--urls=<urls>]
	 * : Comma-separated list of URLs to warm. If omitted, discovers URLs automatically.
	 *
	 * [--concurrency=<n>]
	 * : Number of concurrent requests. Default: 5.
	 *
	 * [--max-urls=<n>]
	 * : Maximum URLs to warm (auto-discover mode). Default: 100.
	 *
	 * [--timeout=<seconds>]
	 * : Request timeout per URL. Default: 10.
	 *
	 * ## EXAMPLES
	 *
	 *     wp perf warmup
	 *     wp perf warmup --urls=https://example.com/,https://example.com/about
	 *     wp perf warmup --concurrency=10 --max-urls=50
	 */
	public function warmup( array $args, array $assoc_args ): void {
		$concurrency = (int) ( $assoc_args['concurrency'] ?? 5 );
		$timeout     = (int) ( $assoc_args['timeout'] ?? 10 );
		$maxUrls     = (int) ( $assoc_args['max-urls'] ?? 100 );

		$warmup = new WarmupService( $concurrency, $timeout, true );

		// Determine URLs to warm.
		if ( ! empty( $assoc_args['urls'] ) ) {
			$urls = explode( ',', $assoc_args['urls'] );
			$urls = array_map( 'trim', $urls );
			$urls = array_filter( $urls, [ $warmup, 'isValidUrl' ] );
		} else {
			\WP_CLI::log( 'Discovering URLs to warm...' );
			$urls = $warmup->getDefaultUrls( $maxUrls );
		}

		if ( empty( $urls ) ) {
			\WP_CLI::error( 'No valid URLs provided or discovered for cache warming.' );
		}

		\WP_CLI::log( sprintf( 'Warming cache for %d URLs (concurrency: %d)...', count( $urls ), $concurrency ) );

		$startTime = microtime( true );
		$results   = $warmup->warmup( array_values( $urls ) );
		$elapsed   = round( microtime( true ) - $startTime, 2 );

		\WP_CLI::log( '' );
		\WP_CLI::log( sprintf( 'Warmup completed in %.1f seconds.', $elapsed ) );
		\WP_CLI::success( sprintf(
			'%d/%d URLs warmed successfully.',
			$results['success'],
			$results['total']
		) );

		if ( $results['failed'] > 0 ) {
			\WP_CLI::warning( sprintf( '%d URLs failed to warm.', $results['failed'] ) );
			if ( ! empty( $results['errors'] ) ) {
				\WP_CLI::log( 'Errors:' );
				foreach ( $results['errors'] as $error ) {
					\WP_CLI::log( sprintf( '  - %s', $error ) );
				}
			}
		}
	}

	/**
	 * Add PageSpeed-derived recommendations to the report builder.
	 *
	 * @param ReportBuilder $builder  The report builder.
	 * @param array         $result   The PageSpeed audit result.
	 */
	private function addPageSpeedRecommendations( ReportBuilder $builder, array $result ): void {
		if ( ! empty( $result['opportunities'] ) ) {
			foreach ( $result['opportunities'] as $opp ) {
				$wastedMs = (int) ( $opp['wasted_ms'] ?? 0 );
				$impact   = $wastedMs > 2000
					? Recommendation::IMPACT_HIGH
					: ( $wastedMs > 500 ? Recommendation::IMPACT_MEDIUM : Recommendation::IMPACT_LOW );

				$builder->addRecommendation(
					new Recommendation(
						$opp['title'] ?? 'Optimize opportunity',
						$opp['description'] ?? '',
						$impact,
						Recommendation::EFFORT_MEDIUM,
						Recommendation::CATEGORY_PAGE_SPEED,
						[
							sprintf( 'Investigate "%s" in Lighthouse.', $opp['title'] ?? '' ),
							'Run a focused audit for this specific opportunity.',
						],
						min( 20, (int) round( $wastedMs / 100 ) ),
						'lcp'
					)
				);
			}
		}

		// Core Web Vitals recommendations.
		$cww = $result['core_web_vitals'] ?? [];
		if ( isset( $cww['lcp']['overall_category'] ) && 'poor' === $cww['lcp']['overall_category'] ) {
			$builder->addRecommendation(
				new Recommendation(
					'Improve Largest Contentful Paint (LCP)',
					sprintf(
						'LCP is in the "poor" range at %d ms. Target is under 2500 ms.',
						$cww['lcp']['p75'] ?? 0
					),
					Recommendation::IMPACT_HIGH,
					Recommendation::EFFORT_HIGH,
					Recommendation::CATEGORY_PAGE_SPEED,
					[
						'Optimize the LCP element (usually a hero image or heading).',
						'Preload the LCP image: `<link rel="preload" as="image" href="...">`.',
						'Compress and resize the LCP image to < 100 KB.',
						'Ensure the LCP element is server-side rendered, not client-side.',
						'Improve server response time (TTFB).',
					],
					20,
					'lcp'
				)
			);
		}

		if ( isset( $cww['cls']['overall_category'] ) && 'poor' === $cww['cls']['overall_category'] ) {
			$builder->addRecommendation(
				new Recommendation(
					'Reduce Cumulative Layout Shift (CLS)',
					sprintf(
						'CLS is in the "poor" range at %.2f. Target is under 0.1.',
						$cww['cls']['p75'] ?? 0
					),
					Recommendation::IMPACT_MEDIUM,
					Recommendation::EFFORT_MEDIUM,
					Recommendation::CATEGORY_PAGE_SPEED,
					[
						'Add explicit width and height attributes to all images and embeds.',
						'Reserve space for dynamic content (ads, embeds, banners).',
						'Use `aspect-ratio` CSS property for responsive containers.',
						'Ensure web fonts use `font-display: swap` to prevent invisible text.',
					],
					12,
					'cls'
				)
			);
		}

		if ( isset( $cww['fid']['overall_category'] ) && 'poor' === $cww['fid']['overall_category'] ) {
			$builder->addRecommendation(
				new Recommendation(
					'Improve First Input Delay (FID) / Interaction to Next Paint (INP)',
					'First Input Delay is in the "poor" range. Users experience noticeable delay when interacting.',
					Recommendation::IMPACT_MEDIUM,
					Recommendation::EFFORT_HIGH,
					Recommendation::CATEGORY_PAGE_SPEED,
					[
						'Break up long JavaScript tasks (>50ms).',
						'Use code splitting to load non-critical JS lazily.',
						'Debounce/resize event handlers, avoid forced layouts.',
						'Use a web worker for heavy processing tasks.',
						'Consider removing or deferring third-party scripts.',
					],
					10,
					'inp'
				)
			);
		}
	}

	/**
	 * Output the report in the requested format.
	 *
	 * @param array  $report The structured report.
	 * @param string $format Output format (table, json, html).
	 */
	private function outputReport( array $report, string $format ): void {
		$formatter = new ReportFormatter();

		switch ( $format ) {
			case 'json':
				\WP_CLI::line( $formatter->formatJson( $report ) );
				break;

			case 'html':
				\WP_CLI::line( $formatter->formatHtml( $report ) );
				break;

			case 'table':
			default:
				// Score and grade.
				$grade = $report['summary']['grade'] ?? 'N/A';
				$score = $report['score'] ?? 'N/A';
				\WP_CLI::log( sprintf( 'Overall Score: %d/100 (Grade: %s)', $score, $grade ) );
				\WP_CLI::log( '' );

				// Category breakdown.
				\WP_CLI::log( 'Category Breakdown:' );
				\WP_CLI::log( $formatter->formatCategoryTable( $report['categories'] ?? [] ) );

				// Metrics summary.
				$metrics = $report['metrics'] ?? [];
				if ( ! empty( $metrics ) ) {
					\WP_CLI::log( 'Key Metrics:' );
					$metricRows = [];
					foreach ( $metrics as $key => $value ) {
						if ( is_scalar( $value ) && ! is_bool( $value ) ) {
							$metricRows[] = [ 'Metric' => $key, 'Value' => (string) $value ];
						} elseif ( is_bool( $value ) ) {
							$metricRows[] = [ 'Metric' => $key, 'Value' => $value ? 'Yes' : 'No' ];
						}
					}
					if ( ! empty( $metricRows ) ) {
						\WP_CLI\Utils\format_items( 'table', $metricRows, [ 'Metric', 'Value' ] );
						\WP_CLI::log( '' );
					}
				}

				// Recommendations summary.
				$summary = $report['summary'] ?? [];
				\WP_CLI::log( sprintf(
					'Recommendations: %d total (%d high, %d medium, %d low)',
					$summary['total_recommendations'] ?? 0,
					$summary['high_impact'] ?? 0,
					$summary['medium_impact'] ?? 0,
					$summary['low_impact'] ?? 0
				) );

				// List top recommendations.
				$recs = $report['recommendations'] ?? [];
				if ( ! empty( $recs ) ) {
					\WP_CLI::log( '' );
					\WP_CLI::log( 'Top Recommendations (by priority):' );
					$displayRecs = array_slice( $recs, 0, 10 );
					$rows = [];
					foreach ( $displayRecs as $i => $rec ) {
						$rows[] = [
							'#'           => (string) ( $i + 1 ),
							'Impact'      => strtoupper( $rec['impact'] ?? '?' ),
							'Priority'    => (string) ( $rec['priority_score'] ?? 0 ),
							'Improvement' => ( $rec['estimated_improvement'] ?? 0 ) . '%',
							'Title'       => $rec['title'] ?? '',
						];
					}
					\WP_CLI\Utils\format_items( 'table', $rows, [ '#', 'Impact', 'Priority', 'Improvement', 'Title' ] );
				}

				// Errors.
				$errors = $report['errors'] ?? [];
				if ( ! empty( $errors ) ) {
					\WP_CLI::log( '' );
					\WP_CLI::warning( sprintf( 'Errors encountered: %d', count( $errors ) ) );
					foreach ( $errors as $error ) {
						\WP_CLI::log( sprintf( '  - %s', $error ) );
					}
				}
				break;
		}
	}

	/**
	 * Display health check data in a readable format.
	 *
	 * @param array<string, mixed> $health Health check data.
	 */
	private function displayHealth( array $health ): void {
		$rows = [];

		$fields = [
			'php_version'          => 'PHP Version',
			'wp_version'           => 'WP Version',
			'debug_mode'           => 'WP_DEBUG',
			'active_plugins'       => 'Active Plugins',
			'memory_limit'         => 'Memory Limit',
			'max_execution_time'   => 'Max Execution Time',
			'upload_max_filesize'  => 'Upload Max',
			'post_max_size'        => 'Post Max',
			'object_cache_enabled' => 'Object Cache',
			'page_cache_enabled'   => 'Page Cache',
			'https_active'         => 'HTTPS',
		];

		foreach ( $fields as $key => $label ) {
			if ( array_key_exists( $key, $health ) ) {
				$value = $health[ $key ];
				if ( is_bool( $value ) ) {
					$value = $value ? 'Yes' : 'No';
				}
				$rows[] = [ 'Check' => $label, 'Value' => (string) $value ];
			}
		}

		// Database size.
		if ( isset( $health['database_size'] ) && is_array( $health['database_size'] ) ) {
			$db = $health['database_size'];
			$rows[] = [ 'Check' => 'Database Size', 'Value' => $db['size_formatted'] ?? 'N/A' ];
			$rows[] = [ 'Check' => 'DB Tables', 'Value' => (string) ( $db['table_count'] ?? 'N/A' ) ];
		}

		// Cron health.
		if ( isset( $health['cron_health'] ) && is_array( $health['cron_health'] ) ) {
			$cron = $health['cron_health'];
			$status = ( 'ok' === ( $cron['status'] ?? '' ) ) ? 'Running' : 'Overdue';
			$rows[] = [ 'Check' => 'WP Cron', 'Value' => $status ];
		}

		\WP_CLI\Utils\format_items( 'table', $rows, [ 'Check', 'Value' ] );
	}

	/**
	 * Load configuration from config/performance.php.
	 *
	 * @return array<string, mixed> Configuration array.
	 */
	private function getConfig(): array {
		$configFile = dirname( __DIR__, 3 ) . '/config/performance.php';

		if ( file_exists( $configFile ) ) {
			$config = require $configFile;
			if ( is_array( $config ) ) {
				return $config;
			}
		}

		// Default configuration.
		return [
			'pagespeed' => [
				'api_key' => '',
				'timeout' => 30,
			],
			'database' => [
				'autoload_threshold'  => 524288,
				'transient_threshold' => 500,
				'revision_threshold'  => 10,
			],
			'images' => [
				'max_width'    => 2560,
				'max_height'   => 2560,
				'max_file_size' => 307200,
			],
			'reporting' => [
				'default_format' => 'table',
				'history_limit'  => 90,
			],
		];
	}
}
