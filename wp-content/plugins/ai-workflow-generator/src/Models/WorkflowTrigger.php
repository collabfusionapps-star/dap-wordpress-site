<?php
/**
 * Workflow trigger value object.
 *
 * @package AIWorkflowGenerator\Models
 * @since   1.0.0
 */

namespace WPAgency\WorkflowGenerator\Models;

defined( 'ABSPATH' ) || exit;

/**
 * Value object representing a trigger registration for a workflow.
 *
 * @since 1.0.0
 */
class WorkflowTrigger {

	private int $id;
	private int $workflow_id;
	private string $trigger_type; // on_publish|on_save_post|on_schedule|on_user_register|on_api_call|manual
	private ?string $hook_event;
	private int $hook_priority;
	private ?string $schedule_expr;
	private array $trigger_config;
	private bool $is_active;
	private string $created_at;
	private string $updated_at;

	public function __construct( array $data ) {
		$this->id             = (int) ( $data['id'] ?? 0 );
		$this->workflow_id    = (int) ( $data['workflow_id'] ?? 0 );
		$this->trigger_type   = $data['trigger_type'] ?? 'manual';
		$this->hook_event     = $data['hook_event'] ?? null;
		$this->hook_priority  = (int) ( $data['hook_priority'] ?? 10 );
		$this->schedule_expr  = $data['schedule_expr'] ?? null;
		$this->trigger_config = is_array( $data['trigger_config'] ?? null ) ? $data['trigger_config'] : array();
		$this->is_active      = (bool) ( $data['is_active'] ?? true );
		$this->created_at     = $data['created_at'] ?? '';
		$this->updated_at     = $data['updated_at'] ?? '';
	}

	public static function from_db_row( object $row ): self {
		$data = get_object_vars( $row );

		if ( is_string( $data['trigger_config'] ?? null ) ) {
			$data['trigger_config'] = json_decode( $data['trigger_config'], true ) ?? array();
		}

		return new self( $data );
	}

	public function to_array(): array {
		return array(
			'id'             => $this->id,
			'workflow_id'    => $this->workflow_id,
			'trigger_type'   => $this->trigger_type,
			'hook_event'     => $this->hook_event,
			'hook_priority'  => $this->hook_priority,
			'schedule_expr'  => $this->schedule_expr,
			'trigger_config' => $this->trigger_config,
			'is_active'      => $this->is_active,
			'created_at'     => $this->created_at,
			'updated_at'     => $this->updated_at,
		);
	}

	/** @return int */ public function get_id(): int { return $this->id; }
	/** @return int */ public function get_workflow_id(): int { return $this->workflow_id; }
	/** @return string */ public function get_trigger_type(): string { return $this->trigger_type; }
	/** @return string|null */ public function get_hook_event(): ?string { return $this->hook_event; }
	/** @return int */ public function get_hook_priority(): int { return $this->hook_priority; }
	/** @return string|null */ public function get_schedule_expr(): ?string { return $this->schedule_expr; }
	/** @return array */ public function get_trigger_config(): array { return $this->trigger_config; }
	/** @return bool */ public function is_active(): bool { return $this->is_active; }
	/** @return string */ public function get_created_at(): string { return $this->created_at; }
	/** @return string */ public function get_updated_at(): string { return $this->updated_at; }
}
