<?php
/**
 * AI content enhancer — pipeline for content improvement.
 *
 * @package TemplateFactory\Ai
 * @since   1.0.0
 */

namespace WPAgency\TemplateFactory\Ai;

defined( 'ABSPATH' ) || exit;

/**
 * Enhancement pipeline that runs content through AI for improvements.
 *
 * Supports: spelling/grammar fixes, tone adjustment, summarization,
 * and content expansion.
 *
 * @since 1.0.0
 */
class ContentEnhancer {

	const FIX_SPELLING     = 'fix_spelling';
	const IMPROVE_GRAMMAR  = 'improve_grammar';
	const ADJUST_TONE      = 'adjust_tone';
	const SUMMARIZE        = 'summarize';
	const EXPAND_CONTENT   = 'expand_content';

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
	 * Run selected enhancements on content.
	 *
	 * @since 1.0.0
	 * @param string $content      Raw content.
	 * @param array  $enhancements Array of enhancement type constants.
	 * @param array  $params       Per-enhancement parameters (e.g., tone, target_length).
	 * @return string Enhanced content.
	 */
	public function enhance( string $content, array $enhancements, array $params = array() ): string {
		if ( empty( $content ) ) {
			return $content;
		}

		$result = $content;

		foreach ( $enhancements as $enhancement ) {
			switch ( $enhancement ) {
				case self::FIX_SPELLING:
					$result = $this->fix_spelling( $result );
					break;

				case self::IMPROVE_GRAMMAR:
					$result = $this->improve_grammar( $result );
					break;

				case self::ADJUST_TONE:
					$tone = $params['tone'] ?? 'professional';
					$result = $this->adjust_tone( $result, $tone );
					break;

				case self::SUMMARIZE:
					$max_words = $params['max_words'] ?? 100;
					$result = $this->summarize( $result, $max_words );
					break;

				case self::EXPAND_CONTENT:
					$target_words = $params['target_words'] ?? 500;
					$result = $this->expand_content( $result, $target_words );
					break;
			}
		}

		return $result;
	}

	/**
	 * Fix spelling errors.
	 *
	 * @since 1.0.0
	 * @param string $content Content to check.
	 * @return string Corrected content.
	 */
	private function fix_spelling( string $content ): string {
		$response = $this->provider->complete(
			"Fix any spelling errors in the following text. Return ONLY the corrected text, no explanation:\n\n" . $content,
			array( 'temperature' => 0.1, 'max_tokens' => max( 1000, strlen( $content ) ) )
		);

		return $response->get_content() ?: $content;
	}

	/**
	 * Improve grammar.
	 *
	 * @since 1.0.0
	 * @param string $content Content to improve.
	 * @return string Improved content.
	 */
	private function improve_grammar( string $content ): string {
		$response = $this->provider->complete(
			"Improve the grammar of the following text. Keep the same meaning and style. Return ONLY the corrected text:\n\n" . $content,
			array( 'temperature' => 0.2, 'max_tokens' => max( 1000, strlen( $content ) ) )
		);

		return $response->get_content() ?: $content;
	}

	/**
	 * Adjust content tone.
	 *
	 * @since 1.0.0
	 * @param string $content Content to adjust.
	 * @param string $tone    Target tone (professional, casual, friendly, formal).
	 * @return string Adjusted content.
	 */
	private function adjust_tone( string $content, string $tone ): string {
		$response = $this->provider->complete(
			"Rewrite the following text with a {$tone} tone. Keep the same information. Return ONLY the rewritten text:\n\n" . $content,
			array( 'temperature' => 0.4, 'max_tokens' => max( 1000, strlen( $content ) ) )
		);

		return $response->get_content() ?: $content;
	}

	/**
	 * Summarize content.
	 *
	 * @since 1.0.0
	 * @param string $content   Content to summarize.
	 * @param int    $max_words Maximum words in summary.
	 * @return string Summary.
	 */
	private function summarize( string $content, int $max_words ): string {
		$response = $this->provider->complete(
			"Summarize the following text in under {$max_words} words. Return ONLY the summary:\n\n" . $content,
			array( 'temperature' => 0.3, 'max_tokens' => 500 )
		);

		return $response->get_content() ?: $content;
	}

	/**
	 * Expand content.
	 *
	 * @since 1.0.0
	 * @param string $content      Content to expand.
	 * @param int    $target_words Target word count.
	 * @return string Expanded content.
	 */
	private function expand_content( string $content, int $target_words ): string {
		$response = $this->provider->complete(
			"Expand the following text to approximately {$target_words} words. Add relevant details, examples, and elaboration. Return ONLY the expanded text:\n\n" . $content,
			array( 'temperature' => 0.5, 'max_tokens' => max( 2000, $target_words * 4 ) )
		);

		return $response->get_content() ?: $content;
	}
}
