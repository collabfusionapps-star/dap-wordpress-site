<?php
/**
 * Mutable context bag passed between workflow steps.
 *
 * @package AIWorkflowGenerator\Workflow\State
 * @since   1.0.0
 */

namespace WPAgency\WorkflowGenerator\Workflow\State;

defined( 'ABSPATH' ) || exit;

/**
 * Holds mutable key-value data shared across steps in a workflow run.
 *
 * @since 1.0.0
 */
class WorkflowContext {

	/**
	 * Key-value context data.
	 *
	 * @var array
	 */
	private array $data;

	/**
	 * Step outputs indexed by step ID.
	 *
	 * @var array<string, array>
	 */
	private array $outputs;

	/**
	 * Workflow definition ID.
	 *
	 * @var int
	 */
	private int $workflow_id;

	/**
	 * Workflow run ID.
	 *
	 * @var int
	 */
	private int $run_id;

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 * @param array  $data        Initial context data.
	 * @param int    $workflow_id Workflow definition ID.
	 * @param int    $run_id      Workflow run ID.
	 * @param array  $outputs     Optional pre-populated step outputs.
	 */
	public function __construct( array $data = array(), int $workflow_id = 0, int $run_id = 0, array $outputs = array() ) {
		$this->data        = $data;
		$this->workflow_id = $workflow_id;
		$this->run_id      = $run_id;
		$this->outputs     = $outputs;
	}

	/**
	 * Set a context value.
	 *
	 * @since 1.0.0
	 * @param string $key   Context key.
	 * @param mixed  $value Context value.
	 * @return void
	 */
	public function set( string $key, $value ): void {
		$this->data[ $key ] = $value;
	}

	/**
	 * Get a context value.
	 *
	 * @since 1.0.0
	 * @param string $key     Context key.
	 * @param mixed  $default Default if key not found.
	 * @return mixed
	 */
	public function get( string $key, $default = null ) {
		return $this->data[ $key ] ?? $default;
	}

	/**
	 * Check if a key exists in context.
	 *
	 * @since 1.0.0
	 * @param string $key Context key.
	 * @return bool
	 */
	public function has( string $key ): bool {
		return array_key_exists( $key, $this->data );
	}

	/**
	 * Set output data for a step.
	 *
	 * @since 1.0.0
	 * @param string $step_id Step identifier.
	 * @param mixed  $output  Output data.
	 * @return void
	 */
	public function set_output( string $step_id, $output ): void {
		$this->outputs[ $step_id ] = $output;
	}

	/**
	 * Get output from a specific step.
	 *
	 * @since 1.0.0
	 * @param string $step_id Step identifier.
	 * @param mixed  $default Default if not found.
	 * @return mixed
	 */
	public function get_output( string $step_id, $default = null ) {
		return $this->outputs[ $step_id ] ?? $default;
	}

	/**
	 * Get all step outputs.
	 *
	 * @since 1.0.0
	 * @return array<string, array>
	 */
	public function get_all_outputs(): array {
		return $this->outputs;
	}

	/**
	 * Get the workflow ID.
	 *
	 * @since 1.0.0
	 * @return int
	 */
	public function get_workflow_id(): int {
		return $this->workflow_id;
	}

	/**
	 * Get the run ID.
	 *
	 * @since 1.0.0
	 * @return int
	 */
	public function get_run_id(): int {
		return $this->run_id;
	}

	/**
	 * Merge multiple context updates at once.
	 *
	 * @since 1.0.0
	 * @param array $updates Key-value pairs to merge.
	 * @return void
	 */
	public function merge( array $updates ): void {
		foreach ( $updates as $key => $value ) {
			$this->data[ $key ] = $value;
		}
	}

	/**
	 * Export context as an array for persistence.
	 *
	 * @since 1.0.0
	 * @return array
	 */
	public function to_array(): array {
		return array(
			'data'        => $this->data,
			'outputs'     => $this->outputs,
			'workflow_id' => $this->workflow_id,
			'run_id'      => $this->run_id,
		);
	}

	/**
	 * Create a WorkflowContext from a persisted array.
	 *
	 * @since 1.0.0
	 * @param array $data Data array from to_array() or DB.
	 * @return self
	 */
	public static function from_array( array $data ): self {
		return new self(
			$data['data'] ?? array(),
			(int) ( $data['workflow_id'] ?? 0 ),
			(int) ( $data['run_id'] ?? 0 ),
			$data['outputs'] ?? array()
		);
	}
}
