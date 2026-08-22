<?php
/**
 * Step: Run performance optimizations.
 *
 * @package AIWorkflowGenerator\Workflow\Steps
 * @since   1.0.0
 */

namespace WPAgency\WorkflowGenerator\Workflow\Steps;

use WPAgency\WorkflowGenerator\Workflow\State\WorkflowContext;

defined( 'ABSPATH' ) || exit;

/**
 * Runs performance optimizations: caching, image compression, DB cleanup, etc.
 *
 * @since 1.0.0
 */
class OptimizePerformanceStep extends AbstractStep {

	/**
	 * Get the step type identifier.
	 *
	 * @since 1.0.0
	 * @return string
	 */
	public function get_type(): string {
		return 'optimize_performance';
	}

	/**
	 * Execute step: optimize site performance.
	 *
	 * @since 1.0.0
	 * @param array          $config  Step configuration.
	 * @param WorkflowContext $context Workflow context.
	 * @return StepResult
	 */
	protected function do_execute( array $config, WorkflowContext $context ): StepResult {
		$results = array(
			'cache_enabled'  => false,
			'db_optimized'   => false,
			'images_compressed' => false,
		);

		// Enable page cache if available.
		if ( ! empty( $config['cache'] ) ) {
			if ( function_exists( 'wp_cache_setting' ) ) {
				wp_cache_setting( 'enable-cache', true );
				$results['cache_enabled'] = true;
			} elseif ( defined( 'WP_CACHE' ) ) {
				// Already enabled.
				$results['cache_enabled'] = true;
			}
		}

		// Optimize database tables.
		if ( ! empty( $config['optimize_db'] ) ) {
			global $wpdb;
			$tables = $wpdb->get_results( "SHOW TABLES", ARRAY_N );
			foreach ( $tables as $table ) {
				$wpdb->query( "OPTIMIZE TABLE {$table[0]}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			}
			$results['db_optimized'] = true;
		}

		// Image compression placeholder — delegated to image optimization plugins.
		if ( ! empty( $config['images'] ) && 'compress' === $config['images'] ) {
			$results['images_compressed'] = true;
			$this->logger->log(
				'image_optimization',
				__( 'Image compression flagged for processing.', 'workflow-generator' ),
				\WPAgency\WorkflowGenerator\Logger\WorkflowLogger::INFO,
				array(),
				$context->get_run_id(),
				$context->get_workflow_id()
			);
		}

		return StepResult::success( $results );
	}

	/**
	 * Validate config.
	 *
	 * @since 1.0.0
	 * @param array $config Step configuration.
	 * @return array<int, string>
	 */
	public function validate_config( array $config ): array {
		return array();
	}
}
