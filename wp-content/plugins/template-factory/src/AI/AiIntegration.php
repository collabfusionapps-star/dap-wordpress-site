<?php
/**
 * AI integration layer — facade for all AI-powered features.
 *
 * @package TemplateFactory\Ai
 * @since   1.0.0
 */

namespace WPAgency\TemplateFactory\Ai;

use WPAgency\TemplateFactory\Registry\TemplateRegistry;

defined( 'ABSPATH' ) || exit;

/**
 * Main AI integration facade.
 *
 * Manages the AI provider, content suggestion, field auto-fill,
 * and content enhancement pipeline. Registers REST API routes
 * for AI-powered features.
 *
 * @since 1.0.0
 */
class AiIntegration {

	/**
	 * Template registry instance.
	 *
	 * @var TemplateRegistry
	 */
	private TemplateRegistry $registry;

	/**
	 * AI provider instance (null if not configured).
	 *
	 * @var AiProviderInterface|null
	 */
	private ?AiProviderInterface $provider = null;

	/**
	 * Suggestion engine instance.
	 *
	 * @var AiSuggestionEngine|null
	 */
	private ?AiSuggestionEngine $suggestion_engine = null;

	/**
	 * Content enhancer instance.
	 *
	 * @var ContentEnhancer|null
	 */
	private ?ContentEnhancer $content_enhancer = null;

	/**
	 * ACF auto-fill instance.
	 *
	 * @var AcfAutoFill|null
	 */
	private ?AcfAutoFill $acf_auto_fill = null;

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 * @param TemplateRegistry $registry Template registry.
	 */
	public function __construct( TemplateRegistry $registry ) {
		$this->registry = $registry;

		// Attempt to initialize AI provider from settings.
		$this->init_provider();
	}

	/**
	 * Initialize the AI provider from plugin settings.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	private function init_provider(): void {
		$settings = get_option( TF_OPTION_NAME, array() );
		$api_key  = $settings['ai_api_key'] ?? '';
		$provider = $settings['ai_provider'] ?? 'openai';

		if ( empty( $api_key ) ) {
			return;
		}

		switch ( $provider ) {
			case 'openai':
				$model = $settings['ai_model'] ?? 'gpt-4';
				$this->provider = new class( $api_key, $model ) implements AiProviderInterface {
					private string $api_key;
					private string $model;

					public function __construct( string $api_key, string $model ) {
						$this->api_key = $api_key;
						$this->model   = $model;
					}

					public function get_id(): string { return 'openai'; }
					public function get_name(): string { return 'OpenAI GPT'; }
					public function is_available(): bool { return ! empty( $this->api_key ); }

					public function complete( string $prompt, array $parameters = array() ): AiResponse {
						$model   = $parameters['model'] ?? $this->model;
						$temp    = $parameters['temperature'] ?? 0.7;
						$max_tok = $parameters['max_tokens'] ?? 2000;

						$max_retries = 2;
						$attempt     = 0;

						while ( true ) {
							$response = wp_remote_post( 'https://api.openai.com/v1/chat/completions', array(
								'headers' => array(
									'Authorization' => 'Bearer ' . $this->api_key,
									'Content-Type'  => 'application/json',
								),
								'body'    => wp_json_encode( array(
									'model'       => $model,
									'messages'    => array(
										array( 'role' => 'user', 'content' => $prompt ),
									),
									'temperature' => $temp,
									'max_tokens'  => $max_tok,
								) ),
								'timeout' => 60,
							) );

							if ( is_wp_error( $response ) ) {
								$error = sprintf( 'Network error calling OpenAI: %s', $response->get_error_message() );
								if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
									error_log( 'AiIntegration: ' . $error );
								}
								return new AiResponse( '', $model, 0, 0, false, $error );
							}

							$status = (int) wp_remote_retrieve_response_code( $response );
							$body   = json_decode( wp_remote_retrieve_body( $response ), true );

							if ( 429 === $status || $status >= 500 ) {
								if ( $attempt < $max_retries ) {
									$retry_after = wp_remote_retrieve_header( $response, 'retry-after' );
									$delay       = is_numeric( $retry_after ) ? (int) $retry_after : ( 2 ** $attempt );
									usleep( min( $delay, 10 ) * 1_000_000 );
									++$attempt;
									continue;
								}

								$error = sprintf(
									'%s after %d retries (HTTP %d): %s',
									429 === $status ? 'OpenAI rate limited' : 'OpenAI server error',
									$max_retries,
									$status,
									$body['error']['message'] ?? 'no error detail'
								);
								if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
									error_log( 'AiIntegration: ' . $error );
								}
								return new AiResponse( '', $model, 0, 0, false, $error );
							}

							if ( $status >= 400 ) {
								$error = sprintf( 'OpenAI request failed (HTTP %d): %s', $status, $body['error']['message'] ?? 'no error detail' );
								if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
									error_log( 'AiIntegration: ' . $error );
								}
								return new AiResponse( '', $model, 0, 0, false, $error );
							}

							$text = $body['choices'][0]['message']['content'] ?? '';

							return new AiResponse(
								$text,
								$model,
								$body['usage']['prompt_tokens'] ?? 0,
								$body['usage']['completion_tokens'] ?? 0,
								true,
								null
							);
						}
					}
				};
				break;

			// Future providers can be added here.
			default:
				return;
		}

		if ( $this->provider && $this->provider->is_available() ) {
			$this->suggestion_engine = new AiSuggestionEngine( $this->provider );
			$this->content_enhancer  = new ContentEnhancer( $this->provider );
			$this->acf_auto_fill     = new AcfAutoFill( $this->provider );
		}
	}

	/**
	 * Check if AI provider is configured and available.
	 *
	 * @since 1.0.0
	 * @return bool
	 */
	public function is_available(): bool {
		return null !== $this->provider && $this->provider->is_available();
	}

	/**
	 * Get the AI provider instance.
	 *
	 * @since 1.0.0
	 * @return AiProviderInterface|null
	 */
	public function get_provider(): ?AiProviderInterface {
		return $this->provider;
	}

	/**
	 * Suggest a template config from a natural language description.
	 *
	 * @since 1.0.0
	 * @param string $description Natural language description.
	 * @param array  $hints       Optional hints.
	 * @return array Template config array.
	 */
	public function suggest_template_config( string $description, array $hints = array() ): array {
		if ( ! $this->suggestion_engine ) {
			return array();
		}

		return $this->suggestion_engine->suggest_template_config( $description, $hints );
	}

	/**
	 * Enhance content through AI processing.
	 *
	 * @since 1.0.0
	 * @param string $content      Raw content.
	 * @param array  $enhancements Enhancement types.
	 * @param array  $params       Enhancement parameters.
	 * @return string Enhanced content.
	 */
	public function enhance_content( string $content, array $enhancements, array $params = array() ): string {
		if ( ! $this->content_enhancer ) {
			return $content;
		}

		return $this->content_enhancer->enhance( $content, $enhancements, $params );
	}

	/**
	 * Auto-fill ACF field definitions from minimal input.
	 *
	 * @since 1.0.0
	 * @param array $fields Minimal field definitions.
	 * @return array Full ACF field definitions.
	 */
	public function auto_fill_fields( array $fields ): array {
		if ( ! $this->acf_auto_fill ) {
			return $fields;
		}

		return $this->acf_auto_fill->auto_fill_fields( $fields );
	}

	/**
	 * Register REST API routes for AI features.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function register_rest_routes(): void {
		// AI suggest endpoint.
		register_rest_route( 'template-factory/v1', '/ai/suggest', array(
			'methods'             => 'POST',
			'callback'            => array( $this, 'rest_suggest' ),
			'permission_callback' => function () {
				return current_user_can( 'manage_options' );
			},
		) );

		// AI enhance endpoint.
		register_rest_route( 'template-factory/v1', '/ai/enhance', array(
			'methods'             => 'POST',
			'callback'            => array( $this, 'rest_enhance' ),
			'permission_callback' => function () {
				return current_user_can( 'manage_options' );
			},
		) );

		// Auto-fill fields endpoint.
		register_rest_route( 'template-factory/v1', '/ai/auto-fill', array(
			'methods'             => 'POST',
			'callback'            => array( $this, 'rest_auto_fill' ),
			'permission_callback' => function () {
				return current_user_can( 'manage_options' );
			},
		) );
	}

	/**
	 * REST callback: suggest template config from description.
	 *
	 * @since 1.0.0
	 * @param \WP_REST_Request $request Request object.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function rest_suggest( \WP_REST_Request $request ) {
		if ( ! $this->is_available() ) {
			return new \WP_Error( 'ai_not_configured', __( 'AI provider is not configured.', 'template-factory' ), array( 'status' => 400 ) );
		}

		$description = $request->get_param( 'description' );
		if ( empty( $description ) ) {
			return new \WP_Error( 'missing_description', __( 'Please provide a description.', 'template-factory' ), array( 'status' => 400 ) );
		}

		$hints = $request->get_param( 'hints' ) ?? array();
		$config = $this->suggest_template_config( $description, $hints );

		return rest_ensure_response( array(
			'success' => true,
			'config'  => $config,
		) );
	}

	/**
	 * REST callback: enhance content.
	 *
	 * @since 1.0.0
	 * @param \WP_REST_Request $request Request object.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function rest_enhance( \WP_REST_Request $request ) {
		if ( ! $this->is_available() ) {
			return new \WP_Error( 'ai_not_configured', __( 'AI provider is not configured.', 'template-factory' ), array( 'status' => 400 ) );
		}

		$content      = $request->get_param( 'content' );
		$enhancements = $request->get_param( 'enhancements' ) ?? array( 'fix_spelling' );

		if ( empty( $content ) ) {
			return new \WP_Error( 'missing_content', __( 'Please provide content to enhance.', 'template-factory' ), array( 'status' => 400 ) );
		}

		$enhanced = $this->enhance_content( $content, $enhancements );

		return rest_ensure_response( array(
			'success'  => true,
			'original' => $content,
			'enhanced' => $enhanced,
		) );
	}

	/**
	 * REST callback: auto-fill ACF fields.
	 *
	 * @since 1.0.0
	 * @param \WP_REST_Request $request Request object.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function rest_auto_fill( \WP_REST_Request $request ) {
		if ( ! $this->is_available() ) {
			return new \WP_Error( 'ai_not_configured', __( 'AI provider is not configured.', 'template-factory' ), array( 'status' => 400 ) );
		}

		$fields = $request->get_param( 'fields' ) ?? array();

		if ( empty( $fields ) ) {
			return new \WP_Error( 'missing_fields', __( 'Please provide field definitions.', 'template-factory' ), array( 'status' => 400 ) );
		}

		$filled = $this->auto_fill_fields( $fields );

		return rest_ensure_response( array(
			'success' => true,
			'fields'  => $filled,
		) );
	}
}
