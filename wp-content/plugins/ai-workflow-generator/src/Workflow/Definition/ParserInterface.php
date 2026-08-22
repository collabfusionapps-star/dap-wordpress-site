<?php
/**
 * Step definition parser contract.
 *
 * @package AIWorkflowGenerator\Workflow\Definition
 * @since   1.0.0
 */

namespace WPAgency\WorkflowGenerator\Workflow\Definition;

defined( 'ABSPATH' ) || exit;

/**
 * Contract for parsing individual step definitions.
 *
 * @since 1.0.0
 */
interface ParserInterface {

	/**
	 * Parse a step definition into a structured array.
	 *
	 * @since 1.0.0
	 * @param string $input Raw step definition string.
	 * @return array Parsed step configuration.
	 */
	public function parse( string $input ): array;
}
