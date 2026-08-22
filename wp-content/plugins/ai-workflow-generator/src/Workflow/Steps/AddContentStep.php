<?php
/**
 * Step: Add or append content to an existing post.
 *
 * @package AIWorkflowGenerator\Workflow\Steps
 * @since   1.0.0
 */

namespace WPAgency\WorkflowGenerator\Workflow\Steps;

use WPAgency\WorkflowGenerator\Workflow\State\WorkflowContext;

defined( 'ABSPATH' ) || exit;

/**
 * Adds, appends, or prepends content to an existing WordPress post.
 *
 * @since 1.0.0
 */
class AddContentStep extends AbstractStep {

	/**
	 * Get the step type identifier.
	 *
	 * @since 1.0.0
	 * @return string
	 */
	public function get_type(): string {
		return 'add_content';
	}

	/**
	 * Execute step: add content to a post.
	 *
	 * @since 1.0.0
	 * @param array          $config  Step configuration.
	 * @param WorkflowContext $context Workflow context.
	 * @return StepResult
	 */
	protected function do_execute( array $config, WorkflowContext $context ): StepResult {
		$post_id = (int) $this->resolve_template_vars( (string) ( $config['post_id'] ?? 0 ), $context );
		if ( $post_id <= 0 && ! empty( $config['post_id'] ) ) {
			$post_id = (int) $config['post_id'];
		}

		if ( $post_id <= 0 ) {
			// Try from context.
			$post_id = (int) $context->get( 'created_post_id', 0 );
		}

		if ( $post_id <= 0 ) {
			return StepResult::failure( __( 'No valid post_id provided for AddContent step.', 'workflow-generator' ) );
		}

		$post = get_post( $post_id );
		if ( ! $post ) {
			return StepResult::failure(
				sprintf(
					/* translators: %d: post ID */
					__( 'Post ID %d not found.', 'workflow-generator' ),
					$post_id
				)
			);
		}

		$new_content = $this->resolve_template_vars( $config['content'] ?? '', $context );
		$mode        = $config['mode'] ?? 'append'; // append|prepend|replace

		switch ( $mode ) {
			case 'append':
				$combined = $post->post_content . "\n\n" . $new_content;
				break;
			case 'prepend':
				$combined = $new_content . "\n\n" . $post->post_content;
				break;
			case 'replace':
				$combined = $new_content;
				break;
			default:
				return StepResult::failure(
					sprintf(
						/* translators: %s: mode */
						__( 'Invalid mode "%s". Use append, prepend, or replace.', 'workflow-generator' ),
						$mode
					)
				);
		}

		$result = wp_update_post( array(
			'ID'           => $post_id,
			'post_content' => $combined,
		), true );

		if ( is_wp_error( $result ) ) {
			return StepResult::failure( $result->get_error_message(), true );
		}

		return StepResult::success( array(
			'post_id'  => $post_id,
			'mode'     => $mode,
			'previous' => $post->post_content,
		) );
	}

	/**
	 * Validate this step's configuration.
	 *
	 * @since 1.0.0
	 * @param array $config Step configuration.
	 * @return array<int, string>
	 */
	public function validate_config( array $config ): array {
		$errors = array();

		if ( empty( $config['content'] ) && empty( $config['post_id'] ) ) {
			$errors[] = __( 'AddContent step requires "content" and a "post_id".', 'workflow-generator' );
		}

		if ( ! empty( $config['mode'] ) && ! in_array( $config['mode'], array( 'append', 'prepend', 'replace' ), true ) ) {
			$errors[] = __( 'AddContent "mode" must be append, prepend, or replace.', 'workflow-generator' );
		}

		return $errors;
	}
}
