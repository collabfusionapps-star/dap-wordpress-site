<?php
/**
 * Schema & Internal Linking Module Bootstrap
 *
 * Registers WP-CLI commands and WordPress hooks for the schema.org
 * markup generator, internal link builder, content analysis, and
 * QA scaffolding systems.
 *
 * @package AgencyAutomation\Schema
 * @since   1.0.0
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Initialize front-end schema output in wp_head.
\AgencyAutomation\Schema\SchemaGenerator::init();

// Initialize link click tracking (enqueues JS + AJAX handler).
\AgencyAutomation\Schema\InternalLinks\LinkTracker::init();

// Register CLI commands.
add_action( 'cli_init', function (): void {
	if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
		return;
	}

	\WP_CLI::add_command( 'ai schema', 'AgencyAutomation\\Schema\\Command\\SchemaCommand' );
	\WP_CLI::add_command( 'ai links', 'AgencyAutomation\\Schema\\Command\\LinksCommand' );
	\WP_CLI::add_command( 'ai qa', 'AgencyAutomation\\Schema\\Command\\QACommand' );
} );

// Auto-inject schema markup into content on save.
add_action( 'save_post', 'AgencyAutomation\\Schema\\SchemaInjector::onPostSave', 10, 3 );

// Auto-build internal links on content save.
add_action( 'save_post', 'AgencyAutomation\\Schema\\InternalLinks\\LinkBuilder::onPostSave', 10, 3 );

// AI-Powered content enhancement on save.
add_action( 'save_post', 'AgencyAutomation\\Schema\\ContentEnhancer::onPostSave', 15, 3 );

// Run auto-QA when content is published.
add_action( 'publish_post', function ( int $post_id ): void {
	if ( ! wp_is_post_revision( $post_id ) ) {
		$qa = new \AgencyAutomation\Schema\QA\QAEngine();
		$qa->run( $post_id );
	}
}, 10, 1 );
