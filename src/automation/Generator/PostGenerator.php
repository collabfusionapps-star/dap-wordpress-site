<?php
/**
 * Post Generator
 *
 * Creates blog posts, custom post type entries, and demo content.
 * Supports category/tag assignment, featured images, custom meta,
 * and batch generation for site seeding.
 *
 * @package AgencyAutomation\Automation\Generator
 * @since   1.0.0
 */

declare(strict_types=1);

namespace AgencyAutomation\Automation\Generator;

/**
 * Generates WordPress posts and custom post type entries.
 */
class PostGenerator implements ContentGeneratorInterface {

	/**
	 * Track created post IDs.
	 *
	 * @var array<int, int>
	 */
	private array $createdPosts = [];

	/**
	 * Generate posts from configuration.
	 *
	 * ## Config parameters:
	 * - post_type: string — Post type to create (default: 'post').
	 * - count: int — Number of posts to generate.
	 * - categories: array<int> — Category IDs to assign.
	 * - tags: array<int> — Tag IDs to assign.
	 * - meta: array<string, mixed> — Meta fields to set.
	 * - author_id: int — Author ID.
	 * - title_prefix: string — Prefix for auto-generated titles.
	 *
	 * Titles are generated deterministically from (title_prefix, index), so
	 * a post already matching a given (title, post_type) is skipped rather
	 * than re-created — safe to call generate() again with the same config
	 * against a site that already has this batch.
	 *
	 * @param array<string, mixed> $config Post generation config.
	 * @return array{success: bool, created: int, skipped: int, errors: array<int, string>, data?: array}
	 */
	public function generate( array $config = [] ): array {
		$postType    = $config['post_type'] ?? 'post';
		$count       = min( (int) ( $config['count'] ?? 10 ), 200 );
		$categories  = $config['categories'] ?? [];
		$tags        = $config['tags'] ?? [];
		$meta        = $config['meta'] ?? [];
		$authorId    = (int) ( $config['author_id'] ?? $this->getDefaultAuthor() );
		$titlePrefix = $config['title_prefix'] ?? '';

		$created   = 0;
		$skipped   = 0;
		$errors    = [];
		$postIds   = [];

		for ( $i = 1; $i <= $count; $i++ ) {
			try {
				$title = $this->generateTitle( $titlePrefix, $i );

				// Titles are deterministic per (prefix, index), so re-running
				// generate() against a site that already has this batch (a
				// resumed/retried deploy, a re-run of `wp ai site-generate`)
				// must skip rather than insert a second copy.
				$existingId = post_exists( $title, '', '', $postType );
				if ( $existingId ) {
					$postIds[] = $existingId;
					$skipped++;
					continue;
				}

				$content = $this->generateContent( $i );

				$postId = wp_insert_post( [
					'post_title'    => $title,
					'post_content'  => $content,
					'post_status'   => 'publish',
					'post_type'     => $postType,
					'post_author'   => $authorId,
					'post_excerpt'  => $this->generateExcerpt( $content ),
					'post_date'     => $this->generateDate( $i ),
					'comment_status' => 'open',
				], true );

				if ( is_wp_error( $postId ) ) {
					$errors[] = sprintf( 'Failed to create post %d: %s', $i, $postId->get_error_message() );
					continue;
				}

				// Assign categories.
				if ( ! empty( $categories ) && 'post' === $postType ) {
					wp_set_post_categories( $postId, $categories );
				}

				// Assign tags.
				if ( ! empty( $tags ) && 'post' === $postType ) {
					wp_set_post_tags( $postId, $tags );
				}

				// Set meta fields.
				foreach ( $meta as $key => $value ) {
					update_post_meta( $postId, $key, $value );
				}

				$postIds[] = $postId;
				$created++;

				// Small delay to avoid overwhelming the DB.
				if ( 0 === $i % 5 ) {
					usleep( 50000 ); // 50ms
				}
			} catch ( \Throwable $e ) {
				$errors[] = sprintf( 'Error creating post %d: %s', $i, $e->getMessage() );
			}
		}

		$this->createdPosts = $postIds;

		return [
			'success' => empty( $errors ),
			'created' => $created,
			'skipped' => $skipped,
			'errors'  => $errors,
			'data'    => [ 'post_ids' => $postIds ],
		];
	}

	/**
	 * Generate a single post with specific content.
	 *
	 * Use this for targeted post creation (e.g., services, portfolio items).
	 *
	 * @param array $postData Full post data including meta.
	 * @return int Post ID or 0.
	 */
	public function createSingle( array $postData ): int {
		$defaults = [
			'post_status' => 'publish',
			'post_type'   => 'post',
			'comment_status' => 'open',
		];

		$data = array_merge( $defaults, $postData );
		$meta = $data['meta'] ?? [];
		unset( $data['meta'] );

		$postId = wp_insert_post( $data, true );

		if ( is_wp_error( $postId ) ) {
			return 0;
		}

		// Set categories and tags.
		if ( ! empty( $data['post_category'] ) ) {
			wp_set_post_categories( $postId, $data['post_category'] );
		}
		if ( ! empty( $data['tags_input'] ) ) {
			wp_set_post_tags( $postId, $data['tags_input'] );
		}

		// Set meta.
		foreach ( $meta as $key => $value ) {
			update_post_meta( $postId, $key, $value );
		}

		// Set featured image if provided.
		if ( ! empty( $postData['featured_image'] ) ) {
			$this->setFeaturedImage( $postId, $postData['featured_image'] );
		}

		$this->createdPosts[] = $postId;
		return $postId;
	}

	/**
	 * Get the list of created post IDs.
	 *
	 * @return array<int, int>
	 */
	public function getCreatedPosts(): array {
		return $this->createdPosts;
	}

	/**
	 * Get the description.
	 *
	 * @return string
	 */
	public function getDescription(): string {
		return 'Generates blog posts, custom post types, and demo content for site seeding.';
	}

	/**
	 * Generate a post title.
	 *
	 * @param string $prefix Title prefix.
	 * @param int    $index  Post number.
	 * @return string
	 */
	private function generateTitle( string $prefix, int $index ): string {
		$titles = [
			'Getting Started with Modern Web Development',
			'How to Optimize Your Workflow for Maximum Productivity',
			'The Ultimate Guide to WordPress Performance',
			'Understanding SEO: A Comprehensive Overview',
			'Top 10 Trends Shaping the Industry in 2026',
			'Why Your Business Needs a Digital Transformation',
			'How to Choose the Right Technology Stack',
			'Best Practices for Secure Web Applications',
			'Leveraging AI to Automate Your Workflow',
			'The Future of Content Management Systems',
			'A Beginner\'s Guide to Cloud Infrastructure',
			'5 Strategies for Effective Team Collaboration',
			'How to Measure and Improve User Experience',
			'Building Scalable Applications: Lessons Learned',
			'Data-Driven Decision Making for Business Growth',
			'Exploring the Latest in WordPress Block Development',
			'Automating Deployment Pipelines: A Practical Guide',
			'The Role of Analytics in Modern Marketing',
			'Security-First Development: A Mindset Shift',
			'How to Create Content That Converts',
		];

		$title = $titles[ ( $index - 1 ) % count( $titles ) ];

		if ( '' !== $prefix ) {
			$title = $prefix . ': ' . $title;
		}

		return $title;
	}

	/**
	 * Generate post content.
	 *
	 * @param int $index Post number for variation.
	 * @return string
	 */
	private function generateContent( int $index ): string {
		$topic  = $this->getRandomTopic();
		$angle  = $this->getRandomAngle();

		return sprintf(
			'<!-- wp:paragraph --><p>%s</p><!-- /wp:paragraph -->' . "\n\n" .
			'<!-- wp:heading --><h2>%s</h2><!-- /wp:heading -->' . "\n\n" .
			'<!-- wp:paragraph --><p>%s</p><!-- /wp:paragraph -->' . "\n\n" .
			'<!-- wp:paragraph --><p>%s</p><!-- /wp:paragraph -->' . "\n\n" .
			'<!-- wp:heading --><h2>%s</h2><!-- /wp:heading -->' . "\n\n" .
			'<!-- wp:paragraph --><p>%s</p><!-- /wp:paragraph -->' . "\n\n" .
			'<!-- wp:paragraph --><p>%s</p><!-- /wp:paragraph -->' . "\n\n" .
			'<!-- wp:heading --><h2>%s</h2><!-- /wp:heading -->' . "\n\n" .
			'<!-- wp:paragraph --><p>%s</p><!-- /wp:paragraph -->' . "\n\n" .
			'<!-- wp:paragraph --><p>%s</p><!-- /wp:paragraph -->',
			sprintf(
				'In today\'s rapidly evolving digital landscape, %s is more important than ever. %s This article explores key strategies and best practices for %s.',
				$topic,
				$angle,
				$topic
			),
			sprintf( 'Why %s Matters', $topic ),
			sprintf(
				'Organizations that prioritize %s are seeing significant improvements in their outcomes. Research shows that companies investing in this area achieve up to a 40%% improvement in key metrics compared to those that don\'t.',
				$topic
			),
			sprintf(
				'One of the biggest challenges teams face when implementing %s is knowing where to start. The key is to begin with a clear strategy and build from there.',
				$topic
			),
			sprintf( 'Key Strategies for Effective %s', $topic ),
			sprintf(
				'The first step in optimizing your approach to %s is understanding your current state. Conduct a thorough assessment to identify gaps and opportunities for improvement.',
				$topic
			),
			sprintf(
				'Next, develop a roadmap that prioritizes quick wins while building toward long-term goals. This balanced approach ensures sustained momentum and stakeholder buy-in.',
			),
			sprintf( 'Measuring Success in %s', $topic ),
			sprintf(
				'Track these key performance indicators to measure the effectiveness of your %s initiatives: engagement metrics, conversion rates, and overall business impact.',
				$topic
			),
			sprintf(
				'By following these strategies and continuously iterating based on data-driven insights, you can build a world-class approach to %s that drives real business results.',
				$topic
			)
		);
	}

	/**
	 * Generate an excerpt from content.
	 *
	 * @param string $content The post content.
	 * @return string
	 */
	private function generateExcerpt( string $content ): string {
		// Strip blocks and tags.
		$text = wp_strip_all_tags( $content );
		$text = preg_replace( '/\s+/', ' ', $text );
		$text = trim( $text );

		if ( strlen( $text ) > 160 ) {
			$text = substr( $text, 0, 157 ) . '...';
		}

		return $text;
	}

	/**
	 * Generate a random date in the past year.
	 *
	 * @param int $index Post index for sequential dates.
	 * @return string
	 */
	private function generateDate( int $index ): string {
		$daysAgo = ( $index - 1 ) * 2 + random_int( 0, 1 );
		return gmdate( 'Y-m-d H:i:s', strtotime( sprintf( '-%d days', $daysAgo ) ) );
	}

	/**
	 * Get a random topic string.
	 *
	 * @return string
	 */
	private function getRandomTopic(): string {
		$topics = [
			'performance optimization', 'digital transformation', 'cloud infrastructure',
			'security hardening', 'content strategy', 'user experience design',
			'data analytics', 'workflow automation', 'team collaboration',
			'software development', 'DevOps practices', 'SEO strategy',
			'AI integration', 'customer engagement', 'brand development',
		];
		return $topics[ array_rand( $topics ) ];
	}

	/**
	 * Get a random angle/opening.
	 *
	 * @return string
	 */
	private function getRandomAngle(): string {
		$angles = [
			'It\'s becoming a critical differentiator for businesses of all sizes.',
			'Forward-thinking organizations are already seeing the benefits.',
			'The landscape has shifted dramatically in recent years.',
			'New technologies are making it more accessible than ever.',
			'The data supporting its importance continues to grow.',
		];
		return $angles[ array_rand( $angles ) ];
	}

	/**
	 * Get the default author ID.
	 *
	 * @return int
	 */
	private function getDefaultAuthor(): int {
		$admin = get_users( [ 'role' => 'administrator', 'number' => 1 ] );
		return ! empty( $admin ) ? (int) $admin[0]->ID : 1;
	}

	/**
	 * Set featured image from URL.
	 *
	 * Public so callers outside this class (e.g. the site-generation task
	 * handlers in bootstrap.php) can attach a featured image to posts they
	 * create directly via wp_insert_post() rather than createSingle().
	 *
	 * Downloads via download_url()/media_handle_sideload() rather than the
	 * simpler media_sideload_image(), because that helper rejects any URL
	 * whose path doesn't end in a recognized image extension — which rules
	 * out most real-world CDN URLs (Unsplash, etc.) that carry sizing
	 * params in the query string instead, e.g. `photo-123?w=800&q=80`.
	 *
	 * @param int    $postId  The post ID.
	 * @param string $url     The image URL.
	 * @param string $altText Optional alt text for the sideloaded attachment.
	 */
	public function setFeaturedImage( int $postId, string $url, string $altText = '' ): void {
		if ( ! function_exists( 'media_handle_sideload' ) ) {
			require_once ABSPATH . 'wp-admin/includes/media.php';
			require_once ABSPATH . 'wp-admin/includes/file.php';
			require_once ABSPATH . 'wp-admin/includes/image.php';
		}

		$tmpFile = download_url( $url );
		if ( is_wp_error( $tmpFile ) ) {
			return;
		}

		$path              = (string) ( wp_parse_url( $url, PHP_URL_PATH ) ?? '' );
		$basename          = sanitize_file_name( wp_basename( $path ) ?: 'image' );
		$allowedExtensions = [ 'jpg', 'jpeg', 'png', 'gif', 'webp' ];
		$hasValidExtension = (bool) preg_match( '/\.(' . implode( '|', $allowedExtensions ) . ')$/i', $basename );

		$fileArray = [
			'name'     => $hasValidExtension ? $basename : $basename . '.jpg',
			'tmp_name' => $tmpFile,
		];

		$attachmentId = media_handle_sideload( $fileArray, $postId );
		if ( is_wp_error( $attachmentId ) ) {
			@unlink( $tmpFile );
			return;
		}

		set_post_thumbnail( $postId, (int) $attachmentId );
		if ( '' !== $altText ) {
			update_post_meta( (int) $attachmentId, '_wp_attachment_image_alt', $altText );
		}
	}
}
