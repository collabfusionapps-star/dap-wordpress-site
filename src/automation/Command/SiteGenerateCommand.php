<?php
/**
 * Site Generate Command
 *
 * Main entry point for the end-to-end site generation workflow.
 * Accepts a business type and domain, then orchestrates the full
 * deployment — provisioning, WordPress installation, content creation,
 * optimization, and security hardening.
 *
 * ## USAGE
 *
 *     wp ai site-generate <domain> --type=<type> [--title=<title>]
 *         [--admin-user=<user>] [--admin-email=<email>] [--admin-pass=<pass>]
 *         [--skip-provision] [--skip-optimize] [--skip-security]
 *         [--dry-run] [--format=<format>]
 *
 * @package AgencyAutomation\Automation\Command
 * @since   1.0.0
 */

declare(strict_types=1);

namespace AgencyAutomation\Automation\Command;

use AgencyAutomation\Automation\Blueprint\BlueprintRepository;
use AgencyAutomation\Automation\Blueprint\BlueprintValidator;
use AgencyAutomation\Automation\Deployment\DeploymentEngine;

// Prevent direct access.
if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit;
}

/**
 * Generates complete WordPress sites from business blueprints.
 */
class SiteGenerateCommand {

	/**
	 * Generate a complete WordPress site from a business blueprint.
	 *
	 * Orchestrates the full workflow: blueprint loading, server provisioning,
	 * WordPress installation, page and content creation, plugin management,
	 * theme application, performance optimization, and security hardening.
	 *
	 * ## OPTIONS
	 *
	 * <domain>
	 * : The domain for the new site (e.g., example.com).
	 *
	 * --type=<type>
	 * : Blueprint type. Required unless --list-types is used.
	 * ---
	 * options:
	 *   - ecommerce
	 *   - corporate
	 *   - blog
	 *   - membership
	 *   - landing
	 * ---
	 *
	 * [--title=<title>]
	 * : Site title. Defaults to the blueprint label.
	 *
	 * [--admin-user=<user>]
	 * : WordPress admin username. Default: admin.
	 *
	 * [--admin-email=<email>]
	 * : WordPress admin email.
	 *
	 * [--admin-pass=<pass>]
	 * : WordPress admin password. Auto-generated if omitted.
	 *
	 * [--skip-provision]
	 * : Skip server provisioning (assume server is already set up).
	 *
	 * [--skip-plugins]
	 * : Skip plugin installation.
	 *
	 * [--skip-optimize]
	 * : Skip performance optimization.
	 *
	 * [--skip-security]
	 * : Skip security hardening.
	 *
	 * [--skip-content]
	 * : Skip demo content generation.
	 *
	 * [--dry-run]
	 * : Validate configuration and show what would be created, without making changes.
	 *
	 * [--format=<format>]
	 * : Output format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     # Basic usage
	 *     wp ai site-generate my-store.com --type=ecommerce
	 *
	 *     # With custom admin
	 *     wp ai site-generate my-store.com --type=ecommerce --admin-user=ceo --admin-email=ceo@my-store.com
	 *
	 *     # Dry run
	 *     wp ai site-generate my-store.com --type=corporate --dry-run
	 *
	 *     # Existing server, just content + optimization
	 *     wp ai site-generate existing-site.com --type=blog --skip-provision
	 */
	public function __invoke( array $args, array $assoc_args ): void {
		$domain  = $args[0] ?? '';
		$type    = $assoc_args['type'] ?? '';
		$dryRun  = isset( $assoc_args['dry-run'] );
		$format  = $assoc_args['format'] ?? 'table';

		// Validate domain.
		if ( '' === $domain ) {
			\WP_CLI::error( 'A domain is required. Usage: wp ai site-generate <domain> --type=<type>' );
		}

		// Remove protocol if provided.
		$domain = preg_replace( '#^https?://#', '', $domain );
		$domain = preg_replace( '#/.*$#', '', $domain );

		if ( '' === $type ) {
			\WP_CLI::error( 'A blueprint type is required. Use --type=<type>. Available types: ecommerce, corporate, blog, membership, landing' );
		}

		// Load and validate the blueprint.
		$repository = new BlueprintRepository();
		$blueprint  = $repository->get( $type );

		if ( null === $blueprint ) {
			\WP_CLI::error( sprintf(
				'Unknown blueprint type "%s". Available types: %s',
				$type,
				implode( ', ', $repository->getSlugs() )
			) );
		}

		// Validate blueprint.
		$validator = new BlueprintValidator();
		if ( ! $validator->validate( $blueprint ) ) {
			\WP_CLI::warning( 'Blueprint validation warnings:' );
			foreach ( $validator->getWarnings() as $warning ) {
				\WP_CLI::log( sprintf( '  - %s', $warning ) );
			}
			foreach ( $validator->getErrors() as $error ) {
				\WP_CLI::warning( $error );
			}
		}

		// Dry run: show what would be created.
		if ( $dryRun ) {
			$this->showDryRun( $domain, $blueprint, $assoc_args, $format );
			return;
		}

		// Confirm with the user.
		\WP_CLI::confirm( sprintf(
			'This will generate a %s site for %s. Continue?',
			$blueprint->getLabel(),
			$domain
		) );

		// Build configuration.
		$overrides = [
			'admin_user'  => $assoc_args['admin-user'] ?? 'admin',
			'admin_email' => $assoc_args['admin-email'] ?? 'admin@' . $domain,
			'admin_password' => $assoc_args['admin-pass'] ?? '',
			'site_title'  => $assoc_args['title'] ?? $blueprint->getLabel() . ' - ' . $domain,
		];

		// Set up config overrides from flags.
		$config = [];
		if ( isset( $assoc_args['skip-provision'] ) ) {
			$config['provisioning'] = [ 'enabled' => false ];
		}
		if ( isset( $assoc_args['skip-plugins'] ) ) {
			$config['plugins'] = [ 'enabled' => false ];
		}
		if ( isset( $assoc_args['skip-optimize'] ) ) {
			$config['optimization'] = [ 'run_performance_audit' => false ];
		}
		if ( isset( $assoc_args['skip-security'] ) ) {
			$config['optimization'] = array_merge( $config['optimization'] ?? [], [ 'run_security_harden' => false ] );
		}

		// Run the deployment.
		\WP_CLI::log( sprintf( 'Starting %s deployment for %s...', $blueprint->getLabel(), $domain ) );
		\WP_CLI::log( '' );

		$engine  = new DeploymentEngine( $config );
		$result  = $engine->deploy( $type, $domain, $overrides );

		// Output results.
		\WP_CLI::log( '' );
		\WP_CLI::log( str_repeat( '=', 72 ) );

		if ( $result['success'] ) {
			\WP_CLI::success( 'Deployment completed successfully!' );
		} else {
			\WP_CLI::warning( 'Deployment completed with errors.' );
		}

		// Show site info.
		$site = $result['site'];
		\WP_CLI::log( '' );
		\WP_CLI::log( 'Site Information:' );

		if ( 'json' === $format ) {
			\WP_CLI::line( json_encode( $site, JSON_PRETTY_PRINT ) );
		} else {
			$rows = [
				[ 'Key' => 'Site URL', 'Value' => 'https://' . ( $site['domain'] ?? $domain ) ],
				[ 'Key' => 'Blueprint', 'Value' => $site['blueprint'] ?? $type ],
				[ 'Key' => 'Duration', 'Value' => sprintf( '%.1f seconds', $site['duration'] ?? 0 ) ],
				[ 'Key' => 'Admin URL', 'Value' => $site['admin_url'] ?? admin_url() ],
			];
			\WP_CLI\Utils\format_items( 'table', $rows, [ 'Key', 'Value' ] );
		}

		// Show deployment log.
		if ( ! empty( $result['log'] ) ) {
			\WP_CLI::log( '' );
			\WP_CLI::log( 'Deployment Log:' );
			foreach ( $result['log'] as $entry ) {
				$icon = $this->logIcon( $entry['type'] );
				\WP_CLI::log( sprintf( '  %s [%5.1fs] %s', $icon, $entry['time'] ?? 0, $entry['message'] ) );
			}
		}

		// Show errors.
		if ( ! empty( $result['errors'] ) ) {
			\WP_CLI::log( '' );
			\WP_CLI::error_multi_line( $result['errors'] );
		}

		\WP_CLI::log( '' );
		\WP_CLI::log( str_repeat( '=', 72 ) );
	}

	/**
	 * Show a dry-run preview of what would be created.
	 *
	 * @param string        $domain    Domain.
	 * @param object        $blueprint Blueprint instance.
	 * @param array         $flags     CLI flags.
	 * @param string        $format    Output format.
	 */
	private function showDryRun( string $domain, $blueprint, array $flags, string $format ): void {
		\WP_CLI::log( sprintf( '=== DRY RUN: %s for %s ===', $blueprint->getLabel(), $domain ) );
		\WP_CLI::log( '' );

		$blueprintArray = $blueprint->toArray();

		if ( 'json' === $format ) {
			\WP_CLI::line( json_encode( array_merge(
				[ 'domain' => $domain ],
				$blueprintArray
			), JSON_PRETTY_PRINT ) );
			return;
		}

		// Pages.
		$pages = $blueprintArray['pages'] ?? [];
		\WP_CLI::log( sprintf( 'Pages to create: %d', count( $pages ) ) );
		if ( ! empty( $pages ) ) {
			$pageTable = [];
			foreach ( $pages as $p ) {
				$pageTable[] = [ 'Slug' => $p['slug'], 'Title' => $p['title'], 'Template' => $p['template'] ?? 'default' ];
			}
			\WP_CLI\Utils\format_items( 'table', $pageTable, [ 'Slug', 'Title', 'Template' ] );
			\WP_CLI::log( '' );
		}

		// Post types.
		$cpts = $blueprintArray['post_types'] ?? [];
		if ( ! empty( $cpts ) ) {
			\WP_CLI::log( sprintf( 'Custom post types: %d', count( $cpts ) ) );
			foreach ( $cpts as $cpt ) {
				\WP_CLI::log( sprintf( '  - %s (%s)', $cpt['singular'] ?? $cpt['slug'], $cpt['slug'] ) );
			}
			\WP_CLI::log( '' );
		}

		// Plugins.
		$plugins = $blueprintArray['plugins'] ?? [];
		\WP_CLI::log( sprintf( 'Plugins to install: %d', count( $plugins ) ) );
		foreach ( $plugins as $pl ) {
			\WP_CLI::log( sprintf( '  - %s (%s)%s', $pl['slug'], $pl['source'] ?? 'wordpress.org', ! empty( $pl['activate'] ) ? ' [active]' : '' ) );
		}

		// Menus.
		$menus = $blueprintArray['menus'] ?? [];
		\WP_CLI::log( sprintf( 'Menus to create: %d', count( $menus ) ) );

		// Settings.
		$settings = $blueprintArray['settings'] ?? [];
		\WP_CLI::log( sprintf( 'Settings to apply: %d', count( $settings ) ) );

		// ACF.
		$acf = $blueprintArray['acf_field_groups'] ?? [];
		if ( ! empty( $acf ) ) {
			\WP_CLI::log( sprintf( 'ACF field groups: %d', count( $acf ) ) );
		}

		// Demo content.
		$demo = $blueprintArray['demo_content'] ?? [];
		if ( ! empty( $demo ) ) {
			\WP_CLI::log( 'Demo content: ' . json_encode( $demo ) );
		}

		// Post-install tasks.
		$tasks = $blueprintArray['post_install_tasks'] ?? [];
		if ( ! empty( $tasks ) ) {
			\WP_CLI::log( sprintf( 'Post-install tasks: %d', count( $tasks ) ) );
		}

		\WP_CLI::log( '' );
		\WP_CLI::log( 'This was a dry run. No changes were made.' );
		\WP_CLI::log( 'Run without --dry-run to execute.' );
	}

	/**
	 * Get a log icon for event type.
	 *
	 * @param string $type Event type.
	 * @return string
	 */
	private function logIcon( string $type ): string {
		$icons = [
			'success'  => '✓',
			'error'    => '✗',
			'warning'  => '⚠',
			'phase'    => '▸',
			'complete' => '✔',
			'start'    => '▶',
			'info'     => '·',
		];
		return $icons[ $type ] ?? '·';
	}
}
