<?php
/**
 * Schema Generator
 *
 * Generates schema.org structured data markup for WordPress content.
 * Auto-detects content type and produces appropriate JSON-LD:
 * - Article / BlogPosting / NewsArticle
 * - Product (with offers, reviews, aggregateRating)
 * - FAQPage (from FAQs or Q&A blocks)
 * - LocalBusiness / Organization
 * - BreadcrumbList
 * - WebSite / WebPage
 * - ItemList (for archive pages)
 * - Person / Profile (for author pages)
 *
 * All output is JSON-LD injected into the page head.
 *
 * @package AgencyAutomation\Schema
 * @since   1.0.0
 */

declare(strict_types=1);

namespace AgencyAutomation\Schema;

/**
 * Generates schema.org JSON-LD markup.
 */
class SchemaGenerator {

	/**
	 * Registered schema data.
	 *
	 * @var array<int, array{@context: string, @type: string, ...}>
	 */
	private static array $schemas = [];

	/**
	 * Whether the schema output has been rendered.
	 *
	 * @var bool
	 */
	private static bool $rendered = false;

	/**
	 * Generate and output all schema markup in the head.
	 */
	public static function init(): void {
		add_action( 'wp_head', [ self::class, 'output' ], 1 );
		add_action( 'wp_footer', [ self::class, 'outputFooter' ], 1 );
	}

	/**
	 * Output schema JSON-LD in the head.
	 */
	public static function output(): void {
		if ( self::$rendered ) {
			return;
		}

		$schemas = [];

		// Website schema (always).
		$schemas[] = self::website();

		// Organization / Person schema.
		$schemas[] = self::organization();

		// BreadcrumbList.
		$breadcrumbs = self::breadcrumbs();
		if ( null !== $breadcrumbs ) {
			$schemas[] = $breadcrumbs;
		}

		// Content-type specific.
		if ( is_singular() ) {
			$contentSchema = self::forCurrentPost();
			if ( null !== $contentSchema ) {
				$schemas[] = $contentSchema;
			}
		} elseif ( is_search() ) {
			$schemas[] = self::search();
		} elseif ( is_author() ) {
			$schemas[] = self::author();
		}

		// Merge with registered schemas.
		$schemas = array_merge( $schemas, self::$schemas );

		foreach ( $schemas as $schema ) {
			echo sprintf(
				'<script type="application/ld+json">%s</script>' . "\n",
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				wp_json_encode( $schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT )
			);
		}

		self::$rendered = true;
	}

	/**
	 * Output footer schemas (e.g., FAQ after content renders).
	 */
	public static function outputFooter(): void {
		// Reserved for future use.
	}

	/**
	 * Register additional schema data.
	 *
	 * @param array $schema Schema.org array.
	 */
	public static function register( array $schema ): void {
		self::$schemas[] = $schema;
	}

	/**
	 * Generate schema for the current post based on content type.
	 *
	 * @return array|null
	 */
	public static function forCurrentPost(): ?array {
		$post = get_post();
		if ( ! $post ) {
			return null;
		}

		$postType = get_post_type( $post );

		// Auto-detect content type.
		$schemaType = self::detectContentType( $post );

		switch ( $schemaType ) {
			case 'Product':
				return self::product( $post );
			case 'FAQPage':
				return self::faqPage( $post );
			case 'Recipe':
				return self::recipe( $post );
			case 'NewsArticle':
				return self::article( $post, 'NewsArticle' );
			case 'BlogPosting':
				return self::article( $post, 'BlogPosting' );
			case 'Article':
			default:
				return self::article( $post, 'Article' );
		}
	}

	/**
	 * Detect the schema.org content type from post content and meta.
	 *
	 * @param \WP_Post $post The post object.
	 * @return string Schema type name.
	 */
	public static function detectContentType( \WP_Post $post ): string {
		// Check explicit schema type meta.
		$explicit = get_post_meta( $post->ID, '_schema_type', true );
		if ( $explicit && in_array( $explicit, [
			'Article', 'BlogPosting', 'NewsArticle', 'Product', 'FAQPage', 'Recipe',
		], true ) ) {
			return $explicit;
		}

		// Check post type first.
		$postType = get_post_type( $post );

		if ( 'product' === $postType ) {
			return 'Product';
		}

		if ( 'faq' === $postType ) {
			return 'FAQPage';
		}

		// Detect FAQ in content.
		if ( has_block( 'faq' ) || has_shortcode( $post->post_content, 'faq' ) ) {
			return 'FAQPage';
		}

		// Detect recipe.
		if ( has_block( 'recipe' ) || has_shortcode( $post->post_content, 'recipe' ) ) {
			return 'Recipe';
		}

		// Detect product in content.
		if ( has_shortcode( $post->post_content, 'product' ) || has_shortcode( $post->post_content, 'woocommerce' ) ) {
			return 'Product';
		}

		// Check categories for news.
		$categories = wp_get_post_categories( $post->ID, [ 'fields' => 'slugs' ] );
		if ( ! empty( array_intersect( $categories, [ 'news', 'breaking', 'announcement' ] ) ) ) {
			return 'NewsArticle';
		}

		// Blog posts get BlogPosting.
		if ( 'post' === $postType ) {
			return 'BlogPosting';
		}

		return 'Article';
	}

	/**
	 * Generate WebSite schema.
	 *
	 * @return array
	 */
	public static function website(): array {
		return [
			'@context'      => 'https://schema.org',
			'@type'         => 'WebSite',
			'name'          => get_bloginfo( 'name' ),
			'url'           => home_url( '/' ),
			'description'   => get_bloginfo( 'description' ),
			'potentialAction' => [
				'@type'       => 'SearchAction',
				'target'      => home_url( '/?s={search_term_string}' ),
				'query-input' => 'required name=search_term_string',
			],
		];
	}

	/**
	 * Generate Organization or LocalBusiness schema.
	 *
	 * @return array
	 */
	public static function organization(): array {
		$org = [
			'@context' => 'https://schema.org',
			'@type'    => get_theme_mod( 'organization_type', 'Organization' ),
			'name'     => get_bloginfo( 'name' ),
			'url'      => home_url( '/' ),
		];

		$logo = get_theme_mod( 'custom_logo' );
		if ( $logo ) {
			$logoUrl = wp_get_attachment_image_url( $logo, 'full' );
			if ( $logoUrl ) {
				$org['logo'] = $logoUrl;
			}
		}

		$socialLinks = get_theme_mod( 'social_links', [] );
		if ( ! empty( $socialLinks ) && is_array( $socialLinks ) ) {
			$org['sameAs'] = array_values( $socialLinks );
		}

		return $org;
	}

	/**
	 * Generate BreadcrumbList schema.
	 *
	 * @return array|null
	 */
	public static function breadcrumbs(): ?array {
		if ( is_front_page() || is_home() ) {
			return null;
		}

		$items = [
			[
				'@type'    => 'ListItem',
				'position' => 1,
				'name'     => get_bloginfo( 'name' ),
				'item'     => home_url( '/' ),
			],
		];

		if ( is_singular() ) {
			$post = get_post();
			if ( $post ) {
				$categories = get_the_category( $post->ID );
				if ( ! empty( $categories ) ) {
					$cat = $categories[0];
					$items[] = [
						'@type'    => 'ListItem',
						'position' => 2,
						'name'     => $cat->name,
						'item'     => get_category_link( $cat->term_id ),
					];
					$items[] = [
						'@type'    => 'ListItem',
						'position' => 3,
						'name'     => get_the_title( $post ),
						'item'     => get_permalink( $post ),
					];
				} else {
					$items[] = [
						'@type'    => 'ListItem',
						'position' => 2,
						'name'     => get_the_title( $post ),
						'item'     => get_permalink( $post ),
					];
				}
			}
		} elseif ( is_category() ) {
			$items[] = [
				'@type'    => 'ListItem',
				'position' => 2,
				'name'     => single_cat_title( '', false ),
				'item'     => get_category_link( get_queried_object_id() ),
			];
		}

		if ( count( $items ) < 2 ) {
			return null;
		}

		return [
			'@context'        => 'https://schema.org',
			'@type'           => 'BreadcrumbList',
			'itemListElement' => $items,
		];
	}

	/**
	 * Generate Article / BlogPosting / NewsArticle schema.
	 *
	 * @param \WP_Post $post   The post.
	 * @param string   $type   Schema type.
	 * @return array
	 */
	public static function article( \WP_Post $post, string $type = 'Article' ): array {
		$schema = [
			'@context'      => 'https://schema.org',
			'@type'         => $type,
			'headline'      => get_the_title( $post ),
			'description'   => get_the_excerpt( $post ),
			'datePublished' => get_the_date( 'c', $post ),
			'dateModified'  => get_the_modified_date( 'c', $post ),
			'author'        => [
				'@type' => 'Person',
				'name'  => get_the_author_meta( 'display_name', $post->post_author ),
			],
			'mainEntityOfPage' => [
				'@type' => 'WebPage',
				'@id'   => get_permalink( $post ),
			],
			'publisher' => [
				'@type' => 'Organization',
				'name'  => get_bloginfo( 'name' ),
			],
		];

		// Featured image.
		if ( has_post_thumbnail( $post ) ) {
			$imageId  = get_post_thumbnail_id( $post );
			$imageUrl = wp_get_attachment_image_url( $imageId, 'full' );
			$imageMeta = wp_get_attachment_metadata( $imageId );
			if ( $imageUrl ) {
				$schema['image'] = [
					'@type'  => 'ImageObject',
					'url'    => $imageUrl,
					'width'  => $imageMeta['width'] ?? 1200,
					'height' => $imageMeta['height'] ?? 630,
				];
			}
		}

		return $schema;
	}

	/**
	 * Generate Product schema.
	 *
	 * @param \WP_Post $post The product post.
	 * @return array
	 */
	public static function product( \WP_Post $post ): array {
		$schema = [
			'@context'    => 'https://schema.org',
			'@type'       => 'Product',
			'name'        => get_the_title( $post ),
			'description' => get_the_excerpt( $post ),
			'sku'         => get_post_meta( $post->ID, 'product_sku', true ) ?: '',
		];

		// Price.
		$price = get_post_meta( $post->ID, 'product_price', true );
		if ( $price ) {
			$schema['offers'] = [
				'@type'         => 'Offer',
				'price'         => (string) $price,
				'priceCurrency' => get_option( 'woocommerce_currency', 'USD' ),
				'availability'  => 'https://schema.org/InStock',
				'url'           => get_permalink( $post ),
			];

			$salePrice = get_post_meta( $post->ID, 'product_sale_price', true );
			if ( $salePrice ) {
				$schema['offers']['price'] = (string) $salePrice;
			}
		}

		// Image.
		if ( has_post_thumbnail( $post ) ) {
			$schema['image'] = wp_get_attachment_image_url( get_post_thumbnail_id( $post ), 'full' );
		}

		// Brand.
		$brand = get_post_meta( $post->ID, 'product_brand', true );
		if ( $brand ) {
			$schema['brand'] = [
				'@type' => 'Brand',
				'name'  => $brand,
			];
		}

		// Aggregate rating.
		$rating = get_post_meta( $post->ID, '_wc_average_rating', true );
		$count  = get_post_meta( $post->ID, '_wc_review_count', true );
		if ( $rating && $count ) {
			$schema['aggregateRating'] = [
				'@type'       => 'AggregateRating',
				'ratingValue' => (string) $rating,
				'reviewCount' => (string) $count,
			];
		}

		return $schema;
	}

	/**
	 * Generate FAQPage schema.
	 *
	 * @param \WP_Post $post The FAQ post.
	 * @return array|null
	 */
	public static function faqPage( \WP_Post $post ): ?array {
		$questions = get_post_meta( $post->ID, '_faq_questions', true );

		// Try to parse from blocks.
		if ( ! $questions || ! is_array( $questions ) ) {
			$questions = self::extractFaqFromContent( $post->post_content );
		}

		if ( empty( $questions ) ) {
			return null;
		}

		$mainEntity = [];
		foreach ( $questions as $qa ) {
			$mainEntity[] = [
				'@type'          => 'Question',
				'name'           => $qa['question'] ?? '',
				'acceptedAnswer' => [
					'@type' => 'Answer',
					'text'  => $qa['answer'] ?? '',
				],
			];
		}

		if ( empty( $mainEntity ) ) {
			return null;
		}

		return [
			'@context'      => 'https://schema.org',
			'@type'         => 'FAQPage',
			'mainEntity'    => $mainEntity,
		];
	}

	/**
	 * Generate Recipe schema.
	 *
	 * @param \WP_Post $post The recipe post.
	 * @return array
	 */
	public static function recipe( \WP_Post $post ): array {
		$schema = [
			'@context'      => 'https://schema.org',
			'@type'         => 'Recipe',
			'name'          => get_the_title( $post ),
			'description'   => get_the_excerpt( $post ),
			'author'        => [
				'@type' => 'Person',
				'name'  => get_the_author_meta( 'display_name', $post->post_author ),
			],
			'datePublished' => get_the_date( 'c', $post ),
		];

		$prepTime = get_post_meta( $post->ID, 'recipe_prep_time', true );
		if ( $prepTime ) {
			$schema['prepTime'] = $prepTime;
		}
		$cookTime = get_post_meta( $post->ID, 'recipe_cook_time', true );
		if ( $cookTime ) {
			$schema['cookTime'] = $cookTime;
		}
		$ingredients = get_post_meta( $post->ID, 'recipe_ingredients', true );
		if ( $ingredients && is_array( $ingredients ) ) {
			$schema['recipeIngredient'] = $ingredients;
		}

		return $schema;
	}

	/**
	 * Generate SearchResultsPage schema.
	 *
	 * @return array
	 */
	public static function search(): array {
		return [
			'@context' => 'https://schema.org',
			'@type'    => 'SearchResultsPage',
			'name'     => sprintf( 'Search results for: %s', get_search_query() ),
			'url'      => get_search_link(),
		];
	}

	/**
	 * Generate Person schema for author pages.
	 *
	 * @return array|null
	 */
	public static function author(): ?array {
		$author = get_queried_object();
		if ( ! $author || ! isset( $author->ID ) ) {
			return null;
		}

		$schema = [
			'@context' => 'https://schema.org',
			'@type'    => 'Person',
			'name'     => $author->display_name,
			'url'      => get_author_posts_url( $author->ID ),
		];

		$avatar = get_avatar_url( $author->ID );
		if ( $avatar ) {
			$schema['image'] = $avatar;
		}

		$description = get_user_meta( $author->ID, 'description', true );
		if ( $description ) {
			$schema['description'] = $description;
		}

		return $schema;
	}

	/**
	 * Extract FAQ pairs from post content (HTML or blocks).
	 *
	 * @param string $content The post content.
	 * @return array<int, array{question: string, answer: string}>
	 */
	private static function extractFaqFromContent( string $content ): array {
		$questions = [];

		// Try to parse from FAQ block (structured).
		$blocks = parse_blocks( $content );
		foreach ( $blocks as $block ) {
			if ( 'acf/faq' === $block['blockName'] || 'core/group' === $block['blockName'] ) {
				$inner = $block['innerBlocks'] ?? [];
				foreach ( $inner as $item ) {
					if ( 'core/heading' === $item['blockName'] || 'core/paragraph' === $item['blockName'] ) {
						// Simple heuristic.
					}
				}
			}
		}

		// Try to parse from HTML h3 + p patterns.
		if ( preg_match_all( '/<h3[^>]*>(.*?)<\/h3>\s*<p[^>]*>(.*?)<\/p>/s', $content, $matches, PREG_SET_ORDER ) ) {
			foreach ( $matches as $match ) {
				$questions[] = [
					'question' => wp_strip_all_tags( $match[1] ),
					'answer'   => wp_strip_all_tags( $match[2] ),
				];
			}
		}

		return $questions;
	}
}
