<?php
/**
 * Page Generator
 *
 * Creates WordPress pages, sets templates, assigns featured images,
 * sets parent/child relationships, and applies custom meta fields
 * as defined by a site blueprint.
 *
 * @package AgencyAutomation\Automation\Generator
 * @since   1.0.0
 */

declare(strict_types=1);

namespace AgencyAutomation\Automation\Generator;

/**
 * Generates WordPress pages from blueprint definitions.
 */
class PageGenerator implements ContentGeneratorInterface {

	/**
	 * Content templates for placeholder keys.
	 *
	 * Maps placeholder keys (e.g., 'welcome-hero', 'about-company')
	 * to default content. Used when no AI content provider is configured.
	 *
	 * @var array<string, string>
	 */
	private array $contentTemplates;

	/**
	 * Track created page IDs keyed by slug.
	 *
	 * @var array<string, int>
	 */
	private array $createdPages = [];

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->contentTemplates = $this->loadContentTemplates();
	}

	/**
	 * Generate pages from configuration.
	 *
	 * ## Config parameters:
	 * - pages: array — Array of page definitions (from blueprint).
	 * - overwrite: bool — Whether to overwrite existing pages with same slug.
	 *
	 * @param array<string, mixed> $config Page generation config.
	 * @return array{success: bool, created: int, errors: array<int, string>, data?: array}
	 */
	public function generate( array $config = [] ): array {
		$pages     = $config['pages'] ?? [];
		$overwrite = $config['overwrite'] ?? false;

		if ( empty( $pages ) ) {
			return [
				'success' => true,
				'created' => 0,
				'errors'  => [],
			];
		}

		$created = 0;
		$errors  = [];

		// First pass: create all pages.
		$pageIds = [];
		foreach ( $pages as $page ) {
			$slug = sanitize_title( $page['slug'] ?? '' );
			if ( '' === $slug ) {
				$errors[] = 'Page definition missing slug.';
				continue;
			}

			try {
				$pageId = $this->createPage( $page, $overwrite );
				if ( $pageId > 0 ) {
					$created++;
					$pageIds[ $slug ] = $pageId;
				} else {
					$errors[] = sprintf( 'Failed to create page "%s".', $page['title'] ?? $slug );
				}
			} catch ( \Throwable $e ) {
				$errors[] = sprintf( 'Error creating page "%s": %s', $page['title'] ?? $slug, $e->getMessage() );
			}
		}

		$this->createdPages = $pageIds;

		// Second pass: set parent relationships.
		foreach ( $pages as $page ) {
			$slug   = sanitize_title( $page['slug'] ?? '' );
			$parent = $page['parent'] ?? '';

			if ( '' !== $parent && isset( $pageIds[ $slug ], $pageIds[ $parent ] ) ) {
				wp_update_post( [
					'ID'          => $pageIds[ $slug ],
					'post_parent' => $pageIds[ $parent ],
				] );
			}
		}

		return [
			'success' => empty( $errors ),
			'created' => $created,
			'errors'  => $errors,
			'data'    => [ 'page_ids' => $pageIds ],
		];
	}

	/**
	 * Get the description.
	 *
	 * @return string
	 */
	public function getDescription(): string {
		return 'Creates WordPress pages with templates, featured images, and meta fields.';
	}

	/**
	 * Get the map of slug => page ID from the last generation run.
	 *
	 * @return array<string, int>
	 */
	public function getCreatedPages(): array {
		return $this->createdPages;
	}

	/**
	 * Create a single page.
	 *
	 * @param array  $page      Page definition array.
	 * @param bool   $overwrite Whether to overwrite existing page.
	 * @return int Page ID on success, 0 on failure.
	 */
	private function createPage( array $page, bool $overwrite ): int {
		$slug = sanitize_title( $page['slug'] );

		// Check if page already exists.
		$existingId = $this->getPageBySlug( $slug );
		if ( $existingId > 0 ) {
			if ( ! $overwrite ) {
				return $existingId; // Already exists, skip.
			}
			// Delete existing page for recreation.
			wp_delete_post( $existingId, true );
		}

		$title   = $page['title'] ?? ucfirst( str_replace( [ '-', '_' ], ' ', $slug ) );
		$content = $this->resolveContent( $page['content'] ?? '' );

		$pageId = wp_insert_post( [
			'post_title'    => $title,
			'post_name'     => $slug,
			'post_content'  => $content,
			'post_status'   => 'publish',
			'post_type'     => 'page',
			'menu_order'    => (int) ( $page['menu_order'] ?? 0 ),
			'comment_status' => 'closed',
			'ping_status'    => 'closed',
		], true );

		if ( is_wp_error( $pageId ) ) {
			return 0;
		}

		// Set template.
		if ( ! empty( $page['template'] ) && 'default' !== $page['template'] ) {
			$templateFile = $this->resolveTemplateFile( $page['template'] );
			if ( $templateFile ) {
				update_post_meta( $pageId, '_wp_page_template', $templateFile );
			}
		}

		// Set meta fields.
		if ( ! empty( $page['meta'] ) && is_array( $page['meta'] ) ) {
			foreach ( $page['meta'] as $metaKey => $metaValue ) {
				update_post_meta( $pageId, $metaKey, $metaValue );
			}
		}

		// Set featured image.
		if ( ! empty( $page['featured'] ) ) {
			$this->setFeaturedImage( $pageId, $page['featured'], $page['title'] ?? $title );
		}

		return $pageId;
	}

	/**
	 * Resolve content from a template key or return as-is.
	 *
	 * @param string $content Content string or template key.
	 * @return string
	 */
	private function resolveContent( string $content ): string {
		// If it's a known placeholder key, return template content.
		if ( isset( $this->contentTemplates[ $content ] ) ) {
			return $this->contentTemplates[ $content ];
		}

		// If it starts with a placeholder prefix like 'welcome-', it might be a missing template.
		if ( ! str_contains( $content, '[' ) && ! str_contains( $content, '<' ) && ! str_contains( $content, "\n" ) ) {
			// Check if it looks like a shortcode (contains brackets).
			if ( ! str_contains( $content, '[' ) ) {
				// Could be a placeholder. Return expanded version.
				return $this->expandPlaceholder( $content );
			}
		}

		return $content;
	}

	/**
	 * Expand a placeholder into readable content.
	 *
	 * @param string $placeholder The placeholder key.
	 * @return string
	 */
	private function expandPlaceholder( string $placeholder ): string {
		$map = [
			'welcome-hero' => '<!-- wp:heading {"level":1,"align":"wide"} --><h1 class="wp-block-heading alignwide">Welcome</h1><!-- /wp:heading -->'
				. '<!-- wp:paragraph --><p>We are thrilled to have you here. Explore our site to learn more about what we offer.</p><!-- /wp:paragraph -->',
			'about-company' => '<!-- wp:heading --><h2>About Us</h2><!-- /wp:heading -->'
				. '<!-- wp:paragraph --><p>We are a team of dedicated professionals committed to delivering exceptional results for our clients. Our mission is to provide innovative solutions that drive growth and success.</p><!-- /wp:paragraph -->'
				. '<!-- wp:paragraph --><p>Founded in 2020, we have grown from a small startup to a trusted partner for businesses worldwide. Our team brings together expertise from diverse backgrounds, united by a shared passion for excellence.</p><!-- /wp:paragraph -->',
			'about-author' => '<!-- wp:heading --><h2>About the Author</h2><!-- /wp:heading -->'
				. '<!-- wp:paragraph --><p>Welcome to my corner of the internet. I write about topics I\'m passionate about, sharing insights and knowledge gained from years of experience.</p><!-- /wp:paragraph -->',
			'about-membership' => '<!-- wp:heading --><h2>About Our Community</h2><!-- /wp:heading -->'
				. '<!-- wp:paragraph --><p>Our membership community brings together professionals who are committed to growth and continuous learning. Join us to access exclusive resources, connect with peers, and accelerate your journey.</p><!-- /wp:paragraph -->',
			'services-overview' => '<!-- wp:heading --><h2>Our Services</h2><!-- /wp:heading -->'
				. '<!-- wp:paragraph --><p>We offer a comprehensive range of services designed to help your business succeed. From strategy to execution, our team delivers results that matter.</p><!-- /wp:paragraph -->',
			'corporate-hero' => '<!-- wp:cover {"overlayColor":"primary","align":"full"} --><div class="wp-block-cover alignfull"><span class="wp-block-cover__background has-primary-background-color"></div><!-- /wp:cover -->',
			'membership-hero' => '<!-- wp:cover {"overlayColor":"primary","align":"full"} --><div class="wp-block-cover alignfull"><span class="wp-block-cover__background has-primary-background-color"></div><!-- /wp:cover -->',
			'landing-hero' => '<!-- wp:cover {"overlayColor":"primary","align":"full"} --><div class="wp-block-cover alignfull"><span class="wp-block-cover__background has-primary-background-color"></div><!-- /wp:cover -->',
			'portfolio-grid' => '<!-- wp:heading --><h2>Our Work</h2><!-- /wp:heading -->'
				. '<!-- wp:paragraph --><p>Browse our portfolio of completed projects. Each project represents our commitment to quality and innovation.</p><!-- /wp:paragraph -->',
			'team-members' => '<!-- wp:heading --><h2>Meet the Team</h2><!-- /wp:heading -->'
				. '<!-- wp:paragraph --><p>Our team is our greatest asset. Get to know the people behind our success.</p><!-- /wp:paragraph -->',
			'testimonial-cards' => '<!-- wp:heading --><h2>What Our Clients Say</h2><!-- /wp:heading -->'
				. '<!-- wp:paragraph --><p>Don\'t just take our word for it — hear from our clients.</p><!-- /wp:paragraph -->',
			'careers-content' => '<!-- wp:heading --><h2>Join Our Team</h2><!-- /wp:heading -->'
				. '<!-- wp:paragraph --><p>We\'re always looking for talented individuals to join our growing team. Check our open positions and apply today.</p><!-- /wp:paragraph -->',
			'blog-archive' => '<!-- wp:paragraph --><p>Stay up to date with our latest news, insights, and updates.</p><!-- /wp:paragraph -->',
			'category-listing' => '<!-- wp:paragraph --><p>Browse content by category to find exactly what you\'re looking for.</p><!-- /wp:paragraph -->',
			'newsletter-signup' => '<!-- wp:heading --><h2>Subscribe to Our Newsletter</h2><!-- /wp:heading -->'
				. '<!-- wp:paragraph --><p>Get the latest updates delivered straight to your inbox.</p><!-- /wp:paragraph -->',
			'advertise-info' => '<!-- wp:heading --><h2>Advertise With Us</h2><!-- /wp:heading -->'
				. '<!-- wp:paragraph --><p>Reach our engaged audience through targeted advertising opportunities.</p><!-- /wp:paragraph -->',
			'pricing-table' => '<!-- wp:heading --><h2>Choose Your Plan</h2><!-- /wp:heading -->'
				. '<!-- wp:paragraph --><p>Select the membership plan that\'s right for you. Upgrade or cancel at any time.</p><!-- /wp:paragraph -->',
			'members-content-library' => '<!-- wp:heading --><h2>Content Library</h2><!-- /wp:heading -->'
				. '<!-- wp:paragraph --><p>Access our full library of premium content. New resources added regularly.</p><!-- /wp:paragraph -->',
			'faq-content' => '<!-- wp:heading --><h2>Frequently Asked Questions</h2><!-- /wp:heading -->'
				. '<!-- wp:paragraph --><p>Find answers to common questions below. Can\'t find what you\'re looking for? <a href="/contact">Contact us</a>.</p><!-- /wp:paragraph -->',
			'terms-content' => '<!-- wp:heading --><h2>Terms & Conditions</h2><!-- /wp:heading -->'
				. '<!-- wp:paragraph --><p>These terms and conditions govern your use of this website. By using this site, you accept these terms in full.</p><!-- /wp:paragraph -->',
			'privacy-content' => '<!-- wp:heading --><h2>Privacy Policy</h2><!-- /wp:heading -->'
				. '<!-- wp:paragraph --><p>This privacy policy outlines how we collect, use, and protect your personal information.</p><!-- /wp:paragraph -->',
			'contact-form' => '<!-- wp:heading --><h2>Get in Touch</h2><!-- /wp:heading -->'
				. '<!-- wp:paragraph --><p>Have a question or project in mind? We\'d love to hear from you. Fill out the form below and we\'ll get back to you within 24 hours.</p><!-- /wp:paragraph -->'
				. '<!-- wp:shortcode -->[contact-form-7 id="1" title="Contact form"]<!-- /wp:shortcode -->',
			'shipping-policy' => '<!-- wp:heading --><h2>Shipping & Returns</h2><!-- /wp:heading -->'
				. '<!-- wp:paragraph --><p>We aim to process and ship all orders within 1-2 business days. Returns are accepted within 30 days of delivery.</p><!-- /wp:paragraph -->',
			'thank-you-message' => '<!-- wp:heading --><h2>Thank You!</h2><!-- /wp:heading -->'
				. '<!-- wp:paragraph --><p>Your submission has been received. We\'ll be in touch shortly.</p><!-- /wp:paragraph -->',
		];

		return $map[ $placeholder ] ?? sprintf(
			'<!-- wp:paragraph --><p>Welcome to %s. This content is being generated.</p><!-- /wp:paragraph -->',
			ucfirst( str_replace( [ '-', '_' ], ' ', $placeholder ) )
		);
	}

	/**
	 * Resolve a template key to a file path.
	 *
	 * @param string $template Template key.
	 * @return string|null
	 */
	private function resolveTemplateFile( string $template ): ?string {
		$templates = [
			'front-page'     => 'template-front.php',
			'template-front'  => 'template-front.php',
			'template-blog-home' => 'template-blog-home.php',
			'template-contact'    => 'template-contact.php',
			'template-landing'    => 'template-landing.php',
		];
		return $templates[ $template ] ?? null;
	}

	/**
	 * Set a featured image for a page.
	 *
	 * @param int    $postId  The post ID.
	 * @param string $imageUrl The image URL.
	 * @param string $altText Alt text for the image.
	 */
	private function setFeaturedImage( int $postId, string $imageUrl, string $altText ): void {
		// Check if URL is a placeholder pattern.
		if ( str_contains( $imageUrl, 'placehold.co' ) || str_contains( $imageUrl, 'via.placeholder.com' ) ) {
			return; // Skip placeholder images.
		}

		// Download and attach the image.
		$attachmentId = $this->downloadAndAttachImage( $imageUrl, $postId, $altText );
		if ( $attachmentId > 0 ) {
			set_post_thumbnail( $postId, $attachmentId );
		}
	}

	/**
	 * Download an image and attach it to a post.
	 *
	 * @param string $url     The image URL.
	 * @param int    $postId  The post ID to attach to.
	 * @param string $altText Alt text.
	 * @return int Attachment ID or 0.
	 */
	private function downloadAndAttachImage( string $url, int $postId, string $altText ): int {
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$attachmentId = media_sideload_image( $url, $postId, $altText, 'id' );

		if ( is_wp_error( $attachmentId ) ) {
			return 0;
		}

		return (int) $attachmentId;
	}

	/**
	 * Get a page ID by its slug.
	 *
	 * @param string $slug The page slug.
	 * @return int Page ID or 0.
	 */
	private function getPageBySlug( string $slug ): int {
		$page = get_page_by_path( $slug, OBJECT, 'page' );
		return $page ? $page->ID : 0;
	}

	/**
	 * Load content templates.
	 *
	 * @return array<string, string>
	 */
	private function loadContentTemplates(): array {
		// Load from a config file if available.
		$configFile = dirname( __DIR__, 3 ) . '/config/content-templates.php';
		if ( file_exists( $configFile ) ) {
			$templates = require $configFile;
			if ( is_array( $templates ) ) {
				return $templates;
			}
		}
		return [];
	}
}
