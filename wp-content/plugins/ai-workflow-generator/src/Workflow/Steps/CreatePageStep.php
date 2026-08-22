<?php
/**
 * Step: Create a WordPress page or post.
 *
 * @package AIWorkflowGenerator\Workflow\Steps
 * @since   1.0.0
 */

namespace WPAgency\WorkflowGenerator\Workflow\Steps;

use WPAgency\WorkflowGenerator\Workflow\State\WorkflowContext;

defined( 'ABSPATH' ) || exit;

/**
 * Creates a WordPress page or post with configurable title, content, type, meta, and featured image.
 *
 * @since 1.0.0
 */
class CreatePageStep extends AbstractStep {

	/**
	 * Get the step type identifier.
	 *
	 * @since 1.0.0
	 * @return string
	 */
	public function get_type(): string {
		return 'create_page';
	}

	/**
	 * Execute step: create a WordPress post.
	 *
	 * @since 1.0.0
	 * @param array          $config  Step configuration.
	 * @param WorkflowContext $context Workflow context.
	 * @return StepResult
	 */
	protected function do_execute( array $config, WorkflowContext $context ): StepResult {
		$post_data = array(
			'post_title'   => $this->resolve_template_vars( $config['post_title'] ?? '', $context ),
			'post_content' => $this->resolve_template_vars( $config['post_content'] ?? '', $context ),
			'post_type'    => $config['post_type'] ?? 'page',
			'post_status'  => $config['post_status'] ?? 'draft',
			'post_author'  => $config['post_author'] ?? get_current_user_id(),
			'post_name'    => $config['post_slug'] ?? '',
		);

		if ( ! empty( $config['post_parent'] ) ) {
			$post_data['post_parent'] = (int) $config['post_parent'];
		}

		// Add meta fields.
		$meta_input = $config['meta'] ?? array();
		if ( ! empty( $meta_input ) ) {
			$post_data['meta_input'] = $meta_input;
		}

		// Set taxonomy terms if provided.
		$tax_input = $config['tax_input'] ?? array();

		$post_id = wp_insert_post( $post_data, true );

		if ( is_wp_error( $post_id ) ) {
			return StepResult::failure(
				$post_id->get_error_message(),
				true
			);
		}

		// Set taxonomy terms.
		if ( ! empty( $tax_input ) ) {
			foreach ( $tax_input as $taxonomy => $terms ) {
				wp_set_object_terms( $post_id, $terms, $taxonomy );
			}
		}

		// Set featured image if provided.
		if ( ! empty( $config['featured_image'] ) ) {
			$image_id = $this->set_featured_image( $post_id, $config['featured_image'] );
			if ( is_wp_error( $image_id ) ) {
				$this->logger->log(
					'featured_image_warning',
					$image_id->get_error_message(),
					\WPAgency\WorkflowGenerator\Logger\WorkflowLogger::WARNING,
					array( 'post_id' => $post_id, 'image_url' => $config['featured_image'] ),
					$context->get_run_id(),
					$context->get_workflow_id()
				);
			}
		}

		return StepResult::success(
			array(
				'post_id'    => $post_id,
				'post_title' => $post_data['post_title'],
				'post_type'  => $post_data['post_type'],
				'post_url'   => get_permalink( $post_id ),
				'edit_url'   => admin_url( 'post.php?post=' . $post_id . '&action=edit' ),
			),
			array(
				'created_post_id' => $post_id,
			)
		);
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

		if ( empty( $config['post_title'] ) ) {
			$errors[] = __( 'Create Page step requires "post_title".', 'workflow-generator' );
		}

		return $errors;
	}

	/**
	 * Set featured image from URL.
	 *
	 * @since 1.0.0
	 * @param int    $post_id   Post ID.
	 * @param string $image_url Image URL to sideload.
	 * @return int|\WP_Error Attachment ID or error.
	 */
	private function set_featured_image( int $post_id, string $image_url ) {
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$attachment_id = media_sideload_image( $image_url, $post_id, null, 'id' );

		if ( is_wp_error( $attachment_id ) ) {
			return $attachment_id;
		}

		set_post_thumbnail( $post_id, $attachment_id );

		return $attachment_id;
	}
}
