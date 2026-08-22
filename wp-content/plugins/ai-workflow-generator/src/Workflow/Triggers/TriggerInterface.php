<?php
/**
 * Contract for workflow trigger handlers.
 *
 * @package AIWorkflowGenerator\Workflow\Triggers
 * @since   1.0.0
 */

namespace WPAgency\WorkflowGenerator\Workflow\Triggers;

defined( 'ABSPATH' ) || exit;

/**
 * Contract for WordPress event-based workflow triggers.
 *
 * @since 1.0.0
 */
interface TriggerInterface {

	/**
	 * Get the trigger type identifier.
	 *
	 * @since 1.0.0
	 * @return string Trigger type (e.g., 'on_publish', 'on_schedule').
	 */
	public function get_type(): string;

	/**
	 * Register WordPress hook listeners for this trigger type.
	 *
	 * @since 1.0.0
	 * @param callable $callback Function to call when trigger fires.
	 * @param array    $config   Trigger configuration.
	 * @return void
	 */
	public function register_hooks( callable $callback, array $config ): void;

	/**
	 * Handle a trigger event and return context data for the run.
	 *
	 * @since 1.0.0
	 * @param array $config     Trigger configuration.
	 * @param mixed $event_data Data from the WordPress event.
	 * @return array Context data to pass to the workflow run.
	 */
	public function handle_event( array $config, $event_data = null ): array;
}
