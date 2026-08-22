<?php
/**
 * Trigger: On post publish.
 *
 * @package AIWorkflowGenerator\Workflow\Triggers
 * @since   1.0.0
 */

namespace WPAgency\WorkflowGenerator\Workflow\Triggers;

defined( 'ABSPATH' ) || exit;

/**
 * Fires a workflow when a post transitions to 'publish' status.
 *
 * @since 1.0.0
 */
class OnPublishTrigger implements TriggerInterface {

	/**
	 * Get the trigger type identifier.
	 *
	 * @since 1.0.0
	 * @return string
	 */
	public function get_type(): string {
		return 'on_publish';
	}

	/**
	 * Register hooks on transition_post_status.
	 *
	 * @since 1.0.0
	 * @param callable $callback Callback to invoke.
	 * @param array    $config   Trigger configuration.
	 * @return void
	 */
	public function register_hooks( callable $callback, array $config ): void {
		add_action( 'transition_post_status', function ( $new_status, $old_status, $post ) use ( $callback, $config ) {
			if ( 'publish' !== $new_status || 'publish' === $old_status ) {
				return;
			}

			// Filter by post type if configured.
			$post_types = $config['post_types'] ?? array();
			if ( ! empty( $post_types ) && ! in_array( $post->post_type, (array) $post_types, true ) ) {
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
	 * @param mixed $event_data Event arguments (array containing post object).
	 * @return array Context data.
	 */
	public function handle_event( array $config, $event_data = null ): array {
		$post = is_array( $event_data ) && isset( $event_data[0] ) ? $event_data[0] : null;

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
			'post_slug'      => $post->post_name,
			'post_url'       => get_permalink( $post->ID ),
		);
	}
}
