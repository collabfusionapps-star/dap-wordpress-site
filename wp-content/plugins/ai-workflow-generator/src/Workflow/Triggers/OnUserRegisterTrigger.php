<?php
/**
 * Trigger: On user registration.
 *
 * @package AIWorkflowGenerator\Workflow\Triggers
 * @since   1.0.0
 */

namespace WPAgency\WorkflowGenerator\Workflow\Triggers;

defined( 'ABSPATH' ) || exit;

/**
 * Fires a workflow when a new user registers.
 *
 * @since 1.0.0
 */
class OnUserRegisterTrigger implements TriggerInterface {

	/**
	 * Get the trigger type identifier.
	 *
	 * @since 1.0.0
	 * @return string
	 */
	public function get_type(): string {
		return 'on_user_register';
	}

	/**
	 * Register hooks on user_register.
	 *
	 * @since 1.0.0
	 * @param callable $callback Callback to invoke.
	 * @param array    $config   Trigger configuration.
	 * @return void
	 */
	public function register_hooks( callable $callback, array $config ): void {
		add_action( 'user_register', function ( $user_id ) use ( $callback, $config ) {
			// Filter by role if configured.
			$roles = $config['roles'] ?? array();

			if ( ! empty( $roles ) ) {
				$user = get_userdata( $user_id );
				if ( $user && empty( array_intersect( $roles, $user->roles ) ) ) {
					return;
				}
			}

			$callback( $user_id );
		}, 10, 1 );
	}

	/**
	 * Handle the event and return context data.
	 *
	 * @since 1.0.0
	 * @param array $config     Trigger configuration.
	 * @param mixed $event_data Event arguments (array containing user_id).
	 * @return array Context data.
	 */
	public function handle_event( array $config, $event_data = null ): array {
		$user_id = is_array( $event_data ) && isset( $event_data[0] ) ? (int) $event_data[0] : 0;

		if ( $user_id <= 0 ) {
			return array(
				'trigger_source' => null,
			);
		}

		$user = get_userdata( $user_id );

		return array(
			'trigger_source' => $user_id,
			'user_id'        => $user_id,
			'user_login'     => $user ? $user->user_login : '',
			'user_email'     => $user ? $user->user_email : '',
			'user_roles'     => $user ? $user->roles : array(),
		);
	}
}
