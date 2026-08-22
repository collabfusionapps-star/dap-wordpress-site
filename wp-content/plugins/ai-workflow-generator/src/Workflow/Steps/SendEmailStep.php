<?php
/**
 * Step: Send an email notification.
 *
 * @package AIWorkflowGenerator\Workflow\Steps
 * @since   1.0.0
 */

namespace WPAgency\WorkflowGenerator\Workflow\Steps;

use WPAgency\WorkflowGenerator\Workflow\State\WorkflowContext;

defined( 'ABSPATH' ) || exit;

/**
 * Sends an email via wp_mail with configurable to, subject, and body.
 *
 * @since 1.0.0
 */
class SendEmailStep extends AbstractStep {

	/**
	 * Get the step type identifier.
	 *
	 * @since 1.0.0
	 * @return string
	 */
	public function get_type(): string {
		return 'send_email';
	}

	/**
	 * Execute step: send an email.
	 *
	 * @since 1.0.0
	 * @param array          $config  Step configuration.
	 * @param WorkflowContext $context Workflow context.
	 * @return StepResult
	 */
	protected function do_execute( array $config, WorkflowContext $context ): StepResult {
		$to      = $this->resolve_template_vars( $config['to'] ?? '', $context );
		$subject = $this->resolve_template_vars( $config['subject'] ?? '', $context );
		$message = $this->resolve_template_vars( $config['message'] ?? '', $context );
		$headers = $config['headers'] ?? array();
		$attachments = $config['attachments'] ?? array();

		if ( empty( $to ) ) {
			return StepResult::failure( __( 'SendEmail step requires "to" address.', 'workflow-generator' ) );
		}

		if ( empty( $subject ) ) {
			return StepResult::failure( __( 'SendEmail step requires "subject".', 'workflow-generator' ) );
		}

		// Support HTML content.
		if ( ! empty( $config['html'] ) ) {
			if ( ! is_array( $headers ) ) {
				$headers = array( $headers );
			}
			$headers[] = 'Content-Type: text/html; charset=UTF-8';
		}

		$sent = wp_mail( $to, $subject, $message, $headers, $attachments );

		if ( ! $sent ) {
			return StepResult::failure( __( 'Failed to send email.', 'workflow-generator' ), true );
		}

		return StepResult::success( array(
			'to'      => $to,
			'subject' => $subject,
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

		if ( empty( $config['to'] ) ) {
			$errors[] = __( 'SendEmail step requires "to".', 'workflow-generator' );
		}
		if ( empty( $config['subject'] ) ) {
			$errors[] = __( 'SendEmail step requires "subject".', 'workflow-generator' );
		}

		return $errors;
	}
}
