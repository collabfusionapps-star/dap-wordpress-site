<?php
/**
 * Registry and dispatcher for workflow triggers.
 *
 * @package AIWorkflowGenerator\Workflow\Triggers
 * @since   1.0.0
 */

namespace WPAgency\WorkflowGenerator\Workflow\Triggers;

use WPAgency\WorkflowGenerator\Exceptions\ExecutionException;
use WPAgency\WorkflowGenerator\Logger\WorkflowLogger;
use WPAgency\WorkflowGenerator\Workflow\Engine\ExecutionEngine;
use WPAgency\WorkflowGenerator\Workflow\Registry\WorkflowRegistry;

defined( 'ABSPATH' ) || exit;

/**
 * Registers and manages WordPress event triggers for workflows.
 *
 * Reads active triggers from the database and registers WordPress hooks.
 *
 * @since 1.0.0
 */
class TriggerRegistry {

	/**
	 * Registered trigger handlers.
	 *
	 * @var array<string, TriggerInterface>
	 */
	private array $triggers = array();

	/**
	 * Workflow registry instance.
	 *
	 * @var WorkflowRegistry
	 */
	private WorkflowRegistry $registry;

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
	 * @param WorkflowRegistry $registry Workflow registry.
	 * @param ExecutionEngine  $engine   Execution engine.
	 * @param WorkflowLogger   $logger   Logger.
	 */
	public function __construct( WorkflowRegistry $registry, ExecutionEngine $engine, WorkflowLogger $logger ) {
		$this->registry = $registry;
		$this->engine   = $engine;
		$this->logger   = $logger;

		$this->register_builtin_triggers();
	}

	/**
	 * Register built-in trigger types.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	private function register_builtin_triggers(): void {
		$this->register( new OnPublishTrigger() );
		$this->register( new OnSavePostTrigger() );
		$this->register( new OnScheduleTrigger() );
		$this->register( new OnUserRegisterTrigger() );
		$this->register( new OnApiCallTrigger() );
	}

	/**
	 * Register a trigger handler.
	 *
	 * @since 1.0.0
	 * @param TriggerInterface $trigger Trigger handler.
	 * @return void
	 */
	public function register( TriggerInterface $trigger ): void {
		$this->triggers[ $trigger->get_type() ] = $trigger;
	}

	/**
	 * Register all active workflow triggers as WordPress hooks.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function register_triggers(): void {
		$active_triggers = $this->registry->get_all_active_triggers();

		foreach ( $active_triggers as $trigger_data ) {
			$trigger_type = $trigger_data['trigger_type'];
			$workflow_id  = (int) $trigger_data['workflow_id'];

			if ( ! isset( $this->triggers[ $trigger_type ] ) ) {
				continue;
			}

			$handler = $this->triggers[ $trigger_type ];
			$config  = array_merge( $trigger_data['trigger_config'] ?? array(), array(
				'workflow_id'   => $workflow_id,
				'trigger_type'  => $trigger_type,
				'trigger_id'    => $trigger_data['id'],
				'hook_event'    => $trigger_data['hook_event'] ?? '',
				'hook_priority' => (int) ( $trigger_data['hook_priority'] ?? 10 ),
				'schedule_expr' => $trigger_data['schedule_expr'] ?? '',
			) );

			$callback = function ( ...$args ) use ( $config ) {
				$this->dispatch( $config, $args );
			};

			$handler->register_hooks( $callback, $config );
		}
	}

	/**
	 * Dispatch a workflow run from a trigger event.
	 *
	 * @since 1.0.0
	 * @param array $config Trigger configuration.
	 * @param array $args   Event arguments.
	 * @return void
	 */
	public function dispatch( array $config, array $args ): void {
		$workflow_id   = (int) $config['workflow_id'];
		$trigger_type  = $config['trigger_type'];
		$handler       = $this->triggers[ $trigger_type ] ?? null;

		if ( ! $handler ) {
			return;
		}

		$event_data = $handler->handle_event( $config, $args );
		$event_data['trigger_id'] = $config['trigger_id'] ?? null;

		try {
			$run_id = $this->engine->create_run(
				$workflow_id,
				$trigger_type,
				$event_data['trigger_source'] ?? null,
				$event_data
			);

			$this->logger->log(
				'trigger_fired',
				sprintf(
					/* translators: 1: trigger type, 2: workflow ID, 3: run ID */
					__( 'Trigger "%1$s" fired for workflow %2$d (run %3$d).', 'workflow-generator' ),
					$trigger_type,
					$workflow_id,
					$run_id
				),
				WorkflowLogger::SUCCESS,
				array(
					'trigger_type' => $trigger_type,
					'workflow_id'  => $workflow_id,
					'run_id'       => $run_id,
				)
			);

			// Execute async in the background.
			$this->engine->execute_run( $run_id, false );

		} catch ( ExecutionException $e ) {
			$this->logger->log(
				'trigger_failed',
				$e->getMessage(),
				WorkflowLogger::ERROR,
				array(
					'trigger_type' => $trigger_type,
					'workflow_id'  => $workflow_id,
				)
			);
		}
	}
}
