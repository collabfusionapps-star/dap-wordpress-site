<?php
/**
 * Step: Execute a WP-CLI command.
 *
 * @package AIWorkflowGenerator\Workflow\Steps
 * @since   1.0.0
 */

namespace WPAgency\WorkflowGenerator\Workflow\Steps;

use WPAgency\WorkflowGenerator\Workflow\State\WorkflowContext;

defined( 'ABSPATH' ) || exit;

/**
 * Executes WP-CLI commands or shell commands.
 *
 * @since 1.0.0
 */
class RunCommandStep extends AbstractStep {

	/**
	 * Get the step type identifier.
	 *
	 * @since 1.0.0
	 * @return string
	 */
	public function get_type(): string {
		return 'run_command';
	}

	/**
	 * Execute step: run a command.
	 *
	 * NOTE: Shell commands are disabled by default for security.
	 * Only WP-CLI commands are executed unless 'allow_shell' is explicitly set.
	 *
	 * The "command" template is admin-authored, but placeholders like
	 * {{steps.x.y}} or {{trigger.x}} resolve to data that can be
	 * attacker-influenced (e.g. a post title from a lower-privileged user,
	 * or a webhook response body). resolve_template_vars() is called with
	 * $shell_safe = true so every substituted value is escapeshellarg()'d
	 * before it reaches a shell — do not additionally quote placeholders in
	 * the template string itself, the substitution already does it.
	 *
	 * @since 1.0.0
	 * @param array          $config  Step configuration.
	 * @param WorkflowContext $context Workflow context.
	 * @return StepResult
	 */
	protected function do_execute( array $config, WorkflowContext $context ): StepResult {
		$command    = $this->resolve_template_vars( $config['command'] ?? '', $context, true );
		$command_type = $config['command_type'] ?? 'wp_cli'; // wp_cli|shell

		if ( empty( $command ) ) {
			return StepResult::failure( __( 'RunCommand step requires "command".', 'workflow-generator' ) );
		}

		if ( 'wp_cli' === $command_type && defined( 'WP_CLI' ) && WP_CLI ) {
			// Use WP-CLI internal API when available.
			try {
				$output = \WP_CLI::runcommand( $command, array( 'return' => 'all' ) );
			} catch ( \Throwable $e ) {
				return StepResult::failure( $e->getMessage(), true );
			}

			return StepResult::success( array(
				'command' => $command,
				'output'  => $output,
			) );
		} elseif ( 'wp_cli' === $command_type ) {
			// Shell out to WP-CLI. $command already has attacker-reachable
			// values escapeshellarg()'d; the literal template parts are
			// admin-authored and trusted, so no further escaping is applied.
			$wp_cmd = 'wp ' . $command;
			$output = shell_exec( $wp_cmd ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_shell_exec

			return StepResult::success( array(
				'command' => $wp_cmd,
				'output'  => $output,
			) );
		}

		// Shell commands — disabled by default.
		if ( empty( $config['allow_shell'] ) ) {
			return StepResult::failure( __( 'Shell commands are disabled. Use command_type "wp_cli" or set allow_shell=true.', 'workflow-generator' ) );
		}

		$output   = shell_exec( $command ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_shell_exec
		$exit_code = $output === null ? -1 : 0;

		if ( 0 !== $exit_code ) {
			return StepResult::failure(
				sprintf(
					/* translators: %d: exit code */
					__( 'Command failed with exit code %d.', 'workflow-generator' ),
					$exit_code
				),
				true
			);
		}

		return StepResult::success( array(
			'command' => $command,
			'output'  => $output,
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

		if ( empty( $config['command'] ) ) {
			$errors[] = __( 'RunCommand step requires "command".', 'workflow-generator' );
		}

		return $errors;
	}
}
