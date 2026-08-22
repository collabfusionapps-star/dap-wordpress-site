<?php
/**
 * Step: Deploy to target environment.
 *
 * @package AIWorkflowGenerator\Workflow\Steps
 * @since   1.0.0
 */

namespace WPAgency\WorkflowGenerator\Workflow\Steps;

use WPAgency\WorkflowGenerator\Workflow\State\WorkflowContext;

defined( 'ABSPATH' ) || exit;

/**
 * Triggers deployment to staging or production environments.
 *
 * @since 1.0.0
 */
class DeployStep extends AbstractStep {

	/**
	 * Get the step type identifier.
	 *
	 * @since 1.0.0
	 * @return string
	 */
	public function get_type(): string {
		return 'deploy';
	}

	/**
	 * Execute step: trigger deployment.
	 *
	 * @since 1.0.0
	 * @param array          $config  Step configuration.
	 * @param WorkflowContext $context Workflow context.
	 * @return StepResult
	 */
	protected function do_execute( array $config, WorkflowContext $context ): StepResult {
		$target     = $config['target'] ?? 'staging'; // staging|production
		$method     = $config['method'] ?? 'webhook'; // webhook|wp_cli|script
		$webhook_url = $config['webhook_url'] ?? '';

		$results = array(
			'target' => $target,
			'method' => $method,
			'status' => 'initiated',
		);

		if ( 'webhook' === $method && ! empty( $webhook_url ) ) {
			$response = wp_remote_post( $webhook_url, array(
				'headers' => array(
					'Content-Type' => 'application/json',
				),
				'body'    => wp_json_encode( array(
					'target'   => $target,
					'workflow' => $context->get_workflow_id(),
					'timestamp' => current_time( 'mysql' ),
				) ),
				'timeout' => 10,
				'blocking' => false,
			) );

			if ( is_wp_error( $response ) ) {
				return StepResult::failure( $response->get_error_message(), true );
			}

			$results['webhook_called'] = true;
		}

		if ( 'wp_cli' === $method && defined( 'WP_CLI' ) && WP_CLI ) {
			// Run deploy commands via WP-CLI.
			$commands = $config['commands'] ?? array( 'rewrite flush' );
			foreach ( $commands as $cmd ) {
				\WP_CLI::runcommand( $cmd );
			}
			$results['commands_run'] = count( $commands );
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
		$errors = array();

		if ( empty( $config['target'] ) ) {
			$errors[] = __( 'Deploy step requires "target" (staging or production).', 'workflow-generator' );
		}

		return $errors;
	}
}
