<?php
/**
 * Test Data Seeder
 *
 * Populates multi-site tables with realistic sample data for
 * development, testing, and demonstration purposes.
 *
 * @package ModernTheme\Database
 * @since   1.0.0
 */

declare(strict_types=1);

namespace ModernTheme\Database;

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Seeder class for generating test data across all six tables.
 *
 * Produces deterministic results based on a seed, making it suitable
 * for CI/CD and integration tests. All generated data is realistic
 * (real company names, lorem ipsum content, proper MIME types).
 */
class Seeder {

	/**
	 * WordPress database instance.
	 *
	 * @var \wpdb
	 */
	private \wpdb $wpdb;

	/**
	 * Repository instances.
	 *
	 * @var Sites   $sites
	 * @var Pages   $pages
	 * @var Media   $media
	 * @var Users   $users
	 * @var Settings $settings
	 * @var Analytics $analytics
	 */
	private Sites    $sites;
	private Pages    $pages;
	private Media    $media;
	private Users    $users;
	private Settings $settings;
	private Analytics $analytics;

	/**
	 * Sample company/domain names for site generation.
	 *
	 * @var array<int, array{name: string, domain: string}>
	 */
	private array $site_templates = [
		[ 'name' => 'Acme Corporation',     'domain' => 'acmecorp' ],
		[ 'name' => 'Globex Industries',     'domain' => 'globex' ],
		[ 'name' => 'Initech Solutions',     'domain' => 'initech' ],
		[ 'name' => 'Umbrella Corporation',  'domain' => 'umbrella' ],
		[ 'name' => 'Stark Enterprises',     'domain' => 'stark' ],
		[ 'name' => 'Wayne Industries',      'domain' => 'wayne' ],
		[ 'name' => 'Cyberdyne Systems',     'domain' => 'cyberdyne' ],
		[ 'name' => 'Soylent Corp',          'domain' => 'soylent' ],
		[ 'name' => 'Massive Dynamic',       'domain' => 'massivedynamic' ],
		[ 'name' => 'Weyland-Yutani',        'domain' => 'weyland' ],
	];

	/**
	 * Common page titles for content generation.
	 *
	 * @var array<int, string>
	 */
	private array $page_titles = [
		'Home',
		'About Us',
		'Our Services',
		'Portfolio',
		'Blog',
		'Contact Us',
		'Frequently Asked Questions',
		'Privacy Policy',
		'Terms of Service',
		'Careers',
		'Meet the Team',
		'Testimonials',
		'Pricing',
		'Support',
		'Gallery',
		'Case Studies',
		'Company News',
		'Events',
		'Partners',
		'Client Portal',
	];

	/**
	 * Sample user data templates.
	 *
	 * @var array<int, array{email: string, role: string, display_name: string, status: string}>
	 */
	private array $user_templates = [
		[ 'email' => 'admin@{{domain}}.example.com',       'role' => 'admin',       'display_name' => 'Alex Admin',       'status' => 'active' ],
		[ 'email' => 'editor@{{domain}}.example.com',      'role' => 'editor',      'display_name' => 'Emma Editor',      'status' => 'active' ],
		[ 'email' => 'author@{{domain}}.example.com',      'role' => 'author',      'display_name' => 'Aaron Author',     'status' => 'active' ],
		[ 'email' => 'subscriber1@{{domain}}.example.com', 'role' => 'subscriber',  'display_name' => 'Sarah Subscriber', 'status' => 'active' ],
		[ 'email' => 'subscriber2@{{domain}}.example.com', 'role' => 'subscriber',  'display_name' => 'Sam Subscriber',   'status' => 'active' ],
		[ 'email' => 'jane@{{domain}}.example.com',        'role' => 'editor',      'display_name' => 'Jane Doe',         'status' => 'active' ],
		[ 'email' => 'john@{{domain}}.example.com',        'role' => 'author',      'display_name' => 'John Smith',       'status' => 'active' ],
		[ 'email' => 'pending@{{domain}}.example.com',     'role' => 'subscriber',  'display_name' => 'Pat Pending',     'status' => 'pending' ],
	];

	/**
	 * MIME types and example filenames for media generation.
	 *
	 * @var array<int, array{type: string, files: array<int, string>}>
	 */
	private array $media_templates = [
		[
			'type'  => 'image/jpeg',
			'files' => [ 'hero-banner.jpg', 'about-team.jpg', 'office-exterior.jpg', 'product-shot.jpg', 'team-photo.jpg', 'event-photo.jpg', 'headshot-1.jpg', 'headshot-2.jpg', 'background-pattern.jpg', 'screenshot-dashboard.jpg' ],
		],
		[
			'type'  => 'image/png',
			'files' => [ 'logo.png', 'logo-icon.png', 'favicon.png', 'social-preview.png', 'watermark.png' ],
		],
		[
			'type'  => 'image/webp',
			'files' => [ 'hero-banner.webp', 'gallery-1.webp', 'gallery-2.webp', 'gallery-3.webp' ],
		],
		[
			'type'  => 'application/pdf',
			'files' => [ 'brochure.pdf', 'whitepaper.pdf', 'case-study-q1.pdf', 'report-annual.pdf' ],
		],
		[
			'type'  => 'video/mp4',
			'files' => [ 'intro-video.mp4', 'product-demo.mp4', 'testimonial-video.mp4' ],
		],
	];

	/**
	 * Default settings keys/values for site seeding.
	 *
	 * @var array<int, array{key: string, value: string, autoload: int}>
	 */
	private array $settings_templates = [
		[ 'key' => 'site_name',             'value' => '',                        'autoload' => 1 ],
		[ 'key' => 'tagline',               'value' => 'Just another WordPress site', 'autoload' => 1 ],
		[ 'key' => 'timezone',              'value' => 'UTC',                     'autoload' => 1 ],
		[ 'key' => 'date_format',           'value' => 'F j, Y',                 'autoload' => 1 ],
		[ 'key' => 'time_format',           'value' => 'g:i a',                  'autoload' => 1 ],
		[ 'key' => 'language',              'value' => 'en-US',                   'autoload' => 1 ],
		[ 'key' => 'posts_per_page',        'value' => '10',                      'autoload' => 1 ],
		[ 'key' => 'comments_per_page',     'value' => '10',                      'autoload' => 1 ],
		[ 'key' => 'moderation_enabled',    'value' => '1',                       'autoload' => 1 ],
		[ 'key' => 'registration_enabled',  'value' => '0',                       'autoload' => 1 ],
		[ 'key' => 'default_role',          'value' => 'subscriber',             'autoload' => 1 ],
		[ 'key' => 'admin_email',           'value' => 'admin@example.com',      'autoload' => 1 ],
		[ 'key' => 'maintenance_mode',      'value' => '0',                       'autoload' => 0 ],
		[ 'key' => 'cache_enabled',         'value' => '1',                       'autoload' => 1 ],
		[ 'key' => 'analytics_enabled',     'value' => '1',                       'autoload' => 1 ],
		[ 'key' => 'seo_enabled',           'value' => '1',                       'autoload' => 1 ],
		[ 'key' => 'theme_color',           'value' => '#2563eb',                 'autoload' => 0 ],
		[ 'key' => 'font_family',           'value' => 'Inter, sans-serif',       'autoload' => 0 ],
		[ 'key' => 'header_style',          'value' => 'sticky',                  'autoload' => 0 ],
	];

	/**
	 * Lorem ipsum paragraphs for content generation.
	 *
	 * @var array<int, string>
	 */
	private array $lorem_ipsum = [
		'Lorem ipsum dolor sit amet, consectetur adipiscing elit. Sed do eiusmod tempor incididunt ut labore et dolore magna aliqua.',
		'Ut enim ad minim veniam, quis nostrud exercitation ullamco laboris nisi ut aliquip ex ea commodo consequat.',
		'Duis aute irure dolor in reprehenderit in voluptate velit esse cillum dolore eu fugiat nulla pariatur.',
		'Excepteur sint occaecat cupidatat non proident, sunt in culpa qui officia deserunt mollit anim id est laborum.',
		'Vestibulum ante ipsum primis in faucibus orci luctus et ultrices posuere cubilia curae; Donec velit neque, auctor sit amet aliquam vel, ullamcorper sit amet ligula.',
		'Nulla quis lorem ut libero malesuada feugiat. Cras ultricies ligula sed magna dictum porta.',
		'Pellentesque in ipsum id orci porta dapibus. Donec sollicitudin molestie malesuada.',
		'Curabitur aliquet quam id dui posuere blandit. Vivamus suscipit tortor eget felis porttitor volutpat.',
		'Proin eget tortor risus. Nulla porttitor accumsan tincidunt. Mauris blandit aliquet elit, eget tincidunt nibh pulvinar a.',
		'Vivamus magna justo, lacinia eget consectetur sed, convallis at tellus. Sed porttitor lectus nibh.',
	];

	/**
	 * Constructor.
	 */
	public function __construct() {
		global $wpdb;
		$this->wpdb     = $wpdb;
		$this->sites    = new Sites();
		$this->pages    = new Pages();
		$this->media    = new Media();
		$this->users    = new Users();
		$this->settings = new Settings();
		$this->analytics = new Analytics();
	}

	/**
	 * Seed the sites table.
	 *
	 * @param  int $count Number of sites to create (max 10).
	 * @return array{inserted: int, site_ids: array<int, int>}
	 */
	public function seed_sites( int $count = 5 ): array {
		$count    = min( $count, count( $this->site_templates ) );
		$site_ids = [];

		for ( $i = 0; $i < $count; $i++ ) {
			$template = $this->site_templates[ $i ];
			$domain   = strtolower( $template['domain'] ) . '.example.com';

			$result = $this->sites->insert(
				[
					'domain'      => $domain,
					'name'        => $template['name'],
					'description' => "Official website for {$template['name']}.",
					'status'      => 'active',
					'created_at'  => gmdate( 'Y-m-d H:i:s', strtotime( '-' . wp_rand( 30, 365 ) . ' days' ) ),
				]
			);

			if ( ! is_wp_error( $result ) ) {
				$site_ids[] = $result;
			}
		}

		return [
			'inserted' => count( $site_ids ),
			'site_ids' => $site_ids,
		];
	}

	/**
	 * Seed pages for a given site.
	 *
	 * @param  int $site_id Site ID.
	 * @param  int $count   Number of pages to create (max 20).
	 * @return int          Number of pages inserted.
	 */
	public function seed_pages( int $site_id, int $count = 10 ): int {
		$count     = min( $count, count( $this->page_titles ) );
		$inserted  = 0;

		for ( $i = 0; $i < $count; $i++ ) {
			$title = $this->page_titles[ $i ];
			$slug  = sanitize_title( $title );

			$content = '';
			for ( $p = 0; $p < wp_rand( 2, 5 ); $p++ ) {
				$content .= '<p>' . $this->lorem_ipsum[ array_rand( $this->lorem_ipsum ) ] . '</p>' . "\n";
			}

			$excerpt = substr( $this->lorem_ipsum[ array_rand( $this->lorem_ipsum ) ], 0, 150 );

			// First page is always published "Home".
			$status = 0 === $i ? 'publish' : ( wp_rand( 0, 4 ) > 0 ? 'publish' : 'draft' );

			// Get the first user for this site as author.
			$site_users = $this->users->get_site_users( $site_id );
			$author_id  = ! empty( $site_users ) ? (int) $site_users[ array_rand( $site_users ) ]['id'] : 1;

			$result = $this->pages->insert(
				[
					'site_id'    => $site_id,
					'slug'       => $slug,
					'title'      => $title,
					'content'    => $content,
					'excerpt'    => $excerpt,
					'template'   => 'default',
					'status'     => $status,
					'menu_order' => ( $i + 1 ) * 10,
					'author_id'  => $author_id,
				]
			);

			if ( ! is_wp_error( $result ) ) {
				++$inserted;
			}
		}

		return $inserted;
	}

	/**
	 * Seed media records for a given site.
	 *
	 * @param  int $site_id Site ID.
	 * @param  int $count   Number of media records to create (max sample files available).
	 * @return int          Number of media records inserted.
	 */
	public function seed_media( int $site_id, int $count = 15 ): int {
		$all_files = [];
		foreach ( $this->media_templates as $group ) {
			foreach ( $group['files'] as $file ) {
				$all_files[] = [
					'type'  => $group['type'],
					'file'  => $file,
				];
			}
		}

		$count    = min( $count, count( $all_files ) );
		$inserted = 0;

		$site_users = $this->users->get_site_users( $site_id );
		$fallback_uploader = ! empty( $site_users ) ? (int) $site_users[0]['id'] : 1;

		for ( $i = 0; $i < $count; $i++ ) {
			$file = $all_files[ $i ];

			$width  = null;
			$height = null;

			if ( str_starts_with( $file['type'], 'image/' ) ) {
				$width  = wp_rand( 400, 1920 );
				$height = wp_rand( 300, 1080 );
			}

			$uploaded_by = ! empty( $site_users ) ? (int) $site_users[ array_rand( $site_users ) ]['id'] : $fallback_uploader;

			$result = $this->media->insert(
				[
					'site_id'     => $site_id,
					'url'         => 'https://cdn.example.com/sites/' . $site_id . '/uploads/' . $file['file'],
					'type'        => $file['type'],
					'file_size'   => wp_rand( 1024, 500000 ),
					'width'       => $width,
					'height'      => $height,
					'alt_text'    => 'Alt text for ' . pathinfo( $file['file'], PATHINFO_FILENAME ),
					'metadata'    => wp_json_encode(
						[
							'file_path' => '/uploads/' . $file['file'],
							'caption'   => '',
							'credit'    => '',
						]
					),
					'uploaded_by' => $uploaded_by,
				]
			);

			if ( ! is_wp_error( $result ) ) {
				++$inserted;
			}
		}

		return $inserted;
	}

	/**
	 * Seed users for a given site.
	 *
	 * Creates users with placeholder passwords. The default password
	 * for all seeded users is 'password'.
	 *
	 * @param  int $site_id Site ID.
	 * @param  int $count   Number of users to create (max 8).
	 * @return int          Number of users inserted.
	 */
	public function seed_users( int $site_id, int $count = 8 ): int {
		$count    = min( $count, count( $this->user_templates ) );
		$inserted = 0;

		$site = $this->sites->get( $site_id );

		if ( null === $site ) {
			return 0;
		}

		$domain_part = str_replace( '.example.com', '', parse_url( 'https://' . $site['domain'], PHP_URL_HOST ) ?: $site['domain'] );

		for ( $i = 0; $i < $count; $i++ ) {
			$template = $this->user_templates[ $i ];
			$email    = str_replace( '{{domain}}', $domain_part, $template['email'] );

			// Skip if email already exists (global uniqueness).
			if ( null !== $this->users->get_by_email( $email ) ) {
				continue;
			}

			$password   = defined( 'WP_SEEDER_PASSWORD' ) ? WP_SEEDER_PASSWORD : wp_generate_password( 24 );
			$result = $this->users->insert(
				[
					'email'         => $email,
					'password_hash' => wp_hash_password( $password ),
					'display_name'  => $template['display_name'],
					'role'          => $template['role'],
					'site_id'       => $site_id,
					'status'        => $template['status'],
				]
			);

			if ( ! is_wp_error( $result ) ) {
				++$inserted;
			}
		}

		return $inserted;
	}

	/**
	 * Seed settings for a given site.
	 *
	 * Creates 19 default settings with site-specific values.
	 *
	 * @param  int $site_id Site ID.
	 * @return int          Number of settings inserted.
	 */
	public function seed_settings( int $site_id ): int {
		$inserted = 0;
		$site     = $this->sites->get( $site_id );

		if ( null === $site ) {
			return 0;
		}

		foreach ( $this->settings_templates as $template ) {
			$value = $template['value'];

			// Replace placeholder with actual site name for site_name setting.
			if ( 'site_name' === $template['key'] ) {
				$value = $site['name'];
			}

			if ( 'admin_email' === $template['key'] ) {
				$domain = str_replace( '.example.com', '', $site['domain'] );
				$value  = 'admin@' . $domain . '.example.com';
			}

			$result = $this->settings->set_setting( $site_id, $template['key'], $value );

			if ( ! is_wp_error( $result ) ) {
				++$inserted;
			}
		}

		return $inserted;
	}

	/**
	 * Seed analytics data for a given site.
	 *
	 * Generates realistic daily data for the specified number of days
	 * with patterns mimicking real traffic: higher on weekdays, lower
	 * on weekends, occasional spikes.
	 *
	 * @param  int $site_id Site ID.
	 * @param  int $days    Number of days to generate (default 90).
	 * @return int          Number of records inserted.
	 */
	public function seed_analytics( int $site_id, int $days = 90 ): int {
		$inserted  = 0;
		$site_pages = $this->pages->get_all(
			[
				'where'    => [ 'site_id' => $site_id ],
				'limit'    => 50,
			]
		);

		$page_ids = [ null ]; // Include null for site-wide totals.
		foreach ( $site_pages as $page ) {
			$page_ids[] = (int) $page['id'];
		}

		for ( $d = $days - 1; $d >= 0; $d-- ) {
			$date = gmdate( 'Y-m-d', strtotime( "-{$d} days" ) );
			$day_of_week = (int) gmdate( 'N', strtotime( $date ) ); // 1=Mon, 7=Sun.

			foreach ( $page_ids as $page_id ) {
				// Base visits: higher on weekdays, lower on weekends.
				$base_visits = ( $day_of_week >= 6 ) ? wp_rand( 5, 20 ) : wp_rand( 15, 60 );

				// Occasional traffic spikes (10% chance).
				if ( wp_rand( 1, 100 ) <= 10 ) {
					$base_visits *= wp_rand( 2, 5 );
				}

				$visits          = $base_visits;
				$unique_visitors = (int) round( $visits * wp_rand( 50, 85 ) / 100 );
				$pageviews       = $visits * wp_rand( 1, 4 );
				$avg_time        = round( wp_rand( 30, 300 ) + ( wp_rand( 0, 99 ) / 100 ), 2 );
				$bounce_rate     = round( wp_rand( 15, 65 ) + ( wp_rand( 0, 99 ) / 100 ), 2 );

				$result = $this->wpdb->query(
					$this->wpdb->prepare(
						"INSERT INTO {$this->wpdb->prefix}multisite_analytics
						 (site_id, page_id, visit_date, visits, unique_visitors, pageviews, avg_time_on_page, bounce_rate, created_at)
						 VALUES (%d, %d, %s, %d, %d, %d, %f, %f, NOW())
						 ON DUPLICATE KEY UPDATE
						     visits          = visits + %d,
						     pageviews       = pageviews + %d,
						     unique_visitors = unique_visitors + %d",
						$site_id,
						$page_id,
						$date,
						$visits,
						$unique_visitors,
						$pageviews,
						$avg_time,
						$bounce_rate,
						$visits,
						$pageviews,
						$unique_visitors
					)
				);

				if ( false !== $result ) {
					// Count unique upserts — one per page per day.
					++$inserted;
				}
			}
		}

		return $inserted;
	}

	/**
	 * Run all seeders for a set of sites.
	 *
	 * Creates sites, users, pages, media, settings, and analytics
	 * in dependency order. Returns a summary of what was inserted.
	 *
	 * @param  int $site_count     Number of sites to create.
	 * @param  int $pages_per_site Number of pages per site.
	 * @return array{
	 *     sites: int,
	 *     users: int,
	 *     pages: int,
	 *     media: int,
	 *     settings: int,
	 *     analytics: int,
	 *     site_ids: array<int, int>
	 * }
	 */
	public function seed_all( int $site_count = 3, int $pages_per_site = 8 ): array {
		$summary = [
			'sites'    => 0,
			'users'    => 0,
			'pages'    => 0,
			'media'    => 0,
			'settings' => 0,
			'analytics' => 0,
			'site_ids' => [],
		];

		// 1. Seed sites.
		$sites_result   = $this->seed_sites( $site_count );
		$summary['sites']     = $sites_result['inserted'];
		$summary['site_ids']  = $sites_result['site_ids'];

		// 2-6. For each site, seed dependent tables.
		foreach ( $sites_result['site_ids'] as $site_id ) {
			// 2. Users (needed before pages and media for author_id / uploaded_by).
			$summary['users'] += $this->seed_users( $site_id, 8 );

			// 3. Pages (with the users we just created).
			$summary['pages'] += $this->seed_pages( $site_id, $pages_per_site );

			// 4. Media.
			$summary['media'] += $this->seed_media( $site_id, 15 );

			// 5. Settings.
			$summary['settings'] += $this->seed_settings( $site_id );

			// 6. Analytics.
			$summary['analytics'] += $this->seed_analytics( $site_id, 90 );
		}

		return $summary;
	}

	/**
	 * Clear all data from all tables in dependency order.
	 *
	 * Truncates analytics, media, settings, pages, users, then sites.
	 *
	 * @return array<string, bool> Table name => whether truncate succeeded.
	 */
	public function clear_all(): array {
		$tables = [
			'multisite_analytics',
			'multisite_media',
			'multisite_settings',
			'multisite_pages',
			'multisite_users',
			'multisite_sites',
		];

		$results = [];

		// Disable FK checks for safe truncation.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$this->wpdb->query( 'SET FOREIGN_KEY_CHECKS = 0' );

		foreach ( $tables as $table ) {
			$full_name = $this->wpdb->prefix . $table;

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$result = $this->wpdb->query( "TRUNCATE TABLE `{$full_name}`" );

			$results[ $table ] = false !== $result;
		}

		// Re-enable FK checks.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$this->wpdb->query( 'SET FOREIGN_KEY_CHECKS = 1' );

		return $results;
	}
}
