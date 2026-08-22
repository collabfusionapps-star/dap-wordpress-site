<?php
/**
 * Workflow parser contract.
 *
 * @package AIWorkflowGenerator\Contracts
 * @since   1.0.0
 */

namespace WPAgency\WorkflowGenerator\Contracts;

defined( 'ABSPATH' ) || exit;

/**
 * Contract for parsing workflow definitions from various input formats.
 *
 * @since 1.0.0
 */
interface WorkflowParserInterface {

	/**
	 * Parse workflow input into a structured array.
	 *
	 * @since 1.0.0
	 * @param string $input Raw input string (JSON, YAML, etc.).
	 * @return array Parsed workflow configuration.
	 */
	public function parse( string $input ): array;
}
