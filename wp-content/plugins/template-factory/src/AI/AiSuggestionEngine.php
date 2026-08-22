<?php
/**
 * AI suggestion engine — generates template configs from natural language.
 *
 * @package TemplateFactory\Ai
 * @since   1.0.0
 */

namespace WPAgency\TemplateFactory\Ai;

defined( 'ABSPATH' ) || exit;

/**
 * Suggests content structures and template configurations based on
 * natural language descriptions.
 *
 * @since 1.0.0
 */
class AiSuggestionEngine {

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
	 * Generate a full template config from a natural language description.
	 *
	 * @since 1.0.0
	 * @param string $description Natural language template description.
	 * @param array  $hints       Optional hints (post_type, tone, style).
	 * @return array Template config array ready for registry storage.
	 */
	public function suggest_template_config( string $description, array $hints = array() ): array {
		$system_prompt = <<<'PROMPT'
You are a WordPress template architect. Given a natural language description,
generate a complete template configuration as JSON.

Output ONLY valid JSON matching this schema:
{
  "description": "Brief template description",
  "acf_fields": [array of ACF field group definitions],
  "block_templates": { "post_type": "page", "blocks": [] },
  "page_template": { "name": "...", "slug": "...", "php_markup": "..." },
  "assets": [array of CSS/JS asset definitions],
  "seo": { "meta_title": "...", "meta_description": "..." }
}

Make the config detailed and production-ready.
PROMPT;

		$hint_text = ! empty( $hints ) ? "\nHints: " . wp_json_encode( $hints ) : '';

		$response = $this->provider->complete(
			$system_prompt . "\n\nDescription: " . $description . $hint_text . "\n\nReturn ONLY the JSON config, no explanation.",
			array( 'temperature' => 0.4, 'max_tokens' => 4000 )
		);

		$content = $response->get_content();
		$config  = json_decode( $content, true );

		return is_array( $config ) ? $config : array();
	}

	/**
	 * Suggest ACF field group structure for a given content type.
	 *
	 * @since 1.0.0
	 * @param string $content_type Content type (e.g., 'team member', 'product').
	 * @return array Array of field group definitions.
	 */
	public function suggest_field_groups( string $content_type ): array {
		$prompt = <<<PROMPT
Generate ACF field group definitions for a WordPress "{$content_type}" content type.
Include fields for: title, description, image, and at least 3 other relevant fields.

Output ONLY valid JSON: an array of ACF field group objects with 'key', 'title', 'fields' arrays.
Each field must have: key, label, name, type, instructions, and default_value where appropriate.
PROMPT;

		$response = $this->provider->complete( $prompt, array(
			'temperature' => 0.3,
			'max_tokens'  => 3000,
		) );

		$content = $response->get_content();
		$groups  = json_decode( $content, true );

		return is_array( $groups ) ? $groups : array();
	}
}
