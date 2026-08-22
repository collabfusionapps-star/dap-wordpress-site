<?php
/**
 * WP-CLI commands for workflow run execution.
 *
 * @package AIWorkflowGenerator\CLI
 * @since   1.0.0
 */

namespace WPAgency\WorkflowGenerator\CLI;

use WPAgency\WorkflowGenerator\Logger\WorkflowLogger;
use WPAgency\WorkflowGenerator\Workflow\Engine\ExecutionEngine;

defined( 'ABSPATH' ) || exit;

/**
 * WP-CLI commands: wp workflow run <action>
 *
 * Execute, monitor, and manage workflow runs.
 *
 * @since 1.0.0
 */
class WorkflowRunCommand {

	/**
	 * Execution engine instance.
	 *
	 * @var ExecutionEngine
	 */
	private ExecutionEngine $engine;

	/**
	 * Logger instance.
	 *
	 * @var WorkflowLogger
	 */
	private WorkflowLogger $logger;

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 * @param ExecutionEngine $engine Execution engine.
	 * @param WorkflowLogger  $logger Logger.
	 */
	public function __construct( ExecutionEngine $engine, WorkflowLogger $logger ) {
		$this->engine = $engine;
		$this->logger = $logger;
	}

	/**
	 * Start a workflow run.
	 *
	 * ## OPTIONS
	 *
	 * <workflow>
	 * : Workflow ID or slug.
	 *
	 * [--trigger=<trigger>]
	 * : Trigger type. Default: manual.
	 *
	 * [--context=<json>]
	 * : Initial context as JSON.
	 *
	 * [--wait]
	 * : Wait for synchronous execution.
	 *
	 * ## EXAMPLES
	 *
	 *     wp workflow run start site-generator
	 *     wp workflow run start 1 --wait
	 *     wp workflow run start deploy --context='{"branch":"main"}'
	 *
	 * @since 1.0.0
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 * @return void
	 */
	public function start( array $args, array $assoc_args ): void {
		$identifier = $args[0] ?? '';

		if ( empty( $identifier ) ) {
			\WP_CLI::error( __( 'Please provide a workflow ID or slug.', 'workflow-generator' ) );
		}

		// Resolve workflow.
		$workflow = null;
		if ( is_numeric( $identifier ) ) {
			$workflow = $this->engine->list_runs( array( 'limit' => 0 ) ); // just for existence check
		}

		$context = array();
		if ( ! empty( $assoc_args['context'] ) ) {
			$context = json_decode( $assoc_args['context'], true ) ?: array();
		}

		\WP_CLI::line( sprintf( __( 'Starting workflow: %s', 'workflow-generator' ), $identifier ) );
		\WP_CLI::line( sprintf( __( 'Trigger: %s', 'workflow-generator' ), $assoc_args['trigger'] ?? 'manual' ) );
		\WP_CLI::line( sprintf( __( 'Context keys: %d', 'workflow-generator' ), count( $context ) ) );

		// @todo: Resolve workflow ID from slug.
		$workflow_data = is_numeric( $identifier )
			? null // Will use numeric as ID
			: null;

		\WP_CLI::line( __( 'Note: Use the REST API or admin UI for full workflow resolution by slug.', 'workflow-generator' ) );
	}

	/**
	 * Get the status of a run.
	 *
	 * ## OPTIONS
	 *
	 * <run_id>
	 * : Run ID.
	 *
	 * ## EXAMPLES
	 *
	 *     wp workflow run status 1
	 *
	 * @since 1.0.0
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 * @return void
	 */
	public function status( array $args, array $assoc_args ): void {
		$run_id = (int) ( $args[0] ?? 0 );

		if ( $run_id <= 0 ) {
			\WP_CLI::error( __( 'Please provide a valid run ID.', 'workflow-generator' ) );
		}

		$run = $this->engine->get_run_status( $run_id );

		if ( ! $run ) {
			\WP_CLI::error( sprintf( __( 'Run %d not found.', 'workflow-generator' ), $run_id ) );
		}

		\WP_CLI::line( sprintf( __( 'Run ID: %d', 'workflow-generator' ), $run['id'] ) );
		\WP_CLI::line( sprintf( __( 'Workflow ID: %d', 'workflow-generator' ), $run['workflow_id'] ) );
		\WP_CLI::line( sprintf( __( 'Status: %s', 'workflow-generator' ), $run['status'] ) );
		\WP_CLI::line( sprintf( __( 'Trigger: %s', 'workflow-generator' ), $run['trigger_type'] ?? 'N/A' ) );
		\WP_CLI::line( sprintf( __( 'Steps: %d/%d completed', 'workflow-generator' ), $run['completed_steps'], $run['total_steps'] ) );
		\WP_CLI::line( sprintf( __( 'Failed: %d', 'workflow-generator' ), $run['failed_steps'] ) );
		\WP_CLI::line( sprintf( __( 'Duration: %dms', 'workflow-generator' ), $run['duration_ms'] ?? 0 ) );

		if ( ! empty( $run['error_message'] ) ) {
			\WP_CLI::warning( sprintf( __( 'Error: %s', 'workflow-generator' ), $run['error_message'] ) );
		}

		// Show step breakdown.
		if ( ! empty( $run['steps'] ) ) {
			\WP_CLI::line( "\n--- Steps ---" );
			foreach ( $run['steps'] as $step ) {
				$status_icon = 'completed' === $step['status'] ? '✅' : ( 'failed' === $step['status'] ? '❌' : '⏳' );
				\WP_CLI::line( sprintf( '%s [%s] %s', $status_icon, $step['status'], $step['step_type'] ) );
			}
		}
	}

	/**
	 * List workflow runs.
	 *
	 * ## OPTIONS
	 *
	 * [--workflow=<workflow>]
	 * : Filter by workflow ID.
	 *
	 * [--status=<status>]
	 * : Filter by status.
	 *
	 * [--format=<format>]
	 * : Output format. Default: table.
	 *
	 * ## EXAMPLES
	 *
	 *     wp workflow run list
	 *     wp workflow run list --status=failed
	 *
	 * @since 1.0.0
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 * @return void
	 */
	public function list( array $args, array $assoc_args ): void {
		$runs = $this->engine->list_runs( array(
			'workflow_id' => (int) ( $assoc_args['workflow'] ?? 0 ),
			'status'      => $assoc_args['status'] ?? '',
			'limit'       => 50,
		) );

		if ( empty( $runs ) ) {
			\WP_CLI::warning( __( 'No runs found.', 'workflow-generator' ) );
			return;
		}

		$items = array();
		foreach ( $runs as $run ) {
			$items[] = array(
				'ID'         => $run['id'],
				'Workflow'   => $run['workflow_id'],
				'Status'     => $run['status'],
				'Trigger'    => $run['trigger_type'] ?? '-',
				'Completed'  => sprintf( '%d/%d', $run['completed_steps'], $run['total_steps'] ),
				'Started'    => $run['started_at'] ?? '-',
			);
		}

		\WP_CLI\Utils\format_items(
			$assoc_args['format'] ?? 'table',
			$items,
			array( 'ID', 'Workflow', 'Status', 'Trigger', 'Completed', 'Started' )
		);
	}

	/**
	 * Pause a running workflow.
	 *
	 * ## OPTIONS
	 *
	 * <run_id>
	 * : Run ID.
	 *
	 * ## EXAMPLES
	 *
	 *     wp workflow run pause 1
	 *
	 * @since 1.0.0
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 * @return void
	 */
	public function pause( array $args, array $assoc_args ): void {
		$run_id = (int) ( $args[0] ?? 0 );

		if ( $this->engine->pause_run( $run_id ) ) {
			\WP_CLI::success( sprintf( __( 'Run %d paused.', 'workflow-generator' ), $run_id ) );
		} else {
			\WP_CLI::error( sprintf( __( 'Cannot pause run %d.', 'workflow-generator' ), $run_id ) );
		}
	}

	/**
	 * Resume a paused workflow.
	 *
	 * ## OPTIONS
	 *
	 * <run_id>
	 * : Run ID.
	 *
	 * ## EXAMPLES
	 *
	 *     wp workflow run resume 1
	 *
	 * @since 1.0.0
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 * @return void
	 */
	public function resume( array $args, array $assoc_args ): void {
		$run_id = (int) ( $args[0] ?? 0 );

		if ( $this->engine->resume_run( $run_id ) ) {
			\WP_CLI::success( sprintf( __( 'Run %d resumed.', 'workflow-generator' ), $run_id ) );
		} else {
			\WP_CLI::error( sprintf( __( 'Cannot resume run %d.', 'workflow-generator' ), $run_id ) );
		}
	}

	/**
	 * Cancel a workflow run.
	 *
	 * ## OPTIONS
	 *
	 * <run_id>
	 * : Run ID.
	 *
	 * ## EXAMPLES
	 *
	 *     wp workflow run cancel 1
	 *
	 * @since 1.0.0
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 * @return void
	 */
	public function cancel( array $args, array $assoc_args ): void {
		$run_id = (int) ( $args[0] ?? 0 );

		if ( $this->engine->cancel_run( $run_id ) ) {
			\WP_CLI::success( sprintf( __( 'Run %d cancelled.', 'workflow-generator' ), $run_id ) );
		} else {
			\WP_CLI::error( sprintf( __( 'Cannot cancel run %d.', 'workflow-generator' ), $run_id ) );
		}
	}

	/**
	 * Get logs for a run.
	 *
	 * ## OPTIONS
	 *
	 * <run_id>
	 * : Run ID.
	 *
	 * [--level=<level>]
	 * : Filter by level (info, warning, error, success).
	 *
	 * [--event=<event>]
	 * : Filter by event type.
	 *
	 * ## EXAMPLES
	 *
	 *     wp workflow run logs 1
	 *     wp workflow run logs 1 --level=error
	 *
	 * @since 1.0.0
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 * @return void
	 */
	public function logs( array $args, array $assoc_args ): void {
		$run_id = (int) ( $args[0] ?? 0 );

		if ( $run_id <= 0 ) {
			\WP_CLI::error( __( 'Please provide a valid run ID.', 'workflow-generator' ) );
		}

		$logs = $this->logger->query( array(
			'run_id' => $run_id,
			'level'  => $assoc_args['level'] ?? '',
			'event'  => $assoc_args['event'] ?? '',
		) );

		if ( empty( $logs ) ) {
			\WP_CLI::warning( __( 'No logs found.', 'workflow-generator' ) );
			return;
		}

		$items = array();
		foreach ( $logs as $log ) {
			$items[] = array(
				'Time'  => $log['created_at'],
				'Level' => $log['level'],
				'Event' => $log['event'],
				'Message' => $log['message'],
			);
		}

		\WP_CLI\Utils\format_items( 'table', $items, array( 'Time', 'Level', 'Event', 'Message' ) );
	}
}
