<?php
/**
 * Client Report Command
 *
 * Runs a live performance audit and a security check for a domain and
 * renders them into a single, client-facing report (HTML or Markdown).
 *
 * This command does not implement its own performance-auditing or
 * security-hardening logic. It gathers data the same way the existing
 * commands already do:
 *   - Performance: the same ReportBuilder + PageSpeedService/
 *     DatabaseService/AssetService/ImageService/CacheService pipeline
 *     used by `wp perf audit` (see src/performance/Command/PerfCommand.php).
 *   - Security: AgencyAutomation\Automation\Optimizer\SecurityOptimizer::harden(),
 *     the same call SiteOptimizeCommand makes (see SiteOptimizeCommand.php).
 * The gathered data is then handed to ClientReportGenerator, which does
 * the actual rendering.
 *
 * ## USAGE
 *
 *     wp ai client-report <domain> [--format=html|md] [--output=<path>] [--client=<name>]
 *
 * @package AgencyAutomation\Automation\Command
 * @since   1.0.0
 */

declare(strict_types=1);

namespace AgencyAutomation\Automation\Command;

use AgencyAutomation\Automation\Optimizer\SecurityOptimizer;
use AgencyAutomation\Automation\Report\ClientReportGenerator;
use ModernTheme\Performance\Report\ReportBuilder;
use ModernTheme\Performance\Report\ReportFormatter;
use ModernTheme\Performance\Services\AssetService;
use ModernTheme\Performance\Services\CacheService;
use ModernTheme\Performance\Services\DatabaseService;
use ModernTheme\Performance\Services\ImageService;
use ModernTheme\Performance\Services\PageSpeedService;

// Prevent direct access.
if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit;
}

/**
 * Generates a single client-facing performance + security report.
 */
class ClientReportCommand {

	/**
	 * Generate a client-facing report for a domain.
	 *
	 * ## OPTIONS
	 *
	 * <domain>
	 * : The domain or URL to audit (e.g., example.com or https://example.com).
	 *
	 * [--format=<format>]
	 * : Output format. Default: html.
	 * ---
	 * default: html
	 * options:
	 *   - html
	 *   - md
	 * ---
	 *
	 * [--output=<path>]
	 * : File path to write the report to. If omitted, the report is printed to STDOUT.
	 *
	 * [--client=<name>]
	 * : Client-facing name/heading for the report. Defaults to the domain.
	 *
	 * [--skip-pagespeed]
	 * : Skip the PageSpeed Insights API check (offline mode).
	 *
	 * ## EXAMPLES
	 *
	 *     wp ai client-report example.com
	 *     wp ai client-report example.com --format=md --output=report.md
	 *     wp ai client-report https://example.com --client="Acme Corp" --format=html --output=acme-report.html
	 */
	public function __invoke( array $args, array $assoc_args ): void {
		$domain = $args[0] ?? '';

		if ( '' === $domain ) {
			\WP_CLI::error( 'A domain is required. Usage: wp ai client-report <domain>' );
			return;
		}

		$url        = $this->normalizeUrl( $domain );
		$format     = $assoc_args['format'] ?? 'html';
		$outputPath = $assoc_args['output'] ?? '';
		$clientName = $assoc_args['client'] ?? $domain;

		\WP_CLI::log( sprintf( 'Running performance audit for: %s', $url ) );
		$performanceData = $this->runPerformanceAudit( $url, $assoc_args );

		\WP_CLI::log( 'Running security check...' );
		$securityFindings = $this->runSecurityCheck();

		$generator = new ClientReportGenerator( new ReportBuilder(), new ReportFormatter() );
		$report    = $generator->generate( $performanceData, $securityFindings, $clientName, $format );

		if ( '' !== $outputPath ) {
			$written = @file_put_contents( $outputPath, $report );
			if ( false === $written ) {
				\WP_CLI::error( sprintf( 'Could not write report to "%s".', $outputPath ) );
				return;
			}
			\WP_CLI::success( sprintf( 'Client report written to "%s".', $outputPath ) );
			return;
		}

		\WP_CLI::line( $report );
		\WP_CLI::success( 'Client report generated.' );
	}

	/**
	 * Run a performance audit for a URL using the same service pipeline as
	 * PerfCommand::audit(), returning the structured report array.
	 *
	 * Every service is optional and failures are recorded as report
	 * errors rather than aborting the command — mirroring PerfCommand's
	 * behavior — so a partial/offline audit still produces a usable report.
	 *
	 * @param string                $url        The URL to audit.
	 * @param array<string, mixed> $assoc_args CLI flags (honors --skip-pagespeed).
	 * @return array<string, mixed> Structured performance report (ReportBuilder::build() shape).
	 */
	private function runPerformanceAudit( string $url, array $assoc_args ): array {
		$builder = new ReportBuilder();
		$builder->setUrl( $url );
		$builder->setMetadata( 'command', 'client-report' );

		$allScores = [];

		if ( ! isset( $assoc_args['skip-pagespeed'] ) ) {
			try {
				$pageSpeed = new PageSpeedService( '', 30, 'mobile' );
				$psResult  = $pageSpeed->audit( $url );

				if ( $psResult['success'] ?? false ) {
					$builder->setMetrics( $psResult['scores'] ?? [] );
					if ( null !== ( $psResult['score'] ?? null ) ) {
						$builder->setMetric( 'performance_score', $psResult['score'] );
						$allScores[] = $psResult['score'];
					}
				} else {
					$builder->addError( sprintf( 'PageSpeed API: %s', $psResult['error'] ?? 'Unknown error' ) );
				}
			} catch ( \Throwable $e ) {
				$builder->addError( sprintf( 'PageSpeed exception: %s', $e->getMessage() ) );
			}
		}

		try {
			$database   = new DatabaseService();
			$dbAnalysis = $database->analyze();
			$builder->addRecommendations( $database->generateRecommendations( $dbAnalysis ) );
			$builder->setMetric( 'db_tables', count( $dbAnalysis['tables'] ?? [] ) );
		} catch ( \Throwable $e ) {
			$builder->addError( sprintf( 'Database analysis error: %s', $e->getMessage() ) );
		}

		try {
			$assets     = new AssetService();
			$asAnalysis = $assets->analyze();
			$builder->addRecommendations( $assets->generateRecommendations( $asAnalysis ) );
			$builder->setMetric( 'assets_scripts', $asAnalysis['total_scripts'] ?? 0 );
			$builder->setMetric( 'assets_styles', $asAnalysis['total_styles'] ?? 0 );
		} catch ( \Throwable $e ) {
			$builder->addError( sprintf( 'Asset analysis error: %s', $e->getMessage() ) );
		}

		try {
			$images     = new ImageService();
			$imAnalysis = $images->analyze( 100 );
			$builder->addRecommendations( $images->generateRecommendations( $imAnalysis ) );
			$builder->setMetric( 'images_scanned', $imAnalysis['total_scanned'] ?? 0 );
		} catch ( \Throwable $e ) {
			$builder->addError( sprintf( 'Image analysis error: %s', $e->getMessage() ) );
		}

		try {
			$cache      = new CacheService();
			$caAnalysis = $cache->analyze();
			$builder->addRecommendations( $cache->generateRecommendations( $caAnalysis ) );
			$builder->setMetric( 'cache_page_cache', $caAnalysis['has_page_cache'] ?? false );
			$builder->setMetric( 'cache_object_cache', $caAnalysis['has_object_cache'] ?? false );
		} catch ( \Throwable $e ) {
			$builder->addError( sprintf( 'Caching analysis error: %s', $e->getMessage() ) );
		}

		if ( ! empty( $allScores ) ) {
			$builder->setScore( (int) round( array_sum( $allScores ) / count( $allScores ) ) );
		}

		return $builder->build();
	}

	/**
	 * Run the security hardening check, the same way SiteOptimizeCommand does.
	 *
	 * @return array{success: bool, performed: array<int, string>, warnings: array<int, string>}
	 */
	private function runSecurityCheck(): array {
		try {
			$optimizer = new SecurityOptimizer();
			return $optimizer->harden();
		} catch ( \Throwable $e ) {
			\WP_CLI::warning( sprintf( 'Security check failed: %s', $e->getMessage() ) );
			return [
				'success'   => false,
				'performed' => [],
				'warnings'  => [ sprintf( 'Security check could not be completed: %s', $e->getMessage() ) ],
			];
		}
	}

	/**
	 * Normalize a bare domain into a fully-qualified URL.
	 *
	 * @param string $domain Domain or URL.
	 * @return string Normalized URL.
	 */
	private function normalizeUrl( string $domain ): string {
		$domain = trim( $domain );

		if ( '' === $domain ) {
			return $domain;
		}

		if ( 0 === strpos( $domain, 'http://' ) || 0 === strpos( $domain, 'https://' ) ) {
			return $domain;
		}

		return 'https://' . $domain;
	}
}
