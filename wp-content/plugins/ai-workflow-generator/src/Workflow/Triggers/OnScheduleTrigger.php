<?php
/**
 * Trigger: Scheduled / cron-based.
 *
 * @package AIWorkflowGenerator\Workflow\Triggers
 * @since   1.0.0
 */

namespace WPAgency\WorkflowGenerator\Workflow\Triggers;

defined( 'ABSPATH' ) || exit;

/**
 * Fires a workflow on a scheduled interval via WP-Cron.
 *
 * @since 1.0.0
 */
class OnScheduleTrigger implements TriggerInterface {

	/**
	 * Get the trigger type identifier.
	 *
	 * @since 1.0.0
	 * @return string
	 */
	public function get_type(): string {
		return 'on_schedule';
	}

	/**
	 * Register WP-Cron hook for scheduled triggers.
	 *
	 * @since 1.0.0
	 * @param callable $callback Callback to invoke.
	 * @param array    $config   Trigger configuration with schedule_expr.
	 * @return void
	 */
	public function register_hooks( callable $callback, array $config ): void {
		$schedule_expr = $config['schedule_expr'] ?? '';
		$workflow_id   = (int) ( $config['workflow_id'] ?? 0 );

		if ( empty( $schedule_expr ) || $workflow_id <= 0 ) {
			return;
		}

		// Register a unique cron hook for this workflow trigger.
		$hook_name = 'wfg_scheduled_run_' . $workflow_id;

		add_action( $hook_name, function () use ( $callback ) {
			$callback();
		} );

		// Schedule the event if not already scheduled.
		if ( ! wp_next_scheduled( $hook_name ) ) {
			$this->schedule_cron( $hook_name, $schedule_expr );
		}
	}

	/**
	 * Schedule a cron event based on expression.
	 *
	 * Maps common expressions to WP-Cron schedules.
	 *
	 * @since 1.0.0
	 * @param string $hook_name     Unique cron hook name.
	 * @param string $schedule_expr Cron expression or WP-Cron schedule name.
	 * @return void
	 */
	private function schedule_cron( string $hook_name, string $schedule_expr ): void {
		// Known WP-Cron schedules.
		$known_schedules = array(
			'hourly'     => 'hourly',
			'twicedaily' => 'twicedaily',
			'daily'      => 'daily',
			'weekly'     => 'weekly',
		);

		if ( isset( $known_schedules[ $schedule_expr ] ) ) {
			wp_schedule_event( time(), $known_schedules[ $schedule_expr ], $hook_name );
			return;
		}

		// Handle cron expressions like "*/5 * * * *" (every 5 minutes).
		if ( preg_match( '#^\*/(\d+)\s+\*\s+\*\s+\*\s+\*$#', $schedule_expr, $matches ) ) {
			$minutes = (int) $matches[1];

			// Register a custom schedule if needed.
			$schedule_key = 'wfg_every_' . $minutes . '_minutes';
			add_filter( 'cron_schedules', function ( $schedules ) use ( $minutes, $schedule_key ) {
				$schedules[ $schedule_key ] = array(
					'interval' => $minutes * 60,
					'display'  => sprintf(
						/* translators: %d: minutes */
						__( 'Every %d minutes', 'workflow-generator' ),
						$minutes
					),
				);
				return $schedules;
			} );

			wp_schedule_event( time(), $schedule_key, $hook_name );
			return;
		}

		// Default: hourly.
		wp_schedule_event( time(), 'hourly', $hook_name );
	}

	/**
	 * Handle the event and return context data.
	 *
	 * @since 1.0.0
	 * @param array $config     Trigger configuration.
	 * @param mixed $event_data Event arguments (unused for cron).
	 * @return array Context data.
	 */
	public function handle_event( array $config, $event_data = null ): array {
		return array(
			'trigger_source' => 'cron',
			'scheduled_time' => current_time( 'mysql' ),
		);
	}
}
