<?php
/**
 * Internal Link Builder
 *
 * Automatically analyzes content for keywords and adds contextual internal
 * links to relevant pages. Tracks link effectiveness and updates links
 * when content changes. Uses TF-IDF-like keyword analysis to find the
 * best anchor text and target pages.
 *
 * @package AgencyAutomation\Schema\InternalLinks
 * @since   1.0.0
 */

declare(strict_types=1);

namespace AgencyAutomation\Schema\InternalLinks;

/**
 * Builds and manages contextual internal links.
 */
class LinkBuilder {

	/**
	 * Option key for stored link map.
	 *
	 * @var string
	 */
	private static string $linksOptionKey = 'ai_internal_links_map';

	/**
	 * Maximum links per post.
	 *
	 * @var int
	 */
	private static int $maxLinksPerPost = 5;

	/**
	 * Minimum content length to analyze (chars).
	 *
	 * @var int
	 */
	private static int $minContentLength = 300;

	/**
	 * Handle post save — rebuild links for this and related content.
	 *
	 * @param int     $post_id Post ID.
	 * @param \WP_Post $post   Post object.
	 * @param bool     $update Whether this is an existing post being updated.
	 */
	public static function onPostSave( int $post_id, \WP_Post $post, bool $update ): void {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}

		if ( 'publish' !== $post->post_status ) {
			return;
		}

		if ( strlen( $post->post_content ) < self::$minContentLength ) {
			return;
		}

		// Extract keywords from this post.
		$keywords = self::extractKeywords( $post );

		// Find related content for linking.
		$relatedPages = self::findRelatedContent( $post, $keywords );

		// Build links into the current post.
		self::buildLinksIntoPost( $post, $relatedPages, $keywords );

		// Update links in other posts that reference this post's topics.
		self::updateLinksToPost( $post, $keywords );
	}

	/**
	 * Extract relevant keywords from post content.
	 *
	 * Uses TF (term frequency) scoring with stop-word removal to find
	 * the most significant terms and phrases.
	 *
	 * @param \WP_Post $post The post.
	 * @return array<int, array{term: string, score: float, count: int}>
	 */
	public static function extractKeywords( \WP_Post $post ): array {
		$content = $post->post_title . ' ' . $post->post_title . ' ' . $post->post_content;
		$content = strtolower( wp_strip_all_tags( $content ) );

		// Remove punctuation and extra whitespace.
		$content = preg_replace( '/[^\w\s-]/u', ' ', $content );
		$content = preg_replace( '/\s+/', ' ', $content );

		$words = explode( ' ', $content );
		$words = array_filter( $words, function ( string $word ): bool {
			// Skip stop words and short terms.
			if ( strlen( $word ) < 4 ) {
				return false;
			}
			return ! in_array( $word, self::getStopWords(), true );
		} );

		// Count frequencies.
		$frequencies = array_count_values( $words );
		$total       = array_sum( $frequencies );

		if ( 0 === $total ) {
			return [];
		}

		// Score and sort.
		$keywords = [];
		foreach ( $frequencies as $term => $count ) {
			$score = $count / $total;
			// Extract multi-word phrases (bigrams).
			$keywords[] = [
				'term'  => $term,
				'score' => $score,
				'count' => $count,
			];
		}

		usort( $keywords, function ( array $a, array $b ): int {
			return $b['score'] <=> $a['score'];
		});

		// Return top N keywords.
		return array_slice( $keywords, 0, 20 );
	}

	/**
	 * Find related content based on keyword matching.
	 *
	 * @param \WP_Post $post     The current post.
	 * @param array    $keywords Extracted keywords.
	 * @return array<int, array{id: int, title: string, url: string, score: float, keywords: array}>
	 */
	public static function findRelatedContent( \WP_Post $post, array $keywords = [] ): array {
		if ( empty( $keywords ) ) {
			$keywords = self::extractKeywords( $post );
		}

		$keywordTerms = array_column( $keywords, 'term' );

		// Query for related content by keyword matching in titles.
		$related   = [];
		$searched  = [];

		foreach ( $keywordTerms as $term ) {
			if ( strlen( $term ) < 4 || in_array( $term, $searched, true ) ) {
				continue;
			}
			$searched[] = $term;

			$query = new \WP_Query( [
				's'              => $term,
				'post_type'      => get_post_types( [ 'public' => true ] ),
				'post_status'    => 'publish',
				'posts_per_page' => 3,
				'post__not_in'   => [ $post->ID ],
				'exclude'        => [ $post->ID ],
			] );

			if ( $query->have_posts() ) {
				foreach ( $query->posts as $relatedPost ) {
					$key = $relatedPost->ID;
					if ( ! isset( $related[ $key ] ) ) {
						$related[ $key ] = [
							'id'       => $relatedPost->ID,
							'title'    => get_the_title( $relatedPost ),
							'url'      => get_permalink( $relatedPost ),
							'score'    => 0,
							'keywords' => [],
						];
					}
					$related[ $key ]['score'] += 1.0;
					$related[ $key ]['keywords'][] = $term;
				}
			}
			wp_reset_postdata();
		}

		// Sort by relevance score.
		usort( $related, function ( array $a, array $b ): int {
			return $b['score'] <=> $a['score'];
		});

		return array_slice( $related, 0, 10 );
	}

	/**
	 * Build contextual links INTO a post from related pages.
	 *
	 * @param \WP_Post $post        The post to link from.
	 * @param array    $relatedPages Related pages to link to.
	 * @param array    $keywords    Extracted keywords.
	 */
	public static function buildLinksIntoPost( \WP_Post $post, array $relatedPages, array $keywords = [] ): void {
		if ( empty( $relatedPages ) ) {
			return;
		}

		$content    = $post->post_content;
		$linksAdded = 0;
		$linkMap    = self::getLinkMap();

		foreach ( $relatedPages as $related ) {
			if ( $linksAdded >= self::$maxLinksPerPost ) {
				break;
			}

			if ( self::alreadyLinksTo( $content, $related['url'] ) ) {
				continue;
			}

			$updated = self::insertFirstLinkForKeywords(
				$content,
				$related['url'],
				$post->ID,
				$related['id'],
				$related['keywords']
			);

			if ( null === $updated ) {
				continue;
			}

			$content = $updated;
			$linksAdded++;

			self::recordLink( $post->ID, $related['id'], $related['title'], $related['url'] );
		}

		if ( $linksAdded > 0 ) {
			self::updatePostContent( $post->ID, $content );
		}
	}

	/**
	 * Update links pointing TO this post from other content.
	 *
	 * @param \WP_Post $post     The post that was saved.
	 * @param array    $keywords Keywords for this post.
	 */
	public static function updateLinksToPost( \WP_Post $post, array $keywords = [] ): void {
		if ( empty( $keywords ) ) {
			$keywords = self::extractKeywords( $post );
		}

		$keywordTerms = array_column( array_slice( $keywords, 0, 5 ), 'term' );

		foreach ( $keywordTerms as $term ) {
			if ( strlen( $term ) < 4 ) {
				continue;
			}

			$query = new \WP_Query( [
				's'              => $term,
				'post_type'      => get_post_types( [ 'public' => true ] ),
				'post_status'    => 'publish',
				'posts_per_page' => 5,
				'post__not_in'   => [ $post->ID ],
			] );

			if ( $query->have_posts() ) {
				foreach ( $query->posts as $sourcePost ) {
					if ( self::alreadyLinksTo( $sourcePost->post_content, get_permalink( $post ) ) ) {
						continue;
					}

					$updated = self::insertFirstLinkForKeywords(
						$sourcePost->post_content,
						get_permalink( $post ),
						$sourcePost->ID,
						$post->ID,
						[ $term ]
					);

					if ( null !== $updated ) {
						self::updatePostContent( $sourcePost->ID, $updated );
						self::recordLink( $sourcePost->ID, $post->ID, $term, get_permalink( $post ) );
					}
				}
			}
			wp_reset_postdata();
		}
	}

	/**
	 * Get the total internal link count for a post.
	 *
	 * @param int $post_id Post ID.
	 * @return int
	 */
	public static function getLinkCount( int $post_id ): int {
		$linkMap = self::getLinkMap();
		return count( $linkMap[ $post_id ] ?? [] );
	}

	/**
	 * Get all internal links for a post.
	 *
	 * @param int $post_id Post ID.
	 * @return array
	 */
	public static function getLinksFor( int $post_id ): array {
		$linkMap = self::getLinkMap();
		return $linkMap[ $post_id ] ?? [];
	}

	/**
	 * Analyze the internal link structure of the entire site.
	 *
	 * @return array{total_links: int, linked_posts: int, orphan_posts: int, top_pages: array}
	 */
	public static function analyzeLinkStructure(): array {
		$linkMap  = self::getLinkMap();
		$incoming = [];

		// Count incoming links.
		foreach ( $linkMap as $sourceId => $links ) {
			foreach ( $links as $link ) {
				$targetId = $link['target_id'] ?? 0;
				if ( ! isset( $incoming[ $targetId ] ) ) {
					$incoming[ $targetId ] = 0;
				}
				$incoming[ $targetId ]++;
			}
		}

		// Find orphan posts (published posts with no incoming internal links).
		$orphanQuery = new \WP_Query( [
			'post_type'      => get_post_types( [ 'public' => true ] ),
			'post_status'    => 'publish',
			'posts_per_page' => 500,
			'fields'         => 'ids',
		] );

		$orphanCount = 0;
		if ( $orphanQuery->have_posts() ) {
			foreach ( $orphanQuery->posts as $pid ) {
				if ( ! isset( $incoming[ $pid ] ) && ! self::isFrontPage( $pid ) ) {
					$orphanCount++;
				}
			}
		}
		wp_reset_postdata();

		// Top linked pages.
		arsort( $incoming );
		$topPages = [];
		$count    = 0;
		foreach ( $incoming as $pid => $cnt ) {
			if ( $count >= 10 ) {
				break;
			}
			$title = get_the_title( $pid );
			if ( $title ) {
				$topPages[] = [ 'id' => $pid, 'title' => $title, 'incoming_links' => $cnt ];
				$count++;
			}
		}

		$totalLinks = 0;
		foreach ( $linkMap as $links ) {
			$totalLinks += count( $links );
		}

		return [
			'total_links'   => $totalLinks,
			'linked_posts'  => count( $linkMap ),
			'orphan_posts'  => $orphanCount,
			'top_pages'     => $topPages,
		];
	}

	/**
	 * Insert the first anchor link for a set of keywords into HTML content
	 * using DOM-safe text-node manipulation — avoids the tag-corrupting
	 * raw offset approach of replaceFirstOccurrence().
	 *
	 * @param string $content     Raw HTML content to modify.
	 * @param string $url         Target URL for the link.
	 * @param int    $sourceId    Source post ID (for data attributes).
	 * @param int    $targetId    Target post ID (for data attributes).
	 * @param array  $keywords    Keywords to look for (string terms, not the full keyword arrays).
	 * @return string|null Updated HTML, or null if no insertion was made.
	 */
	private static function insertFirstLinkForKeywords( string $content, string $url, int $sourceId, int $targetId, array $keywords ): ?string {
		if ( '' === $content || empty( $keywords ) ) {
			return null;
		}

		$dom = new \DOMDocument();
		libxml_use_internal_errors( true );
		$wrapped = '<html><body>' . $content . '</body></html>';
		$dom->loadHTML( '<?xml encoding="UTF-8">' . $wrapped, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD );
		libxml_clear_errors();

		$xpath  = new \DOMXPath( $dom );
		$result = null;

		$keywordTerms = array_map( function ( $kw ) {
			return is_array( $kw ) ? ( $kw['term'] ?? '' ) : (string) $kw;
		}, $keywords );
		$keywordTerms = array_filter( $keywordTerms, function ( string $t ): bool {
			return strlen( $t ) >= 4;
		} );
		usort( $keywordTerms, function ( string $a, string $b ): int {
			return strlen( $b ) <=> strlen( $a );
		} );

		if ( empty( $keywordTerms ) ) {
			return null;
		}

		$textNodes = [];
		foreach ( $xpath->query( '//text()' ) as $textNode ) {
			if ( null !== $result ) {
				break;
			}
			$parent = $textNode->parentNode;
			if ( null === $parent ) {
				continue;
			}
			// Skip text nodes already inside an <a> tag.
			$ancestor = $parent;
			$insideA  = false;
			while ( null !== $ancestor && $ancestor !== $dom->documentElement ) {
				if ( isset( $ancestor->tagName ) && 'a' === strtolower( $ancestor->tagName ) ) {
					$insideA = true;
					break;
				}
				$ancestor = $ancestor->parentNode;
			}
			if ( $insideA ) {
				continue;
			}

			$text     = $textNode->wholeText;
			$textLower = mb_strtolower( $text );

			foreach ( $keywordTerms as $term ) {
				$termLower = mb_strtolower( $term );
				$pos       = mb_strpos( $textLower, $termLower );
				if ( false !== $pos ) {
					$actualKeyword = mb_substr( $text, $pos, mb_strlen( $term ) );

					$before   = mb_substr( $text, 0, $pos );
					$after    = mb_substr( $text, $pos + mb_strlen( $term ) );

					$linkEl   = $dom->createElement( 'a', htmlspecialchars( $actualKeyword, ENT_QUOTES, 'UTF-8' ) );
					$linkEl->setAttribute( 'href', $url );
					$linkEl->setAttribute( 'class', 'ai-internal-link' );
					$linkEl->setAttribute( 'data-link-source', (string) $sourceId );
					$linkEl->setAttribute( 'data-link-target', (string) $targetId );

					$fragment = $dom->createDocumentFragment();
					if ( '' !== $before ) {
						$fragment->appendChild( $dom->createTextNode( $before ) );
					}
					$fragment->appendChild( $linkEl );
					if ( '' !== $after ) {
						$fragment->appendChild( $dom->createTextNode( $after ) );
					}

					$textNode->parentNode->replaceChild( $fragment, $textNode );
					$result = self::extractBodyContent( $dom );
					break;
				}
			}
		}

		return $result;
	}

	/**
	 * Extract just the body content from a DOMDocument used for HTML manipulation.
	 *
	 * @param \DOMDocument $dom The document.
	 * @return string
	 */
	private static function extractBodyContent( \DOMDocument $dom ): string {
		$body = $dom->getElementsByTagName( 'body' )->item( 0 );
		if ( null === $body ) {
			return '';
		}
		$html = $dom->saveHTML( $body );
		return preg_replace( '#^<body[^>]*>|</body>$#i', '', $html );
	}

	/**
	 * Check if content already links to a given URL.
	 *
	 * @param string $content The content.
	 * @param string $url     The URL to check.
	 * @return bool
	 */
	private static function alreadyLinksTo( string $content, string $url ): bool {
		$url = esc_url( $url );
		return str_contains( $content, sprintf( 'href="%s"', $url ) )
			|| str_contains( $content, sprintf( "href='%s'", $url ) );
	}



	/**
	 * Update post content in database.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $content New content.
	 */
	private static function updatePostContent( int $post_id, string $content ): void {
		global $wpdb;

		$wpdb->update(
			$wpdb->posts,
			[ 'post_content' => $content ],
			[ 'ID' => $post_id ],
			[ '%s' ],
			[ '%d' ]
		);

		// Clean post cache.
		clean_post_cache( $post_id );
	}

	/**
	 * Record a link in the link map.
	 *
	 * @param int    $sourceId  Source post ID.
	 * @param int    $targetId  Target post ID.
	 * @param string $anchorText Anchor text.
	 * @param string $url        The URL.
	 */
	private static function recordLink( int $sourceId, int $targetId, string $anchorText, string $url ): void {
		$linkMap = self::getLinkMap();

		if ( ! isset( $linkMap[ $sourceId ] ) ) {
			$linkMap[ $sourceId ] = [];
		}

		// Don't record duplicate links.
		foreach ( $linkMap[ $sourceId ] as $existing ) {
			if ( $existing['target_id'] === $targetId ) {
				return;
			}
		}

		$linkMap[ $sourceId ][] = [
			'target_id'   => $targetId,
			'anchor_text' => $anchorText,
			'url'         => $url,
			'added'       => current_time( 'mysql' ),
			'clicks'      => 0,
		];

		update_option( self::$linksOptionKey, $linkMap, false );
	}

	/**
	 * Get the internal link map.
	 *
	 * @return array
	 */
	private static function getLinkMap(): array {
		$linkMap = get_option( self::$linksOptionKey, [] );
		return is_array( $linkMap ) ? $linkMap : [];
	}

	/**
	 * Check if a post ID is the front page.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	private static function isFrontPage( int $post_id ): bool {
		return (int) get_option( 'page_on_front' ) === $post_id;
	}

	/**
	 * Get stop words for keyword extraction.
	 *
	 * @return array<int, string>
	 */
	private static function getStopWords(): array {
		return [
			'the', 'and', 'this', 'that', 'with', 'from', 'your', 'have', 'are',
			'was', 'for', 'but', 'not', 'you', 'all', 'can', 'has', 'its', 'our',
			'about', 'than', 'them', 'they', 'been', 'more', 'will', 'would',
			'there', 'their', 'what', 'when', 'where', 'which', 'while', 'who',
			'also', 'into', 'just', 'like', 'make', 'over', 'some', 'such',
			'than', 'then', 'very', 'were', 'after', 'before', 'between',
			'could', 'every', 'first', 'other', 'should', 'through', 'under',
			'because', 'these', 'those', 'without', 'being', 'doing', 'having',
			'might', 'must', 'shall', 'since', 'until', 'above', 'below',
			'here', 'there', 'only', 'same', 'still', 'too', 'well', 'even',
			'back', 'any', 'down', 'each', 'get', 'got', 'how', 'may', 'much',
			'new', 'now', 'one', 'own', 'see', 'way', 'use', 'used', 'using',
			'go', 'going', 'know', 'made', 'make', 'take', 'think',
		];
	}
}
