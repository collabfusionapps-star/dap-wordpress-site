<?php
/**
 * ACF field auto-fill — expands minimal field definitions using AI.
 *
 * @package TemplateFactory\Ai
 * @since   1.0.0
 */

namespace WPAgency\TemplateFactory\Ai;

defined( 'ABSPATH' ) || exit;

/**
 * Auto-fills ACF field definitions from minimal input using the AI provider.
 *
 * Takes simple field definitions (label + type) and expands them to
 * full ACF field definitions with all required properties populated.
 *
 * @since 1.0.0
 */
class AcfAutoFill {

	/**
	 * AI provider instance.
	 *
	 * @var AiProviderInterface
	 */
	private AiProviderInterface $provider;

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 * @param AiProviderInterface $provider AI provider.
	 */
	public function __construct( AiProviderInterface $provider ) {
		$this->provider = $provider;
	}

	/**
	 * Expand a minimal field list into full ACF field definitions.
	 *
	 * @since 1.0.0
	 * @param array $fields Minimal input array: [['label' => 'Subtitle', 'type' => 'text'], ...].
	 * @return array Full ACF field definitions with all properties filled.
	 */
	public function auto_fill_fields( array $fields ): array {
		if ( empty( $fields ) ) {
			return $fields;
		}

		$prompt = <<<PROMPT
I need to expand the following minimal ACF field definitions into complete, production-ready
ACF field group definitions. Add all necessary properties: key, label, name, type, instructions,
default_value, required, placeholder, conditional_logic, wrapper, and any type-specific settings.

Input fields:
{$this->format_fields_for_prompt( $fields )}

Output ONLY valid JSON — an array of complete ACF field objects.
PROMPT;

		$response = $this->provider->complete( $prompt, array(
			'temperature' => 0.3,
			'max_tokens'  => 4000,
		) );

		$content = $response->get_content();
		$filled  = json_decode( $content, true );

		return is_array( $filled ) ? $filled : $fields;
	}

	/**
	 * Format fields for the prompt.
	 *
	 * @since 1.0.0
	 * @param array $fields Field definitions.
	 * @return string Formatted field list.
	 */
	private function format_fields_for_prompt( array $fields ): string {
		$output = '';
		foreach ( $fields as $i => $field ) {
			$output .= sprintf(
				"%d. Label: %s | Type: %s %s\n",
				$i + 1,
				$field['label'] ?? $field['name'] ?? 'Unnamed',
				$field['type'] ?? 'text',
				isset( $field['instructions'] ) ? '| Instructions: ' . $field['instructions'] : ''
			);
		}
		return $output;
	}
}
