<?php
/**
 * Site Optimize Command
 *
 * Post-install optimization command. Applies performance tuning and
 * security hardening to an existing WordPress site without the full
 * deployment pipeline.
 *
 * ## USAGE
 *
 *     wp ai optimize [--perf] [--security] [--all]
 *
 * @package AgencyAutomation\Automation\Command
 * @since   1.0.0
 */

declare(strict_types=1);

namespace AgencyAutomation\Automation\Command;

use AgencyAutomation\Automation\Optimizer\PerformanceOptimizer;
use AgencyAutomation\Automation\Optimizer\SecurityOptimizer;

// Prevent direct access.
if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit;
}

/**
 * Optimizes an existing WordPress site for performance and security.
 */
class SiteOptimizeCommand {

	/**
	 * Run performance optimization and/or security hardening on the current site.
	 *
	 * ## OPTIONS
	 *
	 * [--perf]
	 * : Run performance optimization only.
	 *
	 * [--security]
	 * : Run security hardening only.
	 *
	 * [--all]
	 * : Run both performance and security (default).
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
	 *     wp ai optimize --all
	 *     wp ai optimize --perf
	 *     wp ai optimize --security --format=json
	 */
	public function __invoke( array $args, array $assoc_args ): void {
		$runPerf     = isset( $assoc_args['perf'] ) || isset( $assoc_args['all'] ) || ( ! isset( $assoc_args['perf'] ) && ! isset( $assoc_args['security'] ) );
		$runSecurity = isset( $assoc_args['security'] ) || isset( $assoc_args['all'] ) || ( ! isset( $assoc_args['perf'] ) && ! isset( $assoc_args['security'] ) );
		$format      = $assoc_args['format'] ?? 'table';

		$startTime = microtime( true );
		$results   = [];

		if ( $runPerf ) {
			\WP_CLI::log( 'Running performance optimization...' );
			$optimizer    = new PerformanceOptimizer();
			$perfResult   = $optimizer->optimize();
			$results['performance'] = $perfResult;

			foreach ( $perfResult['performed'] as $msg ) {
				\WP_CLI::log( sprintf( '  ✓ %s', $msg ) );
			}
			foreach ( $perfResult['errors'] as $error ) {
				\WP_CLI::warning( $error );
			}

			if ( $perfResult['success'] ) {
				\WP_CLI::success( 'Performance optimization complete.' );
			}
		}

		if ( $runSecurity ) {
			\WP_CLI::log( 'Running security hardening...' );
			$optimizer        = new SecurityOptimizer();
			$securityResult   = $optimizer->harden();
			$results['security'] = $securityResult;

			foreach ( $securityResult['performed'] as $msg ) {
				\WP_CLI::log( sprintf( '  ✓ %s', $msg ) );
			}
			foreach ( $securityResult['warnings'] as $warning ) {
				\WP_CLI::warning( $warning );
			}

			if ( $securityResult['success'] ) {
				\WP_CLI::success( 'Security hardening complete.' );
			}
		}

		$elapsed = round( microtime( true ) - $startTime, 2 );

		if ( 'json' === $format ) {
			\WP_CLI::line( json_encode( [
				'results' => $results,
				'duration' => $elapsed,
			], JSON_PRETTY_PRINT ) );
		}

		\WP_CLI::log( '' );
		\WP_CLI::log( sprintf( 'Completed in %.1f seconds.', $elapsed ) );
	}
}
