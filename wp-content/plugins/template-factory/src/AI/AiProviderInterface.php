<?php
/**
 * AI provider contract.
 *
 * @package TemplateFactory\Ai
 * @since   1.0.0
 */

namespace WPAgency\TemplateFactory\Ai;

use WPAgency\TemplateFactory\Contracts\ProviderInterface;

defined( 'ABSPATH' ) || exit;

/**
 * Contract for AI service provider integration.
 *
 * @since 1.0.0
 */
interface AiProviderInterface extends ProviderInterface {

	/**
	 * Send a prompt and return generated content.
	 *
	 * @since 1.0.0
	 * @param string $prompt     The prompt text.
	 * @param array  $parameters Model parameters (temperature, max_tokens, model, etc.).
	 * @return AiResponse Response object with content and metadata.
	 */
	public function complete( string $prompt, array $parameters = array() ): AiResponse;
}
