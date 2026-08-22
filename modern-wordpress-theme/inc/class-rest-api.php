<?php
/**
 * REST API Class
 *
 * Extends the WordPress REST API with custom endpoints for:
 *   - Projects (with filters and pagination)
 *   - Testimonials (random selection)
 *   - Contact form submissions
 *   - Site statistics
 *
 * @package ModernTheme
 * @since   1.0.0
 */

declare(strict_types=1);

namespace ModernTheme;

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * REST API extensions.
 */
class REST_API {

	/**
	 * Instance (singleton).
	 *
	 * @var self|null
	 */
	private static ?self $instance = null;

	/**
	 * Get singleton instance.
	 */
	public static function get_instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		$this->hooks();
	}

	/**
	 * Register hooks.
	 */
	private function hooks(): void {
		add_action( 'rest_api_init', [ $this, 'register_routes' ] );
	}

	/**
	 * Register custom REST API routes.
	 */
	public function register_routes(): void {
		// GET /wp-json/modern-theme/v1/projects — paginated, filterable.
		register_rest_route(
			'modern-theme/v1',
			'/projects',
			[
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => [ $this, 'get_projects' ],
				'permission_callback' => '__return_true',
				'args'                => $this->get_projects_args(),
			]
		);

		// GET /wp-json/modern-theme/v1/projects/<id> — single project.
		register_rest_route(
			'modern-theme/v1',
			'/projects/(?P<id>\d+)',
			[
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => [ $this, 'get_single_project' ],
				'permission_callback' => '__return_true',
				'args'                => [
					'id' => [
						'required'          => true,
						'validate_callback' => function ( $param ) {
							return is_numeric( $param );
						},
						'sanitize_callback' => 'absint',
					],
				],
			]
		);

		// GET /wp-json/modern-theme/v1/testimonials/random — random testimonial(s).
		register_rest_route(
			'modern-theme/v1',
			'/testimonials/random',
			[
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => [ $this, 'get_random_testimonials' ],
				'permission_callback' => '__return_true',
				'args'                => [
					'count' => [
						'default'           => 1,
						'sanitize_callback' => 'absint',
					],
				],
			]
		);

		// POST /wp-json/modern-theme/v1/contact — submit a contact form.
		register_rest_route(
			'modern-theme/v1',
			'/contact',
			[
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'submit_contact' ],
				'permission_callback' => [ $this, 'check_contact_permission' ],
				'args'                => $this->get_contact_args(),
			]
		);

		// GET /wp-json/modern-theme/v1/stats — site statistics.
		register_rest_route(
			'modern-theme/v1',
			'/stats',
			[
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => [ $this, 'get_stats' ],
				'permission_callback' => '__return_true',
			]
		);
	}

	/**
	 * Get the args schema for the /projects endpoint.
	 *
	 * @return array
	 */
	private function get_projects_args(): array {
		return [
			'per_page' => [
				'default'           => 10,
				'sanitize_callback' => 'absint',
				'validate_callback' => function ( $value ) {
					return $value > 0 && $value <= 100;
				},
			],
			'page'     => [
				'default'           => 1,
				'sanitize_callback' => 'absint',
			],
			'type'     => [
				'sanitize_callback' => 'sanitize_text_field',
			],
			'tag'      => [
				'sanitize_callback' => 'sanitize_text_field',
			],
			'search'   => [
				'sanitize_callback' => 'sanitize_text_field',
			],
		];
	}

	/**
	 * Get the args schema for the /contact endpoint.
	 *
	 * @return array
	 */
	private function get_contact_args(): array {
		return [
			'name'    => [
				'required'          => true,
				'sanitize_callback' => 'sanitize_text_field',
			],
			'email'   => [
				'required'          => true,
				'sanitize_callback' => 'sanitize_email',
				'validate_callback' => function ( $value ) {
					return is_email( $value );
				},
			],
			'subject' => [
				'required'          => false,
				'sanitize_callback' => 'sanitize_text_field',
			],
			'message' => [
				'required'          => true,
				'sanitize_callback' => 'sanitize_textarea_field',
			],
			'_wpnonce' => [
				'required'          => true,
				'sanitize_callback' => 'sanitize_text_field',
			],
		];
	}

	/**
	 * GET /projects — return paginated list of projects.
	 *
	 * @param \WP_REST_Request $request The request object.
	 * @return \WP_REST_Response
	 */
	public function get_projects( \WP_REST_Request $request ): \WP_REST_Response {
		$args = [
			'post_type'      => 'project',
			'posts_per_page' => $request->get_param( 'per_page' ),
			'paged'          => $request->get_param( 'page' ),
			'post_status'    => 'publish',
			's'              => $request->get_param( 'search' ),
		];

		$type = $request->get_param( 'type' );
		if ( ! empty( $type ) ) {
			$args['tax_query'] = [ // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
				[
					'taxonomy' => 'project_type',
					'field'    => 'slug',
					'terms'    => $type,
				],
			];
		}

		$tag = $request->get_param( 'tag' );
		if ( ! empty( $tag ) ) {
			$tag_query = [
				'taxonomy' => 'project_tag',
				'field'    => 'slug',
				'terms'    => $tag,
			];

			if ( isset( $args['tax_query'] ) ) {
				$args['tax_query']['relation'] = 'AND'; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
				$args['tax_query'][]           = $tag_query;
			} else {
				$args['tax_query'] = [ $tag_query ]; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
			}
		}

		$query    = new \WP_Query( $args );
		$projects = [];

		foreach ( $query->posts as $post ) {
			$projects[] = $this->format_project( $post );
		}

		return new \WP_REST_Response(
			[
				'projects'   => $projects,
				'total'      => $query->found_posts,
				'total_pages' => $query->max_num_pages,
				'page'       => (int) $request->get_param( 'page' ),
			]
		);
	}

	/**
	 * GET /projects/<id> — return a single project.
	 *
	 * @param \WP_REST_Request $request The request object.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function get_single_project( \WP_REST_Request $request ) {
		$post = get_post( $request->get_param( 'id' ) );

		if ( ! $post || 'project' !== $post->post_type || 'publish' !== $post->post_status ) {
			return new \WP_Error(
				'project_not_found',
				__( 'Project not found.', 'modern-theme' ),
				[ 'status' => 404 ]
			);
		}

		return new \WP_REST_Response( $this->format_project( $post ) );
	}

	/**
	 * GET /testimonials/random — return random testimonial(s).
	 *
	 * @param \WP_REST_Request $request The request object.
	 * @return \WP_REST_Response
	 */
	public function get_random_testimonials( \WP_REST_Request $request ): \WP_REST_Response {
		$count = min( absint( $request->get_param( 'count' ) ), 10 );

		$query = new \WP_Query(
			[
				'post_type'      => 'testimonial',
				'posts_per_page' => $count,
				'post_status'    => 'publish',
				'orderby'        => 'rand',
			]
		);

		$testimonials = [];

		foreach ( $query->posts as $post ) {
			$testimonials[] = [
				'id'      => $post->ID,
				'name'    => get_the_title( $post ),
				'content' => get_the_content( null, false, $post ),
				'rating'  => get_post_meta( $post->ID, 'rating', true ) ?: 5,
				'company' => get_post_meta( $post->ID, 'company', true ),
				'avatar'  => get_the_post_thumbnail_url( $post->ID, 'thumbnail' ),
			];
		}

		return new \WP_REST_Response( [ 'testimonials' => $testimonials ] );
	}

	/**
	 * Permission callback for the /contact endpoint.
	 *
	 * Verifies the WP nonce to prevent CSRF.
	 *
	 * @param \WP_REST_Request $request The request object.
	 * @return bool|\WP_Error
	 */
	public function check_contact_permission( \WP_REST_Request $request ) {
		$nonce = $request->get_param( '_wpnonce' );
		if ( ! wp_verify_nonce( $nonce, 'wp_rest' ) ) {
			return new \WP_Error(
				'rest_forbidden',
				__( 'Invalid security token.', 'modern-theme' ),
				[ 'status' => 403 ]
			);
		}
		return true;
	}

	/**
	 * POST /contact — handle contact form submission.
	 *
	 * @param \WP_REST_Request $request The request object.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function submit_contact( \WP_REST_Request $request ) {
		// Rate limiting: max 3 submissions per IP per 15 minutes.
		$ip       = $request->get_header( 'X-Forwarded-For' ) ?? $_SERVER['REMOTE_ADDR'] ?? 'unknown';
		$ip       = preg_replace( '/[^0-9a-fA-F:., ]/', '', substr( (string) $ip, 0, 45 ) );
		$rate_key = 'mtheme_contact_' . md5( $ip );
		$attempts = (int) get_transient( $rate_key );
		if ( $attempts >= 3 ) {
			return new \WP_Error(
				'rate_limit',
				__( 'Too many submissions. Please try again later.', 'modern-theme' ),
				[ 'status' => 429 ]
			);
		}
		set_transient( $rate_key, $attempts + 1, 15 * MINUTE_IN_SECONDS );

		$name    = $request->get_param( 'name' );
		$email   = $request->get_param( 'email' );
		$subject = $request->get_param( 'subject' ) ?: sprintf(
			/* translators: %s: Sender name */
			__( 'Contact form submission from %s', 'modern-theme' ),
			$name
		);
		$message = $request->get_param( 'message' );

		$full_message = sprintf(
			"Name: %s\nEmail: %s\n\nMessage:\n%s",
			$name,
			$email,
			$message
		);

		// Sanitize sender name and email for the Reply-To header — strip line breaks to prevent header injection.
		$safe_name  = sanitize_text_field( $name );
		$safe_email = sanitize_email( $email );
		$reply_to   = "{$safe_name} <{$safe_email}>";

		$sent = wp_mail(
			get_option( 'admin_email' ),
			sanitize_text_field( $subject ),
			$full_message,
			[
				"Reply-To: {$reply_to}",
				'Content-Type: text/plain; charset=UTF-8',
			]
		);

		if ( ! $sent ) {
			return new \WP_Error(
				'mail_failed',
				__( 'Failed to send message. Please try again later.', 'modern-theme' ),
				[ 'status' => 500 ]
			);
		}

		return new \WP_REST_Response(
			[
				'message' => __( 'Thank you! Your message has been sent.', 'modern-theme' ),
			],
			201
		);
	}

	/**
	 * GET /stats — return basic site statistics.
	 *
	 * @return \WP_REST_Response
	 */
	public function get_stats(): \WP_REST_Response {
		$stats = [
			'posts'       => (int) wp_count_posts( 'post' )->publish,
			'pages'       => (int) wp_count_posts( 'page' )->publish,
			'projects'    => (int) wp_count_posts( 'project' )->publish,
			'testimonials' => (int) wp_count_posts( 'testimonial' )->publish,
			'team_members' => (int) wp_count_posts( 'team_member' )->publish,
			'categories'  => (int) wp_count_terms( [ 'taxonomy' => 'category', 'hide_empty' => false ] ),
			'tags'        => (int) wp_count_terms( [ 'taxonomy' => 'post_tag', 'hide_empty' => false ] ),
		];

		return new \WP_REST_Response( $stats );
	}

	/**
	 * Format a project post into a structured array.
	 *
	 * @param \WP_Post $post The project post object.
	 * @return array Formatted project data.
	 */
	private function format_project( \WP_Post $post ): array {
		$types = wp_get_post_terms( $post->ID, 'project_type', [ 'fields' => 'all' ] );
		$tags  = wp_get_post_terms( $post->ID, 'project_tag', [ 'fields' => 'all' ] );

		return [
			'id'             => $post->ID,
			'title'          => get_the_title( $post ),
			'slug'           => $post->post_name,
			'excerpt'        => get_the_excerpt( $post ),
			'content'        => apply_filters( 'the_content', get_post_field( 'post_content', $post ) ),
			'featured_image' => get_the_post_thumbnail_url( $post->ID, 'full' ),
			'featured_image_thumb' => get_the_post_thumbnail_url( $post->ID, 'card-md' ),
			'url'            => get_permalink( $post ),
			'date'           => get_the_date( 'c', $post ),
			'modified'       => get_the_modified_date( 'c', $post ),
			'types'          => $this->format_terms( $types ),
			'tags'           => $this->format_terms( $tags ),
			'meta'           => [
				'client' => get_post_meta( $post->ID, 'client_name', true ),
				'url'    => get_post_meta( $post->ID, 'project_url', true ),
			],
		];
	}

	/**
	 * Format term objects into a simple array.
	 *
	 * @param \WP_Term[] $terms Array of term objects.
	 * @return array Formatted terms.
	 */
	private function format_terms( array $terms ): array {
		return array_map(
			function ( \WP_Term $term ): array {
				return [
					'id'   => $term->term_id,
					'name' => $term->name,
					'slug' => $term->slug,
				];
			},
			$terms
		);
	}
}
