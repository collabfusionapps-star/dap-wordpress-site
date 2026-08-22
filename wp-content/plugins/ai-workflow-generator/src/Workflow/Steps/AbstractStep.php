<?php
/**
 * Base class for workflow step implementations.
 *
 * @package AIWorkflowGenerator\Workflow\Steps
 * @since   1.0.0
 */

namespace WPAgency\WorkflowGenerator\Workflow\Steps;

use WPAgency\WorkflowGenerator\Logger\WorkflowLogger;
use WPAgency\WorkflowGenerator\Workflow\State\WorkflowContext;

defined( 'ABSPATH' ) || exit;

/**
 * Abstract base class providing common logging, timing, and error handling.
 *
 * @since 1.0.0
 */
abstract class AbstractStep implements StepInterface {

	/**
	 * Logger instance.
	 *
	 * @var WorkflowLogger
	 */
	protected WorkflowLogger $logger;

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 * @param WorkflowLogger $logger Logger instance.
	 */
	public function __construct( WorkflowLogger $logger ) {
		$this->logger = $logger;
	}

	/**
	 * Execute the step with logging and timing.
	 *
	 * @since 1.0.0
	 * @param array          $config  Step configuration.
	 * @param WorkflowContext $context Workflow context.
	 * @return StepResult
	 */
	final public function execute( array $config, WorkflowContext $context ): StepResult {
		$start_time = microtime( true );

		$this->logger->log(
			'step_started',
			sprintf(
				/* translators: %s: step type */
				__( 'Executing step type: %s', 'workflow-generator' ),
				$this->get_type()
			),
			WorkflowLogger::INFO,
			array( 'step_type' => $this->get_type(), 'config' => $config ),
			$context->get_run_id(),
			$context->get_workflow_id()
		);

		try {
			$result = $this->do_execute( $config, $context );

			$duration = (int) ( ( microtime( true ) - $start_time ) * 1000 );

			if ( StepResult::SUCCESS === $result->status ) {
				$this->logger->log(
					'step_completed',
					sprintf(
						/* translators: 1: step type, 2: duration in ms */
						__( 'Step %1$s completed in %2$dms.', 'workflow-generator' ),
						$this->get_type(),
						$duration
					),
					WorkflowLogger::SUCCESS,
					array( 'duration_ms' => $duration, 'step_type' => $this->get_type() ),
					$context->get_run_id(),
					$context->get_workflow_id()
				);
			} elseif ( StepResult::SKIPPED === $result->status ) {
				$this->logger->log(
					'step_skipped',
					$result->error_message ?? __( 'Step skipped.', 'workflow-generator' ),
					WorkflowLogger::INFO,
					array( 'step_type' => $this->get_type(), 'reason' => $result->error_message ),
					$context->get_run_id(),
					$context->get_workflow_id()
				);
			} else {
				$this->logger->log(
					'step_failed',
					$result->error_message ?? __( 'Step failed.', 'workflow-generator' ),
					WorkflowLogger::ERROR,
					array(
						'step_type' => $this->get_type(),
						'retryable' => $result->retryable,
						'duration_ms' => $duration,
					),
					$context->get_run_id(),
					$context->get_workflow_id()
				);
			}

			return $result;
		} catch ( \Throwable $e ) {
			$duration = (int) ( ( microtime( true ) - $start_time ) * 1000 );

			$this->logger->log(
				'step_exception',
				$e->getMessage(),
				WorkflowLogger::ERROR,
				array(
					'step_type'   => $this->get_type(),
					'exception'   => get_class( $e ),
					'duration_ms' => $duration,
				),
				$context->get_run_id(),
				$context->get_workflow_id()
			);

			return StepResult::failure( $e->getMessage(), false );
		}
	}

	/**
	 * Default validation — can be overridden by subclasses.
	 *
	 * @since 1.0.0
	 * @param array $config Step configuration.
	 * @return array<int, string> Validation errors.
	 */
	public function validate_config( array $config ): array {
		return array();
	}

	/**
	 * Default capabilities.
	 *
	 * @since 1.0.0
	 * @return array<int, string>
	 */
	public function get_required_capabilities(): array {
		return array( 'manage_options' );
	}

	/**
	 * Subclass-specific execution logic.
	 *
	 * @since 1.0.0
	 * @param array          $config  Step configuration.
	 * @param WorkflowContext $context Workflow context.
	 * @return StepResult
	 */
	abstract protected function do_execute( array $config, WorkflowContext $context ): StepResult;

	/**
	 * Resolve template variables in a string.
	 *
	 * Supports {{ steps.step_id.field }} and {{ trigger.source }} syntax.
	 *
	 * Substituted values can originate from prior step output (e.g. a
	 * webhook response body) or trigger data (e.g. a post title), both of
	 * which may be attacker-influenced even when the workflow itself was
	 * authored by an administrator. When $shell_safe is true, each
	 * substituted value is wrapped with escapeshellarg() so it cannot break
	 * out of a shell command the template is being built for — callers that
	 * pass the result to exec()/shell_exec()/WP_CLI::runcommand() MUST set
	 * this, and must not additionally quote the placeholder in the template.
	 *
	 * @since 1.0.0
	 * @param string         $value      String with template variables.
	 * @param WorkflowContext $context   Workflow context.
	 * @param bool           $shell_safe Escape each substituted value for shell use.
	 * @return string Resolved string.
	 */
	protected function resolve_template_vars( string $value, WorkflowContext $context, bool $shell_safe = false ): string {
		return preg_replace_callback(
			'/\{\{\s*(steps\.(\w+)\.(\w+)|trigger\.(\w+))\s*\}\}/',
			function ( array $matches ) use ( $context, $shell_safe ) {
				$resolved = null;

				if ( ! empty( $matches[1] ) && str_starts_with( $matches[1], 'steps.' ) ) {
					$step_id = $matches[2];
					$field   = $matches[3];
					$outputs = $context->get_all_outputs();

					foreach ( $outputs as $output ) {
						if ( ( $output['step_id'] ?? '' ) === $step_id ) {
							$resolved = $output['output'][ $field ] ?? null;
							break;
						}
					}
				} elseif ( ! empty( $matches[1] ) && str_starts_with( $matches[1], 'trigger.' ) ) {
					$field        = $matches[4];
					$trigger_data = $context->get( 'trigger', array() );
					$resolved     = $trigger_data[ $field ] ?? null;
				}

				if ( null === $resolved ) {
					return $matches[0];
				}

				$resolved = is_scalar( $resolved ) ? (string) $resolved : wp_json_encode( $resolved );

				return $shell_safe ? escapeshellarg( $resolved ) : $resolved;
			},
			$value
		);
	}
}
