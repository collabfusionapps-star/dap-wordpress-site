<?php
/**
 * Trigger: Via API call.
 *
 * @package AIWorkflowGenerator\Workflow\Triggers
 * @since   1.0.0
 */

namespace WPAgency\WorkflowGenerator\Workflow\Triggers;

defined( 'ABSPATH' ) || exit;

/**
 * Fires a workflow when the REST API trigger endpoint is called.
 *
 * @since 1.0.0
 */
class OnApiCallTrigger implements TriggerInterface {

	/**
	 * Get the trigger type identifier.
	 *
	 * @since 1.0.0
	 * @return string
	 */
	public function get_type(): string {
		return 'on_api_call';
	}

	/**
	 * Register REST API route for this trigger.
	 *
	 * @since 1.0.0
	 * @param callable $callback Callback to invoke.
	 * @param array    $config   Trigger configuration.
	 * @return void
	 */
	public function register_hooks( callable $callback, array $config ): void {
		$workflow_id = (int) ( $config['workflow_id'] ?? 0 );

		add_action( 'rest_api_init', function () use ( $callback, $config, $workflow_id ) {
			register_rest_route( 'workflow-generator/v1', '/trigger/' . $workflow_id, array(
				'methods'             => 'POST',
				'callback'            => function ( \WP_REST_Request $request ) use ( $callback, $config ) {
					// Validate API token if configured.
					$token = $config['api_token'] ?? '';
					if ( ! empty( $token ) ) {
						$provided_token = $request->get_header( 'X-Workflow-Token' ) ?: $request->get_param( 'token' );
						if ( ! hash_equals( $token, $provided_token ) ) {
							return new \WP_Error(
								'invalid_token',
								__( 'Invalid API token.', 'workflow-generator' ),
								array( 'status' => 403 )
							);
						}
					}

					$callback( $request );

					return array(
						'success' => true,
						'message' => __( 'Workflow triggered.', 'workflow-generator' ),
					);
				},
				'permission_callback' => '__return_true',
			) );
		} );
	}

	/**
	 * Handle the event and return context data.
	 *
	 * @since 1.0.0
	 * @param array $config     Trigger configuration.
	 * @param mixed $event_data Event arguments (array containing WP_REST_Request).
	 * @return array Context data.
	 */
	public function handle_event( array $config, $event_data = null ): array {
		$request = is_array( $event_data ) && isset( $event_data[0] ) ? $event_data[0] : null;

		$payload = array();
		if ( $request instanceof \WP_REST_Request ) {
			$payload = $request->get_json_params() ?: array();
		}

		return array(
			'trigger_source' => 'api',
			'api_payload'    => $payload,
			'api_params'     => is_array( $request ) ? $request : array(),
		);
	}
}
