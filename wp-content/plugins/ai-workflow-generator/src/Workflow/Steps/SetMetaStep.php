<?php
/**
 * Step: Set post meta or ACF fields.
 *
 * @package AIWorkflowGenerator\Workflow\Steps
 * @since   1.0.0
 */

namespace WPAgency\WorkflowGenerator\Workflow\Steps;

use WPAgency\WorkflowGenerator\Workflow\State\WorkflowContext;

defined( 'ABSPATH' ) || exit;

/**
 * Sets post meta values, ACF fields, or arbitrary post metadata.
 *
 * @since 1.0.0
 */
class SetMetaStep extends AbstractStep {

	/**
	 * Get the step type identifier.
	 *
	 * @since 1.0.0
	 * @return string
	 */
	public function get_type(): string {
		return 'set_meta';
	}

	/**
	 * Execute step: set meta values on a post.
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
			return StepResult::failure( __( 'No valid post_id provided for SetMeta step.', 'workflow-generator' ) );
		}

		$meta_key   = $config['meta_key'] ?? '';
		$meta_value = $config['meta_value'] ?? '';

		if ( empty( $meta_key ) ) {
			return StepResult::failure( __( 'SetMeta step requires "meta_key".', 'workflow-generator' ) );
		}

		// Resolve template variables in meta value.
		if ( is_string( $meta_value ) ) {
			$meta_value = $this->resolve_template_vars( $meta_value, $context );
		}

		// Handle multiple meta fields at once.
		if ( isset( $config['meta_fields'] ) && is_array( $config['meta_fields'] ) ) {
			$set_fields = array();
			foreach ( $config['meta_fields'] as $key => $value ) {
				$resolved_value = is_string( $value ) ? $this->resolve_template_vars( $value, $context ) : $value;
				update_post_meta( $post_id, $key, $resolved_value );
				$set_fields[ $key ] = $resolved_value;
			}

			return StepResult::success( array(
				'post_id'    => $post_id,
				'fields_set' => $set_fields,
			) );
		}

		// Single meta field.
		update_post_meta( $post_id, $meta_key, $meta_value );

		return StepResult::success( array(
			'post_id'   => $post_id,
			'meta_key'  => $meta_key,
			'meta_value' => $meta_value,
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

		if ( empty( $config['meta_key'] ) && empty( $config['meta_fields'] ) ) {
			$errors[] = __( 'SetMeta step requires "meta_key" or "meta_fields".', 'workflow-generator' );
		}

		return $errors;
	}
}
