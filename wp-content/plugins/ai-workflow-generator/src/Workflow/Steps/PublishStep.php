<?php
/**
 * Step: Publish a post.
 *
 * @package AIWorkflowGenerator\Workflow\Steps
 * @since   1.0.0
 */

namespace WPAgency\WorkflowGenerator\Workflow\Steps;

use WPAgency\WorkflowGenerator\Workflow\State\WorkflowContext;

defined( 'ABSPATH' ) || exit;

/**
 * Changes a post's status to 'publish'.
 *
 * @since 1.0.0
 */
class PublishStep extends AbstractStep {

	/**
	 * Get the step type identifier.
	 *
	 * @since 1.0.0
	 * @return string
	 */
	public function get_type(): string {
		return 'publish';
	}

	/**
	 * Execute step: publish a post.
	 *
	 * @since 1.0.0
	 * @param array          $config  Step configuration.
	 * @param WorkflowContext $context Workflow context.
	 * @return StepResult
	 */
	protected function do_execute( array $config, WorkflowContext $context ): StepResult {
		$post_id = (int) $this->resolve_template_vars( (string) ( $config['post_id'] ?? 0 ), $context );

		if ( $post_id <= 0 ) {
			$post_id = (int) $context->get( 'created_post_id', 0 );
		}

		if ( $post_id <= 0 ) {
			return StepResult::failure( __( 'No valid post_id provided for Publish step.', 'workflow-generator' ) );
		}

		$schedule_date = $config['schedule_date'] ?? '';

		$update_data = array(
			'ID'          => $post_id,
			'post_status' => ! empty( $schedule_date ) ? 'future' : 'publish',
		);

		if ( ! empty( $schedule_date ) ) {
			$update_data['post_date']     = $schedule_date;
			$update_data['post_date_gmt'] = get_gmt_from_date( $schedule_date );
		}

		$result = wp_update_post( $update_data, true );

		if ( is_wp_error( $result ) ) {
			return StepResult::failure( $result->get_error_message(), true );
		}

		return StepResult::success( array(
			'post_id'      => $post_id,
			'post_status'  => ! empty( $schedule_date ) ? 'future' : 'publish',
			'post_url'     => get_permalink( $post_id ),
			'schedule_date' => $schedule_date ?: null,
		) );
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

		if ( empty( $config['post_id'] ) ) {
			// post_id can come from context, so not a hard error.
		}

		return $errors;
	}
}
