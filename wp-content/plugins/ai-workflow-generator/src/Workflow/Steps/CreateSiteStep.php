<?php
/**
 * Step: Create a multisite subsite.
 *
 * @package AIWorkflowGenerator\Workflow\Steps
 * @since   1.0.0
 */

namespace WPAgency\WorkflowGenerator\Workflow\Steps;

use WPAgency\WorkflowGenerator\Workflow\State\WorkflowContext;

defined( 'ABSPATH' ) || exit;

/**
 * Creates a new site on a WordPress Multisite network.
 *
 * @since 1.0.0
 */
class CreateSiteStep extends AbstractStep {

	/**
	 * Get the step type identifier.
	 *
	 * @since 1.0.0
	 * @return string
	 */
	public function get_type(): string {
		return 'create_site';
	}

	/**
	 * Execute step: create a multisite subsite.
	 *
	 * @since 1.0.0
	 * @param array          $config  Step configuration.
	 * @param WorkflowContext $context Workflow context.
	 * @return StepResult
	 */
	protected function do_execute( array $config, WorkflowContext $context ): StepResult {
		if ( ! is_multisite() ) {
			return StepResult::failure( __( 'CreateSite step requires WordPress Multisite.', 'workflow-generator' ) );
		}

		$domain   = $this->resolve_template_vars( $config['domain'] ?? '', $context );
		$path     = $config['path'] ?? '/';
		$title    = $this->resolve_template_vars( $config['title'] ?? $domain, $context );
		$email    = $config['admin_email'] ?? get_option( 'admin_email' );

		if ( empty( $domain ) ) {
			return StepResult::failure( __( 'CreateSite step requires "domain".', 'workflow-generator' ) );
		}

		$result = wpmu_create_blog( $domain, $path, $title, get_current_user_id(), array( 'public' => 1 ) );

		if ( is_wp_error( $result ) ) {
			return StepResult::failure( $result->get_error_message(), true );
		}

		$site_id = (int) $result;

		// Apply theme if specified.
		if ( ! empty( $config['theme'] ) ) {
			switch_to_blog( $site_id );
			switch_theme( $config['theme'] );
			restore_current_blog();
		}

		return StepResult::success( array(
			'site_id'  => $site_id,
			'domain'   => $domain,
			'path'     => $path,
			'title'    => $title,
			'site_url' => get_site_url( $site_id ),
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

		if ( empty( $config['domain'] ) ) {
			$errors[] = __( 'CreateSite step requires "domain".', 'workflow-generator' );
		}

		return $errors;
	}
}
