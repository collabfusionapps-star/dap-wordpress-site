<?php
/**
 * Step: Apply security hardening.
 *
 * @package AIWorkflowGenerator\Workflow\Steps
 * @since   1.0.0
 */

namespace WPAgency\WorkflowGenerator\Workflow\Steps;

use WPAgency\WorkflowGenerator\Workflow\State\WorkflowContext;

defined( 'ABSPATH' ) || exit;

/**
 * Applies security hardening configurations: SSL check, firewall rules, login protection, etc.
 *
 * @since 1.0.0
 */
class SecuritySetupStep extends AbstractStep {

	/**
	 * Get the step type identifier.
	 *
	 * @since 1.0.0
	 * @return string
	 */
	public function get_type(): string {
		return 'security_setup';
	}

	/**
	 * Execute step: apply security configuration.
	 *
	 * @since 1.0.0
	 * @param array          $config  Step configuration.
	 * @param WorkflowContext $context Workflow context.
	 * @return StepResult
	 */
	protected function do_execute( array $config, WorkflowContext $context ): StepResult {
		$results = array(
			'ssl_forced'     => false,
			'login_protection' => false,
			'headers_set'    => false,
		);

		// Force SSL in admin if requested.
		if ( ! empty( $config['ssl'] ) ) {
			update_option( 'siteurl', set_url_scheme( get_option( 'siteurl' ), 'https' ) );
			update_option( 'home', set_url_scheme( get_option( 'home' ), 'https' ) );
			$results['ssl_forced'] = true;
		}

		// Disable file editor for security.
		if ( ! empty( $config['disable_file_editor'] ) ) {
			if ( ! defined( 'DISALLOW_FILE_EDIT' ) ) {
				update_option( 'wfg_disable_file_editor', true );
				$this->logger->log(
					'security_setting',
					__( 'File editor disabled. Add define("DISALLOW_FILE_EDIT", true) to wp-config.php for persistence.', 'workflow-generator' ),
					\WPAgency\WorkflowGenerator\Logger\WorkflowLogger::INFO,
					array(),
					$context->get_run_id(),
					$context->get_workflow_id()
				);
			}
		}

		// Disable XML-RPC if requested.
		if ( ! empty( $config['disable_xmlrpc'] ) ) {
			update_option( 'wfg_disable_xmlrpc', true );
			add_filter( 'xmlrpc_enabled', '__return_false' );
			$results['xmlrpc_disabled'] = true;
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
		return array();
	}

	/**
	 * Security steps require elevated capabilities.
	 *
	 * @since 1.0.0
	 * @return array<int, string>
	 */
	public function get_required_capabilities(): array {
		return array( 'manage_options', 'activate_plugins' );
	}
}
