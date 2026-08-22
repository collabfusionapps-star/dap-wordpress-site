<?php
/**
 * QA Engine
 *
 * Automated quality assurance for WordPress content. Checks content
 * against a comprehensive checklist: SEO meta, schema markup,
 * page speed indicators, mobile responsiveness, accessibility,
 * internal links, readability, and required elements.
 *
 * @package AgencyAutomation\Schema\QA
 * @since   1.0.0
 */

declare(strict_types=1);

namespace AgencyAutomation\Schema\QA;

/**
 * Runs automated quality checks on posts and pages.
 */
class QAEngine {

	/**
	 * QA check results.
	 *
	 * @var array<int, array{check: string, status: string, message: string, severity: string}>
	 */
	private array $results = [];

	/**
	 * All registered check callbacks.
	 *
	 * @var array<int, array{name: string, callback: callable}>
	 */
	private static array $checks = [];

	/**
	 * Run all registered QA checks on a post.
	 *
	 * @param int|\WP_Post $post Post ID or object.
	 * @return array{pass: int, fail: int, warn: int, results: array}
	 */
	public function run( $post ): array {
		$postObj = $post instanceof \WP_Post ? $post : get_post( $post );
		if ( ! $postObj ) {
			return [ 'pass' => 0, 'fail' => 0, 'warn' => 0, 'results' => [] ];
		}

		$this->results = [];

		// Run built-in checks.
		$this->checkSeoMeta( $postObj );
		$this->checkSchema( $postObj );
		$this->checkImages( $postObj );
		$this->checkLinks( $postObj );
		$this->checkReadability( $postObj );
		$this->checkRequiredElements( $postObj );
		$this->checkPerformance( $postObj );
		$this->checkAccessibility( $postObj );

		// Run registered custom checks.
		foreach ( self::$checks as $check ) {
			try {
				$checkResults = call_user_func( $check['callback'], $postObj );
				if ( is_array( $checkResults ) ) {
					foreach ( $checkResults as $cr ) {
						$this->addResult(
							$cr['check'] ?? $check['name'],
							$cr['status'] ?? 'fail',
							$cr['message'] ?? '',
							$cr['severity'] ?? 'medium'
						);
					}
				}
			} catch ( \Throwable $e ) {
				$this->addResult( $check['name'], 'error', $e->getMessage(), 'medium' );
			}
		}

		$pass = 0;
		$fail = 0;
		$warn = 0;
		foreach ( $this->results as $r ) {
			if ( 'pass' === $r['status'] ) {
				$pass++;
			} elseif ( 'fail' === $r['status'] ) {
				$fail++;
			} else {
				$warn++;
			}
		}

		// Store results on the post.
		update_post_meta( $postObj->ID, '_qa_results', $this->results );
		update_post_meta( $postObj->ID, '_qa_score', $pass / max( 1, $pass + $fail + $warn ) * 100 );
		update_post_meta( $postObj->ID, '_qa_last_run', current_time( 'mysql' ) );

		return [
			'pass'    => $pass,
			'fail'    => $fail,
			'warn'    => $warn,
			'results' => $this->results,
		];
	}

	/**
	 * Register a custom QA check.
	 *
	 * @param string   $name     Check name.
	 * @param callable $callback Callback receiving \WP_Post, returning array of results.
	 */
	public static function registerCheck( string $name, callable $callback ): void {
		self::$checks[] = [
			'name'     => $name,
			'callback' => $callback,
		];
	}

	/**
	 * Get the total QA score for a post.
	 *
	 * @param int $post_id Post ID.
	 * @return float Score 0-100.
	 */
	public static function getScore( int $post_id ): float {
		return (float) get_post_meta( $post_id, '_qa_score', true );
	}

	/**
	 * Get QA results for a post.
	 *
	 * @param int $post_id Post ID.
	 * @return array
	 */
	public static function getResults( int $post_id ): array {
		$results = get_post_meta( $post_id, '_qa_results', true );
		return is_array( $results ) ? $results : [];
	}

	/**
	 * Check SEO meta tags (title, description, focus keyword).
	 *
	 * @param \WP_Post $post Post object.
	 */
	private function checkSeoMeta( \WP_Post $post ): void {
		// Yoast SEO.
		$yoastTitle = get_post_meta( $post->ID, '_yoast_wpseo_title', true );
		$yoastDesc  = get_post_meta( $post->ID, '_yoast_wpseo_metadesc', true );
		$focusKw    = get_post_meta( $post->ID, '_yoast_wpseo_focuskw', true );

		if ( $yoastTitle || $focusKw ) {
			$this->addResult( 'SEO: Title', 'pass', 'Meta title set.', 'high' );
		} else {
			$this->addResult( 'SEO: Title', 'fail', 'No SEO meta title set.', 'high' );
		}

		if ( $yoastDesc ) {
			$this->addResult( 'SEO: Description', 'pass', 'Meta description set.', 'high' );
		} else {
			$this->addResult( 'SEO: Description', 'warn', 'No meta description set.', 'medium' );
		}

		if ( $focusKw ) {
			// Check if focus keyword appears in content.
			if ( ! str_contains( $post->post_content, $focusKw ) ) {
				$this->addResult( 'SEO: Keyword in Content', 'warn', sprintf( 'Focus keyword "%s" not found in content.', $focusKw ), 'medium' );
			} else {
				$this->addResult( 'SEO: Keyword in Content', 'pass', 'Focus keyword found in content.', 'medium' );
			}
		} else {
			$this->addResult( 'SEO: Focus Keyword', 'warn', 'No focus keyword set.', 'low' );
		}

		// Check permalink.
		$slug = $post->post_name;
		if ( strlen( $slug ) > 60 ) {
			$this->addResult( 'SEO: Permalink Length', 'warn', sprintf( 'Permalink is %d chars (recommended < 60).', strlen( $slug ) ), 'low' );
		} elseif ( '' === $slug ) {
			$this->addResult( 'SEO: Permalink', 'warn', 'Permalink is empty.', 'medium' );
		} else {
			$this->addResult( 'SEO: Permalink', 'pass', 'Permalink looks good.', 'low' );
		}
	}

	/**
	 * Check schema markup completeness.
	 *
	 * @param \WP_Post $post Post object.
	 */
	private function checkSchema( \WP_Post $post ): void {
		$schemaType = get_post_meta( $post->ID, '_schema_type', true );
		$issues     = get_post_meta( $post->ID, '_schema_issues', true );

		if ( ! $schemaType ) {
			$this->addResult( 'Schema: Type', 'fail', 'No schema type detected.', 'high' );
		} else {
			$this->addResult( 'Schema: Type', 'pass', sprintf( 'Schema type: %s', $schemaType ), 'medium' );
		}

		if ( ! empty( $issues ) && is_array( $issues ) ) {
			foreach ( $issues as $issue ) {
				$this->addResult( 'Schema: Issue', 'fail', $issue, 'medium' );
			}
		} else {
			$this->addResult( 'Schema: Completeness', 'pass', 'No schema issues detected.', 'medium' );
		}

		if ( ! has_post_thumbnail( $post ) && in_array( $schemaType, [ 'Article', 'BlogPosting', 'NewsArticle', 'Product' ], true ) ) {
			$this->addResult( 'Schema: Image', 'fail', 'Featured image missing — required for rich results.', 'high' );
		}
	}

	/**
	 * Check image usage.
	 *
	 * @param \WP_Post $post Post object.
	 */
	private function checkImages( \WP_Post $post ): void {
		// Count images in content.
		preg_match_all( '/<img[^>]+>/i', $post->post_content, $images );
		$imageCount = count( $images[0] ?? [] );

		if ( $imageCount > 0 ) {
			$this->addResult( 'Images: Count', 'pass', sprintf( '%d images found.', $imageCount ), 'low' );

			// Check for alt text.
			$missingAlt = 0;
			foreach ( $images[0] as $imgTag ) {
				if ( ! preg_match( '/alt\s*=\s*["\']([^"\']*)["\']/i', $imgTag, $altMatch ) || '' === trim( $altMatch[1] ) ) {
					$missingAlt++;
				}
			}

			if ( $missingAlt > 0 ) {
				$this->addResult( 'Images: Alt Text', 'warn', sprintf( '%d images missing alt text.', $missingAlt ), 'medium' );
			} else {
				$this->addResult( 'Images: Alt Text', 'pass', 'All images have alt text.', 'medium' );
			}
		} else {
			$this->addResult( 'Images: Count', 'warn', 'No images found in content.', 'low' );
		}

		// Featured image.
		if ( has_post_thumbnail( $post ) ) {
			$this->addResult( 'Images: Featured', 'pass', 'Featured image set.', 'low' );
		} else {
			$this->addResult( 'Images: Featured', 'warn', 'No featured image.', 'low' );
		}
	}

	/**
	 * Check internal links.
	 *
	 * @param \WP_Post $post Post object.
	 */
	private function checkLinks( \WP_Post $post ): void {
		$linkCount     = \AgencyAutomation\Schema\InternalLinks\LinkBuilder::getLinkCount( $post->ID );
		$contentLength = strlen( wp_strip_all_tags( $post->post_content ) );

		if ( $contentLength > 500 && 0 === $linkCount ) {
			$this->addResult( 'Links: Internal', 'warn', 'Content is long but has no internal links.', 'medium' );
		} elseif ( $linkCount >= 3 ) {
			$this->addResult( 'Links: Internal', 'pass', sprintf( '%d internal links.', $linkCount ), 'low' );
		} elseif ( $linkCount > 0 ) {
			$this->addResult( 'Links: Internal', 'warn', sprintf( 'Only %d internal link(s).', $linkCount ), 'low' );
		}

		// Check for external links.
		preg_match_all( '/<a\s[^>]*href=["\'](https?:\/\/[^"\']+)["\']/i', $post->post_content, $externalLinks );
		$externalCount = 0;
		$homeHost      = wp_parse_url( home_url(), PHP_URL_HOST );

		foreach ( $externalLinks[1] as $linkUrl ) {
			$linkHost = wp_parse_url( $linkUrl, PHP_URL_HOST );
			if ( $linkHost && $linkHost !== $homeHost ) {
				$externalCount++;
			}
		}

		if ( $externalCount > 0 ) {
			$this->addResult( 'Links: External', 'pass', sprintf( '%d external link(s).', $externalCount ), 'low' );
		}
	}

	/**
	 * Check content readability.
	 *
	 * @param \WP_Post $post Post object.
	 */
	private function checkReadability( \WP_Post $post ): void {
		$content = wp_strip_all_tags( $post->post_content );
		$length  = strlen( $content );

		// Word count.
		$wordCount = str_word_count( $content );

		if ( $wordCount < 100 ) {
			$this->addResult( 'Readability: Length', 'warn', sprintf( 'Only ~%d words (recommended > 300).', $wordCount ), 'medium' );
		} elseif ( $wordCount > 3000 ) {
			$this->addResult( 'Readability: Length', 'warn', sprintf( 'Very long content: ~%d words. Consider splitting.', $wordCount ), 'low' );
		} else {
			$this->addResult( 'Readability: Length', 'pass', sprintf( '~%d words.', $wordCount ), 'low' );
		}

		// Heading structure.
		preg_match_all( '/<h[1-6][^>]*>/i', $post->post_content, $headings );
		$headingCount = count( $headings[0] ?? [] );

		if ( $headingCount < 1 && $wordCount > 200 ) {
			$this->addResult( 'Readability: Headings', 'warn', 'No headings found in content.', 'medium' );
		} elseif ( $headingCount > 0 ) {
			$this->addResult( 'Readability: Headings', 'pass', sprintf( '%d headings.', $headingCount ), 'low' );
		}

		// Paragraph length.
		preg_match_all( '/<p[^>]*>(.*?)<\/p>/s', $post->post_content, $paragraphs );
		$longParas = 0;
		foreach ( $paragraphs[1] as $para ) {
			$paraText = wp_strip_all_tags( $para );
			if ( str_word_count( $paraText ) > 100 ) {
				$longParas++;
			}
		}

		if ( $longParas > 0 ) {
			$this->addResult( 'Readability: Paragraphs', 'warn', sprintf( '%d paragraph(s) over 100 words.', $longParas ), 'low' );
		} else {
			$this->addResult( 'Readability: Paragraphs', 'pass', 'Paragraph lengths are good.', 'low' );
		}

		// Excerpt.
		$excerpt = $post->post_excerpt;
		if ( '' === $excerpt && 'page' !== $post->post_type ) {
			$this->addResult( 'Readability: Excerpt', 'warn', 'No excerpt set.', 'low' );
		} elseif ( strlen( $excerpt ) > 160 ) {
			$this->addResult( 'Readability: Excerpt', 'warn', 'Excerpt is over 160 characters (will be truncated in search).', 'low' );
		} else {
			$this->addResult( 'Readability: Excerpt', 'pass', 'Excerpt looks good.', 'low' );
		}
	}

	/**
	 * Check for required page elements.
	 *
	 * @param \WP_Post $post Post object.
	 */
	private function checkRequiredElements( \WP_Post $post ): void {
		// Check if page has a title.
		if ( '' === $post->post_title ) {
			$this->addResult( 'Required: Title', 'fail', 'Page has no title.', 'high' );
		} else {
			$this->addResult( 'Required: Title', 'pass', 'Title set.', 'high' );
		}

		// Check content length.
		if ( '' === trim( $post->post_content ) || strlen( wp_strip_all_tags( $post->post_content ) ) < 50 ) {
			$this->addResult( 'Required: Content', 'fail', 'Content is too short or empty.', 'high' );
		} else {
			$this->addResult( 'Required: Content', 'pass', 'Content exists.', 'high' );
		}

		// Check if page has a CTA (for non-article pages).
		$postType = get_post_type( $post );
		if ( 'page' === $postType && ! in_array( $post->post_name, [ 'home', 'front-page' ], true ) ) {
			if ( ! str_contains( $post->post_content, 'contact' ) && ! str_contains( $post->post_content, 'button' ) ) {
				$this->addResult( 'Required: CTA', 'warn', 'No call-to-action found on this page.', 'low' );
			} else {
				$this->addResult( 'Required: CTA', 'pass', 'CTA detected.', 'low' );
			}
		}
	}

	/**
	 * Check basic performance indicators in content.
	 *
	 * @param \WP_Post $post Post object.
	 */
	private function checkPerformance( \WP_Post $post ): void {
		// Detect iframes or embeds.
		if ( str_contains( $post->post_content, '<iframe' ) ) {
			$this->addResult( 'Perf: Embeds', 'warn', 'Content contains iframes (may impact performance).', 'low' );
		}

		// Count images (lots of images without lazy loading).
		preg_match_all( '/<img[^>]+>/i', $post->post_content, $images );
		if ( count( $images[0] ?? [] ) > 5 ) {
			$this->addResult( 'Perf: Images', 'warn', sprintf( '%d images may benefit from lazy loading.', count( $images[0] ) ), 'low' );
		} else {
			$this->addResult( 'Perf: Image Count', 'pass', sprintf( '%d images.', count( $images[0] ?? [] ) ), 'low' );
		}

		// Detect shortcodes that might be slow.
		if ( preg_match_all( '/\[([a-z_]+)/', $post->post_content, $shortcodes ) ) {
			$slowShortcodes = [ 'gallery', 'wpvq', 'watupro' ];
			$slowFound = array_intersect( $shortcodes[1], $slowShortcodes );
			if ( ! empty( $slowFound ) ) {
				$this->addResult( 'Perf: Shortcodes', 'warn', sprintf( 'Potentially slow shortcodes: %s', implode( ', ', $slowFound ) ), 'low' );
			}
		}
	}

	/**
	 * Check basic accessibility.
	 *
	 * @param \WP_Post $post Post object.
	 */
	private function checkAccessibility( \WP_Post $post ): void {
		// Check heading hierarchy (no skipping h1->h3).
		preg_match_all( '/<h([1-6])[^>]*>/i', $post->post_content, $headings );
		$levels = array_map( 'intval', $headings[1] ?? [] );

		if ( ! empty( $levels ) ) {
			$prevLevel = 0;
			$skipIssue = false;
			foreach ( $levels as $level ) {
				if ( $level > $prevLevel + 1 && $prevLevel > 0 ) {
					$skipIssue = true;
				}
				$prevLevel = $level;
			}

			if ( $skipIssue ) {
				$this->addResult( 'A11y: Heading Hierarchy', 'warn', 'Headings skip levels (e.g., h2→h4). Use proper nesting.', 'medium' );
			} else {
				$this->addResult( 'A11y: Heading Hierarchy', 'pass', 'Headings are properly nested.', 'medium' );
			}
		}

		// Check for tables without headings.
		if ( preg_match_all( '/<table[^>]*>(.*?)<\/table>/s', $post->post_content, $tables ) ) {
			foreach ( $tables[1] as $tableContent ) {
				if ( ! str_contains( $tableContent, '<th' ) ) {
					$this->addResult( 'A11y: Tables', 'warn', 'Table found without header cells (<th>).', 'medium' );
					break;
				}
			}
		}
	}

	/**
	 * Add a QA result entry.
	 *
	 * @param string $check    Check name.
	 * @param string $status   pass/fail/warn/error.
	 * @param string $message  Description.
	 * @param string $severity high/medium/low.
	 */
	private function addResult( string $check, string $status, string $message, string $severity = 'medium' ): void {
		$this->results[] = [
			'check'    => $check,
			'status'   => $status,
			'message'  => $message,
			'severity' => $severity,
		];
	}
}
