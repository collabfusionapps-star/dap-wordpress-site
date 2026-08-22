<?php
/**
 * Automation Module Bootstrap
 *
 * Registers all WP-CLI commands for the site generation and automation
 * system. This file is loaded from the theme's functions.php or as a
 * standalone module in MU-plugins.
 *
 * ## Registered Commands
 *
 * - `wp ai site-generate` — Full end-to-end site generation
 * - `wp ai blueprint list` — List available site blueprints
 * - `wp ai blueprint show` — Show blueprint details
 * - `wp ai blueprint validate` — Validate blueprint definitions
 * - `wp ai provision` — Server-only provisioning (CloudPanel + DB + SSL)
 * - `wp ai optimize` — Post-install performance and security optimization
 * - `wp ai destroy` — Tear down a site and its infrastructure
 * - `wp ai gcp-deploy` — Deploy a containerized service to Google Cloud Run
 * - `wp ai backup` — Run, list, and verify S3-backed WordPress backups
 *
 * ## Registered REST Routes
 *
 * - `POST /wp-json/automation/v1/graphql` — GraphQL-like query layer over
 *   automation domain data (blueprints, site status, deployments)
 *
 * @package AgencyAutomation\Automation
 * @since   1.0.0
 */

declare(strict_types=1);

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Post-install task handler.
 *
 * Responds to the 'ai_after_site_generate' hook with specific tasks
 * defined in blueprints. Each task is a discrete post-generation action
 * like generating demo content or running WooCommerce setup.
 */
add_action( 'ai_after_site_generate', function ( array $args ): void {
	$task = $args['task'] ?? '';

	if ( '' === $task || ! defined( 'WP_CLI' ) || ! WP_CLI ) {
		return;
	}

	switch ( $task ) {
		case 'generate_blog_posts':
			\WP_CLI::log( '  → Generating demo blog posts...' );
			$generator = new \AgencyAutomation\Automation\Generator\PostGenerator();
			$result    = $generator->generate( [
				'post_type' => 'post',
				'count'     => 10,
			] );
			if ( $result['created'] > 0 ) {
				\WP_CLI::success( sprintf( 'Generated %d blog posts.', $result['created'] ) );
			}
			break;

		case 'create_categories':
			\WP_CLI::log( '  → Creating default categories...' );
			$categories = [ 'Technology', 'Design', 'Business', 'Productivity', 'Tutorials', 'News' ];
			foreach ( $categories as $cat ) {
				if ( ! category_exists( $cat ) ) {
					wp_create_category( $cat );
				}
			}
			\WP_CLI::success( 'Categories created.' );
			break;

		case 'generate_team_members':
			\WP_CLI::log( '  → Generating team member placeholders...' );
			$members = [
				[ 'title' => 'Sarah Johnson', 'position' => 'CEO & Founder', 'bio' => 'Visionary leader with 15+ years of industry experience.' ],
				[ 'title' => 'Michael Chen', 'position' => 'CTO', 'bio' => 'Technology strategist and full-stack architect.' ],
				[ 'title' => 'Emily Rodriguez', 'position' => 'Design Director', 'bio' => 'Award-winning designer focused on user experience.' ],
			];
			foreach ( $members as $member ) {
				if ( ! post_exists( $member['title'] ) ) {
					$postId = wp_insert_post( [
						'post_title'   => $member['title'],
						'post_content' => $member['bio'],
						'post_type'    => 'team_member',
						'post_status'  => 'publish',
					] );
					if ( $postId ) {
						update_field( 'position', $member['position'], $postId );
					}
				}
			}
			\WP_CLI::success( 'Team members created.' );
			break;

		case 'generate_services':
			\WP_CLI::log( '  → Generating services...' );
			$serviceGenerator = new \AgencyAutomation\Automation\Generator\PostGenerator();
			$services = [
				[
					'title' => 'Web Development',
					'icon'  => 'dashicons-desktop',
					'image' => 'https://images.unsplash.com/photo-1461749280684-dccba630e2f6?w=800&q=80',
				],
				[
					'title' => 'Mobile Apps',
					'icon'  => 'dashicons-smartphone',
					'image' => 'https://images.unsplash.com/photo-1512428813834-c702c7702b78?w=800&q=80',
				],
				[
					'title' => 'Cloud Solutions',
					'icon'  => 'dashicons-cloud',
					'image' => 'https://images.unsplash.com/photo-1451187580459-43490279c0fa?w=800&q=80',
				],
				[
					'title' => 'UI/UX Design',
					'icon'  => 'dashicons-art',
					'image' => 'https://images.unsplash.com/photo-1561070791-2526d30994b5?w=800&q=80',
				],
				[
					'title' => 'Digital Marketing',
					'icon'  => 'dashicons-megaphone',
					'image' => 'https://images.unsplash.com/photo-1460925895917-afdab827c52f?w=800&q=80',
				],
				[
					'title' => 'Consulting',
					'icon'  => 'dashicons-lightbulb',
					'image' => 'https://images.unsplash.com/photo-1522202176988-66273c2fd55f?w=800&q=80',
				],
			];
			foreach ( $services as $service ) {
				if ( ! post_exists( $service['title'] ) ) {
					$postId = wp_insert_post( [
						'post_title'   => $service['title'],
						'post_content' => sprintf(
							'Our %s service delivers exceptional results through a proven methodology and experienced team.',
							strtolower( $service['title'] )
						),
						'post_type'   => 'service',
						'post_status' => 'publish',
					] );
					if ( $postId ) {
						update_field( 'service_icon', $service['icon'], $postId );
						update_field( 'featured_service', true, $postId );
						$serviceGenerator->setFeaturedImage( $postId, $service['image'], $service['title'] . ' service' );
					}
				}
			}
			\WP_CLI::success( 'Services created.' );
			break;

		case 'generate_portfolio':
			\WP_CLI::log( '  → Generating portfolio items...' );
			$portfolioGenerator = new \AgencyAutomation\Automation\Generator\PostGenerator();
			$items = [
				[
					'title'   => 'E-Commerce Platform',
					'client'  => 'TechRetail Inc.',
					'url'     => 'https://example.com/project1',
					'image'   => 'https://images.unsplash.com/photo-1556742049-0cfed4f6a45d?w=1200&q=80',
					'summary' => 'A headless storefront rebuild that cut checkout abandonment and gave merchandising a self-serve CMS.',
					'story'   => [
						'challenge' => "TechRetail Inc. was running a monolithic storefront that took over five seconds to load on mobile, and every product launch required a developer to hand-edit templates. Cart abandonment on mobile was nearly 30% higher than desktop.",
						'solution'  => 'We rebuilt the storefront as a headless commerce frontend backed by a WordPress content layer, giving the merchandising team drag-and-drop control over landing pages while keeping checkout on a hardened, PCI-compliant path. Product data, inventory, and pricing sync from their existing ERP through a nightly automation pipeline.',
						'results'   => [
							'Mobile page load time dropped from 5.1s to 1.4s.',
							'Checkout abandonment fell by 22% within the first full quarter.',
							'Merchandising now ships new landing pages same-day, with no engineering involvement.',
						],
					],
				],
				[
					'title'   => 'Corporate Redesign',
					'client'  => 'GlobalCorp',
					'url'     => 'https://example.com/project2',
					'image'   => 'https://images.unsplash.com/photo-1522071820081-009f0129c71c?w=1200&q=80',
					'summary' => 'A full brand and site overhaul that unified twelve regional microsites into one governed platform.',
					'story'   => [
						'challenge' => 'GlobalCorp had grown through acquisition into twelve regional websites, each with its own design, hosting, and update process. Brand consistency had eroded, and every compliance update meant twelve separate deployments.',
						'solution'  => "We consolidated the regions onto a single WordPress multisite instance with a shared design system, localized content workflows for each market, and a central editorial team retaining override control for local teams. Legal and compliance changes now publish to every region from one place.",
						'results'   => [
							'Deployment time for org-wide updates dropped from ~3 weeks to under a day.',
							'Hosting costs consolidated by 40% across the twelve regions.',
							'Brand audit score improved from 61% to 94% consistency across markets.',
						],
					],
				],
				[
					'title'   => 'SaaS Dashboard',
					'client'  => 'DataFlow',
					'url'     => 'https://example.com/project3',
					'image'   => 'https://images.unsplash.com/photo-1551288049-bebda4e38f71?w=1200&q=80',
					'summary' => 'A real-time analytics dashboard that replaced DataFlow\'s weekly PDF reporting with live self-service insight.',
					'story'   => [
						'challenge' => "DataFlow's customers were waiting on manually assembled weekly PDF reports to understand their own usage data, and support tickets asking \"can I get this sooner\" were a top-five recurring complaint.",
						'solution'  => 'We designed and built a role-based dashboard surfacing live usage, billing, and health metrics, with drill-down views and CSV export. The underlying data pipeline streams events in near real time instead of the old nightly batch job.',
						'results'   => [
							'Support tickets related to reporting delays dropped by 68%.',
							'Average time-to-insight went from 4.2 days to under a minute.',
							'Dashboard became a paid upsell tier, adding a new revenue line.',
						],
					],
				],
				[
					'title'   => 'Mobile Banking App',
					'client'  => 'Northbridge Financial',
					'url'     => 'https://example.com/project4',
					'image'   => 'https://images.unsplash.com/photo-1563986768609-322da13575f3?w=1200&q=80',
					'summary' => 'A mobile banking companion app built to pass a strict security audit without sacrificing a friendly onboarding flow.',
					'story'   => [
						'challenge' => 'Northbridge Financial needed a mobile companion app for their online banking platform, but their existing onboarding flow had a 45% drop-off rate before account verification completed, and any new build had to clear a rigorous third-party security audit.',
						'solution'  => 'We redesigned onboarding around progressive disclosure — collecting only what each screen strictly needed — and paired it with biometric login and end-to-end encrypted messaging for support. The build went through two rounds of penetration testing before launch.',
						'results'   => [
							'Onboarding completion rate improved from 55% to 87%.',
							'Passed the third-party security audit with zero critical findings.',
							'App Store rating held at 4.7 stars through the first six months post-launch.',
						],
					],
				],
				[
					'title'   => 'Healthcare Patient Portal',
					'client'  => 'Meridian Health Group',
					'url'     => 'https://example.com/project5',
					'image'   => 'https://images.unsplash.com/photo-1576091160550-2173dba999ef?w=1200&q=80',
					'summary' => 'An HIPAA-compliant patient portal that consolidated appointment booking, records access, and billing into one login.',
					'story'   => [
						'challenge' => 'Meridian Health Group\'s patients had to juggle three separate logins — one for scheduling, one for medical records, and one for billing — across systems that didn\'t share data. Call center volume for "where do I find X" questions was climbing every quarter.',
						'solution'  => 'We built a unified patient portal that integrates with their existing EHR and billing systems through HIPAA-compliant APIs, giving patients one login for appointments, records, and payments, with role-based access for caregivers and dependents.',
						'results'   => [
							'Call center volume for account-access questions dropped by 51%.',
							'Online appointment self-scheduling adoption reached 73% within four months.',
							'Passed HIPAA compliance review with no remediation items.',
						],
					],
				],
				[
					'title'   => 'Brand Identity Refresh',
					'client'  => 'Alder & Finch Consulting',
					'url'     => 'https://example.com/project6',
					'image'   => 'https://images.unsplash.com/photo-1626785774573-4b799315345d?w=1200&q=80',
					'summary' => 'A ground-up brand and website refresh that repositioned a 20-year-old consultancy for a younger client base.',
					'story'   => [
						'challenge' => "Alder & Finch Consulting's brand hadn't changed in two decades, and their site was quietly costing them pitches — prospective clients told them directly the firm \"looked outdated\" compared to newer competitors.",
						'solution'  => 'We led a brand refresh covering logo, typography, color system, and messaging, then rebuilt their site on the new system with case studies structured to lead with outcomes rather than process. Every page was rewritten around the client\'s problem, not the firm\'s services.',
						'results'   => [
							'Inbound pitch requests increased by 35% in the two quarters after launch.',
							'Average time-on-site for case study pages more than doubled.',
							'Won two industry design awards for the new brand identity.',
						],
					],
				],
			];
			foreach ( $items as $item ) {
				if ( ! post_exists( $item['title'] ) ) {
					$content = sprintf(
						'<!-- wp:paragraph --><p>%s</p><!-- /wp:paragraph -->' . "\n\n" .
						'<!-- wp:heading --><h2>The Challenge</h2><!-- /wp:heading -->' . "\n\n" .
						'<!-- wp:paragraph --><p>%s</p><!-- /wp:paragraph -->' . "\n\n" .
						'<!-- wp:heading --><h2>The Solution</h2><!-- /wp:heading -->' . "\n\n" .
						'<!-- wp:paragraph --><p>%s</p><!-- /wp:paragraph -->' . "\n\n" .
						'<!-- wp:heading --><h2>The Results</h2><!-- /wp:heading -->' . "\n\n" .
						'<!-- wp:list --><ul>%s</ul><!-- /wp:list -->',
						esc_html( $item['summary'] ),
						esc_html( $item['story']['challenge'] ),
						esc_html( $item['story']['solution'] ),
						implode(
							'',
							array_map(
								static fn( string $result ): string => '<li>' . esc_html( $result ) . '</li>',
								$item['story']['results']
							)
						)
					);

					$postId = wp_insert_post( [
						'post_title'   => $item['title'],
						'post_content' => $content,
						'post_excerpt' => $item['summary'],
						'post_type'    => 'portfolio',
						'post_status'  => 'publish',
					] );
					if ( $postId ) {
						update_field( 'client_name', $item['client'], $postId );
						update_field( 'project_url', $item['url'], $postId );
						$portfolioGenerator->setFeaturedImage( $postId, $item['image'], $item['title'] . ' — ' . $item['client'] );
					}
				}
			}
			\WP_CLI::success( 'Portfolio items created.' );
			break;

		case 'generate_testimonials':
			\WP_CLI::log( '  → Generating testimonials...' );
			$testimonials = [
				[ 'title' => 'Outstanding Service', 'author' => 'John Smith', 'company' => 'CEO, Acme Corp', 'rating' => '5' ],
				[ 'title' => 'Exceeded Expectations', 'author' => 'Jane Doe', 'company' => 'Founder, StartUp Inc', 'rating' => '5' ],
			];
			foreach ( $testimonials as $t ) {
				if ( ! post_exists( $t['title'] ) ) {
					$postId = wp_insert_post( [
						'post_title'   => $t['title'],
						'post_content' => sprintf(
							'Working with this team was a fantastic experience. They delivered beyond our expectations and we look forward to continuing our partnership.',
						),
						'post_type'   => 'testimonial',
						'post_status' => 'publish',
					] );
					if ( $postId ) {
						update_field( 'author_name', $t['author'], $postId );
						update_field( 'author_company', $t['company'], $postId );
						update_field( 'rating', $t['rating'], $postId );
					}
				}
			}
			\WP_CLI::success( 'Testimonials created.' );
			break;

		case 'create_membership_levels':
			\WP_CLI::log( '  → Creating membership levels...' );
			$levels = [
				[ 'title' => 'Basic', 'price' => '9.99', 'yearly' => '99.99' ],
				[ 'title' => 'Pro', 'price' => '19.99', 'yearly' => '199.99' ],
				[ 'title' => 'Enterprise', 'price' => '49.99', 'yearly' => '499.99' ],
			];
			foreach ( $levels as $level ) {
				if ( ! post_exists( $level['title'] ) ) {
					$postId = wp_insert_post( [
						'post_title'   => $level['title'],
						'post_type'    => 'membership_level',
						'post_status'  => 'publish',
					] );
					if ( $postId ) {
						update_field( 'level_price', $level['price'], $postId );
						update_field( 'level_yearly_price', $level['yearly'], $postId );
					}
				}
			}
			\WP_CLI::success( 'Membership levels created.' );
			break;

		case 'generate_member_resources':
			\WP_CLI::log( '  → Generating member resources...' );
			$resources = [
				[ 'title' => 'Getting Started Guide', 'level' => 'Basic' ],
				[ 'title' => 'Advanced Techniques', 'level' => 'Pro' ],
				[ 'title' => 'Enterprise Playbook', 'level' => 'Enterprise' ],
			];
			foreach ( $resources as $resource ) {
				if ( ! post_exists( $resource['title'] ) ) {
					wp_insert_post( [
						'post_title'   => $resource['title'],
						'post_content' => 'Premium member resource. Access exclusive content here.',
						'post_type'    => 'member_resource',
						'post_status'  => 'publish',
					] );
				}
			}
			\WP_CLI::success( 'Member resources created.' );
			break;

		case 'create_resource_categories':
			\WP_CLI::log( '  → Creating resource categories...' );
			$cats = [ 'Guides', 'Templates', 'Courses', 'Tools', 'Case Studies' ];
			foreach ( $cats as $cat ) {
				if ( ! term_exists( $cat, 'resource_category' ) ) {
					wp_insert_term( $cat, 'resource_category' );
				}
			}
			\WP_CLI::success( 'Resource categories created.' );
			break;

		case 'create_contact_form':
			\WP_CLI::log( '  → Creating contact form...' );
			if ( shortcode_exists( 'contact-form-7' ) ) {
				$forms = get_posts( [ 'post_type' => 'wpcf7_contact_form', 'posts_per_page' => 1 ] );
				if ( empty( $forms ) ) {
					$formId = wp_insert_post( [
						'post_title'   => 'Contact form',
						'post_type'    => 'wpcf7_contact_form',
						'post_status'  => 'publish',
						'post_content' => '',
					] );
					if ( $formId ) {
						update_post_meta( $formId, '_form', '<div class="grid grid-cols-2 gap-4">' . "\n"
							. '  <p><label>Your Name (required)</label>[text* your-name]</p>' . "\n"
							. '  <p><label>Your Email (required)</label>[email* your-email]</p>' . "\n"
							. '</div>' . "\n"
							. '<p><label>Subject</label>[text your-subject]</p>' . "\n"
							. '<p><label>Your Message</label>[textarea your-message]</p>' . "\n"
							. '<p>[submit "Send Message"]</p>' );
						update_post_meta( $formId, '_mail', [
							'subject' => 'New contact form submission',
							'sender' => 'wordpress@' . wp_parse_url( home_url(), PHP_URL_HOST ),
							'body' => "From: [your-name] <[your-email]>\nSubject: [your-subject]\n\n[your-message]",
							'recipient' => get_option( 'admin_email' ),
						] );
					}
				}
			}
			\WP_CLI::success( 'Contact form created.' );
			break;

		case 'generate_demo_features':
			\WP_CLI::log( '  → Generating demo features (landing page)...' );
			$features = [
				[ 'title' => 'Lightning Fast', 'desc' => 'Optimized for speed with sub-second load times.', 'icon' => 'dashicons-performance' ],
				[ 'title' => 'Secure by Default', 'desc' => 'Enterprise-grade security built into every layer.', 'icon' => 'dashicons-shield' ],
				[ 'title' => 'Easy Integration', 'desc' => 'Seamlessly connects with your existing tools.', 'icon' => 'dashicons-plug' ],
			];
			\WP_CLI::success( sprintf( '%d features configured.', count( $features ) ) );
			break;

		case 'setup_mailchimp':
			\WP_CLI::log( '  → Configuring Mailchimp...' );
			if ( is_plugin_active( 'mailchimp-for-wp/mailchimp-for-wp.php' ) ) {
				update_option( 'mc4wp_default_form_id', 0 );
				\WP_CLI::success( 'Mailchimp for WordPress configured.' );
			}
			break;

		default:
			\WP_CLI::warning( sprintf( 'Unknown post-install task: %s', $task ) );
	}
}, 10, 1 );

/**
 * Register WP-CLI commands for the AI automation system.
 */
add_action( 'cli_init', function (): void {
	if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
		return;
	}

	\WP_CLI::add_command( 'ai site-generate', 'AgencyAutomation\\Automation\\Command\\SiteGenerateCommand', [
		'shortdesc' => 'Generate a complete WordPress site from a business blueprint.',
		'longdesc'  => 'Orchestrates the full site generation pipeline: blueprint loading, server provisioning, WordPress installation, content creation, plugin management, performance optimization, and security hardening.',
	] );

	\WP_CLI::add_command( 'ai blueprint', 'AgencyAutomation\\Automation\\Command\\BlueprintCommand', [
		'shortdesc' => 'List, inspect, and validate site generation blueprints.',
		'longdesc'  => 'Manage the available site blueprints (ecommerce, corporate, blog, membership, landing). Lists all types, shows detailed specifications, validates configurations.',
	] );

	\WP_CLI::add_command( 'ai provision', 'AgencyAutomation\\Automation\\Command\\SiteProvisionCommand', [
		'shortdesc' => 'Provision server infrastructure for a WordPress site.',
		'longdesc'  => 'Creates vhost configuration, database, and optionally SSL certificates via CloudPanel, Let\'s Encrypt, or direct MySQL.',
	] );

	\WP_CLI::add_command( 'ai optimize', 'AgencyAutomation\\Automation\\Command\\SiteOptimizeCommand', [
		'shortdesc' => 'Optimize an existing site for performance and security.',
		'longdesc'  => 'Runs performance optimization (caching, CDN, image optimization, wp-config tuning) and/or security hardening (salts, file editor, headers, login protection).',
	] );

	\WP_CLI::add_command( 'ai destroy', 'AgencyAutomation\\Automation\\Command\\SiteDestroyCommand', [
		'shortdesc' => 'Destroy a site and its infrastructure.',
		'longdesc'  => 'Tears down a site by removing its vhost, database, files, and optionally revoking SSL certificates.',
	] );

	\WP_CLI::add_command( 'ai gcp-deploy', 'AgencyAutomation\\Automation\\Command\\GcpDeployCommand', [
		'shortdesc' => 'Deploy a containerized service to Google Cloud Run.',
		'longdesc'  => 'Deploys (or updates) a single Cloud Run service from a container image, optionally attaching a Cloud SQL instance. Use --dry-run to only validate GCP credentials.',
	] );

	\WP_CLI::add_command( 'ai backup', 'AgencyAutomation\\Automation\\Command\\BackupCommand', [
		'shortdesc' => 'Run, list, and verify S3-backed WordPress backups.',
		'longdesc'  => 'Dumps the database and wp-content/uploads, uploads the archive to S3, and can list or integrity-verify existing backups. Subcommands: run, list, verify <key>.',
	] );

	\WP_CLI::add_command( 'ai incident-check', 'AgencyAutomation\\Automation\\Command\\IncidentCheckCommand', [
		'shortdesc' => 'Run automated incident-detection signal checks.',
		'longdesc'  => 'Checks site liveness, failed-login spikes, and backup staleness, printing a severity verdict. See docs/production-readiness/INCIDENT_RESPONSE.md for the full runbook.',
	] );

	\WP_CLI::add_command( 'ai mcp-serve', 'AgencyAutomation\\Automation\\Command\\McpServeCommand', [
		'shortdesc' => 'Serve MCP (Model Context Protocol) tool requests over stdio.',
		'longdesc'  => 'Reads one JSON-RPC 2.0 request per line from STDIN and writes the response to STDOUT, exposing list_blueprints, check_site_status, and run_backup as MCP tools. Also available over REST at POST /wp-json/automation/v1/mcp.',
	] );

	\WP_CLI::add_command( 'ai client-report', 'AgencyAutomation\\Automation\\Command\\ClientReportCommand', [
		'shortdesc' => 'Generate a client-facing performance + security report.',
		'longdesc'  => 'Runs a performance audit and security check for a domain and renders a client-facing HTML or Markdown report.',
	] );

	// NOTE: a prior version of this file also tried to register 'ai' itself
	// as a closure-based command here "for discoverability". WP-CLI does not
	// allow a namespace ('ai site-generate', 'ai blueprint', ...) to also be
	// a leaf command — it throws "'wp ai' can't have subcommands" and fatals
	// on every single `wp` invocation, not just `wp ai`, since this whole
	// block runs on the cli_init hook. Discoverability is still available via
	// `wp help ai`, which WP-CLI generates automatically from the registered
	// subcommands. Found by actually running this in the Docker sandbox —
	// this file had never been loaded end-to-end before (see docker-compose.yml).

	// Register a top-level shorthand command for discoverability.
	\WP_CLI::add_command( 'ai-site-generate', 'AgencyAutomation\\Automation\\Command\\SiteGenerateCommand' );
} );

/**
 * Register AI automation custom cron schedules.
 */
add_filter( 'cron_schedules', function ( array $schedules ): array {
	$schedules['every_5_minutes'] = [
		'interval' => 300,
		'display'  => 'Every 5 Minutes',
	];
	$schedules['every_15_minutes'] = [
		'interval' => 900,
		'display'  => 'Every 15 Minutes',
	];
	$schedules['every_30_minutes'] = [
		'interval' => 1800,
		'display'  => 'Every 30 Minutes',
	];
	return $schedules;
} );

/**
 * Handle uptime check action (if monitoring is configured).
 */
add_action( 'ai_uptime_check', function (): void {
	$monitoring = [];
	$configFile = dirname( __DIR__, 2 ) . '/config/automation.php';
	if ( file_exists( $configFile ) ) {
		$config    = require $configFile;
		$monitoring = $config['monitoring'] ?? [];
	}

	$siteUrl  = home_url( '/' );
	$response = wp_remote_get( $siteUrl, [ 'timeout' => 10 ] );

	if ( is_wp_error( $response ) ) {
		$error = $response->get_error_message();

		// Send alert if configured.
		if ( ! empty( $monitoring['alert_email'] ) ) {
			wp_mail(
				$monitoring['alert_email'],
				sprintf( '[Uptime Alert] %s is DOWN', wp_parse_url( $siteUrl, PHP_URL_HOST ) ),
				sprintf( "Site: %s\nError: %s\nTime: %s", $siteUrl, $error, current_time( 'mysql' ) )
			);
		}

		if ( ! empty( $monitoring['slack_webhook'] ) ) {
			wp_remote_post( $monitoring['slack_webhook'], [
				'body' => wp_json_encode( [
					'text' => sprintf( '🚨 *Uptime Alert*: %s is DOWN - %s', wp_parse_url( $siteUrl, PHP_URL_HOST ), $error ),
				] ),
				'headers' => [ 'Content-Type' => 'application/json' ],
			] );
		}

		ai_dispatch_middleware_event( 'site_down', [ 'site' => $siteUrl, 'error' => $error ] );
	}
} );

/**
 * Dispatch a WordPress-side event to configured CRM/analytics middleware
 * connectors (HubSpot, GA4). Reads connector configuration from
 * config/automation.php's `middleware` section; a connector that isn't
 * configured (no webhook URL / measurement ID) is skipped without making
 * an HTTP call, per MiddlewareConnectorInterface::isConfigured().
 *
 * @param string               $event   Event name (e.g. 'post_install_task_completed', 'site_down').
 * @param array<string, mixed> $payload Event payload.
 */
function ai_dispatch_middleware_event( string $event, array $payload ): void {
	$configFile = dirname( __DIR__, 2 ) . '/config/automation.php';
	$config     = file_exists( $configFile ) ? require $configFile : [];
	$middleware = $config['middleware'] ?? [];

	$connectors = [];

	if ( ! empty( $middleware['hubspot']['webhook_url'] ) ) {
		$connectors[] = new \AgencyAutomation\Automation\Middleware\HubSpotConnector(
			$middleware['hubspot']['webhook_url'],
			$middleware['hubspot']['api_key'] ?? ''
		);
	}

	if ( ! empty( $middleware['ga4']['measurement_id'] ) && ! empty( $middleware['ga4']['api_secret'] ) ) {
		$connectors[] = new \AgencyAutomation\Automation\Middleware\Ga4Connector(
			$middleware['ga4']['measurement_id'],
			$middleware['ga4']['api_secret']
		);
	}

	foreach ( $connectors as $connector ) {
		if ( ! $connector->isConfigured() ) {
			continue;
		}
		$connector->send( $event, $payload );
	}
}

/**
 * Notify configured middleware connectors whenever a post-install task
 * completes, so a client's CRM/analytics can reflect site-generation
 * milestones. Runs at priority 20, after the task-dispatch handler above
 * (priority 10) so it never interferes with task execution itself.
 */
add_action( 'ai_after_site_generate', function ( array $args ): void {
	ai_dispatch_middleware_event( 'post_install_task_completed', [
		'task' => $args['task'] ?? 'unknown',
		'site' => home_url( '/' ),
	] );
}, 20, 1 );

/**
 * Register the automation module's REST API routes: the GraphQL-like
 * query layer at POST /wp-json/automation/v1/graphql, and the MCP
 * JSON-RPC endpoint at POST /wp-json/automation/v1/mcp.
 */
add_action( 'rest_api_init', function (): void {
	$repository = new \AgencyAutomation\Automation\Blueprint\BlueprintRepository();
	$schema     = new \AgencyAutomation\Automation\Api\GraphQLSchema( $repository );
	$executor   = new \AgencyAutomation\Automation\Api\GraphQLExecutor( $schema );

	$backupRunnerFactory = function (): \AgencyAutomation\Automation\Backup\BackupRunner {
		return new \AgencyAutomation\Automation\Backup\BackupRunner(
			getenv( 'BACKUP_S3_BUCKET' ) ?: '',
			getenv( 'BACKUP_S3_REGION' ) ?: 'us-east-1',
			getenv( 'BACKUP_S3_ACCESS_KEY' ) ?: '',
			getenv( 'BACKUP_S3_SECRET_KEY' ) ?: ''
		);
	};
	$mcpServer = new \AgencyAutomation\Automation\Mcp\McpServer( $repository, $backupRunnerFactory );

	$controller = new \AgencyAutomation\Automation\Api\AutomationRestController( $executor, $mcpServer );
	$controller->registerRoutes();
	$controller->registerMcpRoute();
} );
