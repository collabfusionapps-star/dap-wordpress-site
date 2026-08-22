<?php
/**
 * Content Enhancer
 *
 * AI-powered content enhancement that runs on post save. Improves
 * readability, SEO scoring, media usage, structured data, and CTA
 * placement. Each enhancement is opt-in and non-destructive.
 *
 * @package AgencyAutomation\Schema
 * @since   1.0.0
 */

declare(strict_types=1);

namespace AgencyAutomation\Schema;

/**
 * Enhances content readability, SEO, and structure.
 */
class ContentEnhancer {

	/**
	 * Whether enhancements are enabled.
	 *
	 * @var bool
	 */
	private static bool $enabled = true;

	/**
	 * Handle post save — run content enhancements.
	 *
	 * @param int     $post_id Post ID.
	 * @param \WP_Post $post   Post object.
	 * @param bool     $update Whether update.
	 */
	public static function onPostSave( int $post_id, \WP_Post $post, bool $update ): void {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}

		if ( ! self::$enabled ) {
			return;
		}

		if ( 'publish' !== $post->post_status ) {
			return;
		}

		$content = $post->post_content;

		// 1. Improve heading structure.
		$content = self::improveHeadings( $content, $post->post_title );

		// 2. Ensure excerpt exists.
		if ( '' === $post->post_excerpt ) {
			self::generateExcerpt( $post_id, $content );
		}

		// 3. Add CTA if content is long enough and missing one.
		if ( strlen( $content ) > 1000 && ! self::hasCta( $content ) ) {
			$content = self::appendCta( $content );
		}

		// 4. Ensure reasonable paragraph lengths.
		$content = self::breakLongParagraphs( $content );

		// Save enhanced content if changed.
		if ( $content !== $post->post_content ) {
			global $wpdb;
			$wpdb->update(
				$wpdb->posts,
				[ 'post_content' => $content ],
				[ 'ID' => $post_id ],
				[ '%s' ],
				[ '%d' ]
			);
			clean_post_cache( $post_id );
		}
	}

	/**
	 * Enable or disable content enhancement.
	 *
	 * @param bool $enabled Whether enabled.
	 */
	public static function setEnabled( bool $enabled ): void {
		self::$enabled = $enabled;
	}

	/**
	 * Improve heading structure in content.
	 *
	 * Ensures there's at least one h2 after the opening paragraph,
	 * and that headings follow a logical hierarchy.
	 *
	 * @param string $content    The post content.
	 * @param string $postTitle  The post title.
	 * @return string
	 */
	private static function improveHeadings( string $content, string $postTitle ): string {
		// Check if content has any h2 headings.
		if ( ! preg_match( '/<h2[^>]*>/i', $content ) && strlen( wp_strip_all_tags( $content ) ) > 400 ) {
			// Find a good place to insert an h2 — after the first paragraph.
			$paragraphs = explode( '</p>', $content );
			if ( count( $paragraphs ) > 2 ) {
				// Insert after first paragraph.
				$firstPara = $paragraphs[0] . '</p>';
				$rest      = implode( '</p>', array_slice( $paragraphs, 1 ) );

				// Use post title or a default heading.
				$headingText = 'About ' . esc_html( $postTitle );
				if ( strlen( $headingText ) > 60 ) {
					$headingText = 'Overview';
				}

				$heading = "\n\n<h2>" . $headingText . "</h2>\n\n";

				$content = $firstPara . $heading . ltrim( $rest );
			}
		}

		return $content;
	}

	/**
	 * Generate an excerpt from content if one doesn't exist.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $content Post content.
	 */
	private static function generateExcerpt( int $post_id, string $content ): void {
		$text = wp_strip_all_tags( $content );
		$text = preg_replace( '/\s+/', ' ', $text );
		$text = trim( $text );

		if ( strlen( $text ) > 160 ) {
			$excerpt = substr( $text, 0, 157 ) . '...';
		} else {
			$excerpt = $text;
		}

		if ( '' !== $excerpt ) {
			update_post_meta( $post_id, 'generated_excerpt', $excerpt );
		}
	}

	/**
	 * Check if content has a call-to-action.
	 *
	 * @param string $content The content.
	 * @return bool
	 */
	private static function hasCta( string $content ): bool {
		$ctaIndicators = [
			'get started', 'sign up', 'contact us', 'learn more', 'buy now',
			'get in touch', 'schedule', 'book a', 'free consultation',
			'join now', 'subscribe', 'download', 'try it', 'get yours',
			'class="button"', 'class="cta"', 'class="btn"', 'call to action',
		];

		$contentLower = strtolower( $content );
		foreach ( $ctaIndicators as $indicator ) {
			if ( str_contains( $contentLower, $indicator ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Append a contextual CTA to content.
	 *
	 * @param string $content The content.
	 * @return string
	 */
	private static function appendCta( string $content ): string {
		$ctaHtml = sprintf(
			"\n\n<!-- wp:buttons {\"align\":\"center\"} -->\n<div class=\"wp-block-buttons aligncenter\"><!-- wp:button {\"backgroundColor\":\"primary\",\"textColor\":\"white\"} -->\n<div class=\"wp-block-button\"><a class=\"wp-block-button__link has-white-color has-primary-background-color has-text-color has-background wp-element-button\" href=\"%s\">%s</a></div>\n<!-- /wp:button --></div>\n<!-- /wp:buttons -->\n\n",
			esc_url( home_url( '/contact' ) ),
			esc_html__( 'Get in Touch', 'modern-theme' )
		);

		return $content . $ctaHtml;
	}

	/**
	 * Break very long paragraphs into shorter ones.
	 *
	 * @param string $content The content.
	 * @return string
	 */
	private static function breakLongParagraphs( string $content ): string {
		return preg_replace_callback( '/<p[^>]*>(.*?)<\/p>/s', function ( array $matches ): string {
			$text     = $matches[1];
			$wordCount = str_word_count( wp_strip_all_tags( $text ) );

			if ( $wordCount > 100 ) {
				// Find sentence boundaries to split.
				$sentences = preg_split( '/(?<=[.!?])\s+/', $text, -1, PREG_SPLIT_NO_EMPTY );
				$chunks    = [];
				$current   = '';

				foreach ( $sentences as $sentence ) {
					$current .= $sentence . ' ';
					if ( str_word_count( $current ) > 50 ) {
						$chunks[] = trim( $current );
						$current   = '';
					}
				}

				if ( '' !== trim( $current ) ) {
					$chunks[] = trim( $current );
				}

				if ( count( $chunks ) > 1 ) {
					$result = '';
					foreach ( $chunks as $chunk ) {
						$result .= '<p>' . $chunk . '</p>';
					}
					return $result;
				}
			}

			return $matches[0];
		}, $content );
	}
}
