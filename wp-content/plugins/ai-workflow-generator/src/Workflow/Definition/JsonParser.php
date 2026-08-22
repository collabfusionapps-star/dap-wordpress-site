<?php
/**
 * JSON workflow parser.
 *
 * @package AIWorkflowGenerator\Workflow\Definition
 * @since   1.0.0
 */

namespace WPAgency\WorkflowGenerator\Workflow\Definition;

defined( 'ABSPATH' ) || exit;

/**
 * Parses JSON-encoded workflow definitions.
 *
 * @since 1.0.0
 */
class JsonParser implements ParserInterface {

	/**
	 * Parse a JSON workflow definition into a structured array.
	 *
	 * @since 1.0.0
	 * @param string $json JSON-encoded workflow definition.
	 * @return array Parsed workflow configuration.
	 * @throws \InvalidArgumentException On invalid JSON.
	 */
	public function parse( string $json ): array {
		$data = json_decode( $json, true );

		if ( JSON_ERROR_NONE !== json_last_error() ) {
			throw new \InvalidArgumentException(
				sprintf(
					/* translators: %s: JSON error message */
					esc_html__( 'Invalid JSON: %s', 'workflow-generator' ),
					json_last_error_msg()
				)
			);
		}

		if ( ! is_array( $data ) ) {
			throw new \InvalidArgumentException(
				esc_html__( 'JSON must decode to an array.', 'workflow-generator' )
			);
		}

		return $data;
	}
}
