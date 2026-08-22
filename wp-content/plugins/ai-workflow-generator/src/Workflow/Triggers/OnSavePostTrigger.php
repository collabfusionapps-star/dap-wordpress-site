<?php
/**
 * Trigger: On post save.
 *
 * @package AIWorkflowGenerator\Workflow\Triggers
 * @since   1.0.0
 */

namespace WPAgency\WorkflowGenerator\Workflow\Triggers;

defined( 'ABSPATH' ) || exit;

/**
 * Fires a workflow when a post is saved (created or updated).
 *
 * @since 1.0.0
 */
class OnSavePostTrigger implements TriggerInterface {

	/**
	 * Get the trigger type identifier.
	 *
	 * @since 1.0.0
	 * @return string
	 */
	public function get_type(): string {
		return 'on_save_post';
	}

	/**
	 * Register hooks on save_post.
	 *
	 * @since 1.0.0
	 * @param callable $callback Callback to invoke.
	 * @param array    $config   Trigger configuration.
	 * @return void
	 */
	public function register_hooks( callable $callback, array $config ): void {
		add_action( 'save_post', function ( $post_id, $post, $update ) use ( $callback, $config ) {
			// Filter by post type if configured.
			$post_types = $config['post_types'] ?? array();
			if ( ! empty( $post_types ) && ! in_array( $post->post_type, (array) $post_types, true ) ) {
				return;
			}

			// Filter by update type if configured.
			$on_create = $config['on_create'] ?? true;
			$on_update = $config['on_update'] ?? true;

			if ( $update && ! $on_update ) {
				return;
			}
			if ( ! $update && ! $on_create ) {
				return;
			}

			// Skip autosaves and revisions.
			if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
				return;
			}
			if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
				return;
			}

			$callback( $post );
		}, 10, 3 );
	}

	/**
	 * Handle the event and return context data.
	 *
	 * @since 1.0.0
	 * @param array $config     Trigger configuration.
	 * @param mixed $event_data Event arguments (array containing post_id, post, update).
	 * @return array Context data.
	 */
	public function handle_event( array $config, $event_data = null ): array {
		$post = is_array( $event_data ) && isset( $event_data[1] ) ? $event_data[1] : null;

		if ( ! $post ) {
			return array(
				'trigger_source' => null,
			);
		}

		return array(
			'trigger_source' => $post->ID,
			'post_id'        => $post->ID,
			'post_type'      => $post->post_type,
			'post_title'     => $post->post_title,
			'post_status'    => $post->post_status,
		);
	}
}
