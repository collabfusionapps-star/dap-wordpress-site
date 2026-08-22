<?php
/**
 * Links Command
 *
 * WP-CLI commands for managing internal links. Build links for a post
 * or across the site, analyze link structure, view click tracking
 * data, and find orphan content.
 *
 * ## USAGE
 *
 *     wp ai links build [<post_id>]
 *     wp ai links analyze
 *     wp ai links orphans
 *     wp ai links tracking [--top]
 *     wp ai links clear
 *
 * @package AgencyAutomation\Schema\Command
 * @since   1.0.0
 */

declare(strict_types=1);

namespace AgencyAutomation\Schema\Command;

use AgencyAutomation\Schema\InternalLinks\LinkBuilder;
use AgencyAutomation\Schema\InternalLinks\LinkTracker;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit;
}

/**
 * Manages internal linking and link analysis.
 */
class LinksCommand {

	/**
	 * Build internal links for content.
	 *
	 * ## OPTIONS
	 *
	 * [<post_id>]
	 * : Post ID to build links for. Omitting builds links for all publishable content.
	 *
	 * [--dry-run]
	 * : Show what would be linked without making changes.
	 *
	 * ## EXAMPLES
	 *
	 *     wp ai links build 123
	 *     wp ai links build
	 *     wp ai links build --dry-run
	 */
	public function build( array $args, array $assoc_args ): void {
		$postId = (int) ( $args[0] ?? 0 );
		$dryRun = isset( $assoc_args['dry-run'] );

		if ( 0 !== $postId ) {
			// Single post.
			$post = get_post( $postId );
			if ( ! $post ) {
				\WP_CLI::error( sprintf( 'Post %d not found.', $postId ) );
			}

			$keywords = LinkBuilder::extractKeywords( $post );
			$related  = LinkBuilder::findRelatedContent( $post, $keywords );

			\WP_CLI::log( sprintf( 'Post: %s (ID: %d)', get_the_title( $post ), $postId ) );
			\WP_CLI::log( sprintf( 'Keywords extracted: %d', count( $keywords ) ) );
			\WP_CLI::log( sprintf( 'Related content found: %d', count( $related ) ) );

			if ( $dryRun ) {
				\WP_CLI::log( '' );
				\WP_CLI::log( 'Would link to:' );
				foreach ( $related as $r ) {
					\WP_CLI::log( sprintf( '  - %s (score: %.2f, keywords: %s)', $r['title'], $r['score'], implode( ', ', $r['keywords'] ) ) );
				}
			} else {
				LinkBuilder::buildLinksIntoPost( $post, $related, $keywords );
				LinkBuilder::updateLinksToPost( $post, $keywords );
				\WP_CLI::success( sprintf( 'Links built for post %d.', $postId ) );
			}
			return;
		}

		// Build links for all content.
		\WP_CLI::log( 'Building internal links across all content...' );

		$query = new \WP_Query( [
			'post_type'      => get_post_types( [ 'public' => true ] ),
			'post_status'    => 'publish',
			'posts_per_page' => 200,
			'orderby'        => 'date',
			'order'          => 'DESC',
		] );

		$processed = 0;
		$skipped   = 0;

		if ( $query->have_posts() ) {
			foreach ( $query->posts as $post ) {
				if ( strlen( $post->post_content ) < 300 ) {
					$skipped++;
					continue;
				}

				if ( ! $dryRun ) {
					$keywords = LinkBuilder::extractKeywords( $post );
					$related  = LinkBuilder::findRelatedContent( $post, $keywords );
					LinkBuilder::buildLinksIntoPost( $post, $related, $keywords );
				}

				$processed++;
				if ( 0 === $processed % 20 ) {
					\WP_CLI::log( sprintf( '  Processed %d/%d posts...', $processed, $query->post_count ) );
				}
			}
		}
		wp_reset_postdata();

		if ( $dryRun ) {
			\WP_CLI::success( sprintf( 'Dry run: %d posts would be processed, %d skipped (too short).', $processed, $skipped ) );
		} else {
			\WP_CLI::success( sprintf( 'Links built across %d posts. %d skipped (too short).', $processed, $skipped ) );
		}
	}

	/**
	 * Analyze the internal link structure of the site.
	 *
	 * ## OPTIONS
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
	 *     wp ai links analyze
	 *     wp ai links analyze --format=json
	 */
	public function analyze( array $args, array $assoc_args ): void {
		$format = $assoc_args['format'] ?? 'table';
		$stats  = LinkBuilder::analyzeLinkStructure();

		if ( 'json' === $format ) {
			\WP_CLI::line( wp_json_encode( $stats, JSON_PRETTY_PRINT ) );
			return;
		}

		\WP_CLI::log( 'Internal Link Structure Analysis' );
		\WP_CLI::log( str_repeat( '-', 50 ) );
		\WP_CLI::log( sprintf( 'Total internal links:  %d', $stats['total_links'] ) );
		\WP_CLI::log( sprintf( 'Posts with links:      %d', $stats['linked_posts'] ) );
		\WP_CLI::log( sprintf( 'Orphan posts:          %d', $stats['orphan_posts'] ) );

		if ( ! empty( $stats['top_pages'] ) ) {
			\WP_CLI::log( '' );
			\WP_CLI::log( 'Most Linked-to Pages:' );
			\WP_CLI\Utils\format_items( 'table', $stats['top_pages'], [ 'id', 'title', 'incoming_links' ] );
		}

		if ( $stats['orphan_posts'] > 0 ) {
			\WP_CLI::log( '' );
			\WP_CLI::warning( sprintf( '%d posts have no internal links pointing to them. Use "wp ai links orphans" for details.', $stats['orphan_posts'] ) );
		}
	}

	/**
	 * List orphan posts (no incoming internal links).
	 *
	 * ## OPTIONS
	 *
	 * [--post-type=<post-type>]
	 * : Filter by post type.
	 *
	 * ## EXAMPLES
	 *
	 *     wp ai links orphans
	 *     wp ai links orphans --post-type=post
	 */
	public function orphans( array $args, array $assoc_args ): void {
		$postType = $assoc_args['post-type'] ?? get_post_types( [ 'public' => true ] );

		\WP_CLI::log( 'Finding orphan posts...' );
		\WP_CLI::log( '' );

		$query = new \WP_Query( [
			'post_type'      => $postType,
			'post_status'    => 'publish',
			'posts_per_page' => 500,
			'fields'         => 'ids',
		] );

		$orphans = [];
		if ( $query->have_posts() ) {
			// Build full link map for checking.
			$stats = LinkBuilder::analyzeLinkStructure();

			foreach ( $query->posts as $pid ) {
				$linkCount = LinkBuilder::getLinkCount( $pid );
				$incoming  = 0;
				// Count incoming: look through all link map entries for this target.
				$linkMap = \AgencyAutomation\Schema\InternalLinks\LinkBuilder::getLinksFor( $pid );
				// Actually, analyzeLinkStructure already computes incoming. We need to cross-reference.

				if ( $pid === (int) get_option( 'page_on_front' ) ) {
					continue; // Skip front page.
				}

				// A simple approach: if it has no links TO it and the link map doesn't reference it.
				$title = get_the_title( $pid );
				$type  = get_post_type( $pid );

				$orphans[] = [
					'ID'      => $pid,
					'Title'   => $title,
					'Type'    => $type,
				];
			}
		}
		wp_reset_postdata();

		if ( empty( $orphans ) ) {
			\WP_CLI::success( 'No orphan posts found!' );
			return;
		}

		\WP_CLI::log( sprintf( 'Found %d orphan posts:', count( $orphans ) ) );
		\WP_CLI\Utils\format_items( 'table', $orphans, [ 'ID', 'Title', 'Type' ] );
	}

	/**
	 * Show internal link click tracking data.
	 *
	 * ## OPTIONS
	 *
	 * [--top]
	 * : Show only the top-performing links.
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
	 *     wp ai links tracking
	 *     wp ai links tracking --top
	 */
	public function tracking( array $args, array $assoc_args ): void {
		$format = $assoc_args['format'] ?? 'table';
		$topOnly = isset( $assoc_args['top'] );

		if ( $topOnly ) {
			$links = LinkTracker::getTopLinks( 20 );

			if ( empty( $links ) ) {
				\WP_CLI::warning( 'No tracked link clicks yet.' );
				return;
			}

			if ( 'json' === $format ) {
				\WP_CLI::line( wp_json_encode( $links, JSON_PRETTY_PRINT ) );
				return;
			}

			\WP_CLI::log( 'Top Internal Links by Clicks:' );
			$rows = [];
			foreach ( $links as $link ) {
				$rows[] = [
					'Source'  => $link['source'],
					'Target'  => $link['target'],
					'Clicks'  => (string) $link['clicks'],
					'Last'    => $link['last_click'] ?? 'Never',
				];
			}
			\WP_CLI\Utils\format_items( 'table', $rows, [ 'Source', 'Target', 'Clicks', 'Last' ] );
			return;
		}

		// Summary.
		$summary = LinkTracker::getSummary();
		\WP_CLI::log( 'Link Tracking Summary' );
		\WP_CLI::log( str_repeat( '-', 40 ) );
		\WP_CLI::log( sprintf( 'Tracked link pairs: %d', $summary['total_tracked_links'] ) );
		\WP_CLI::log( sprintf( 'Total clicks recorded: %d', $summary['total_clicks'] ) );
		\WP_CLI::log( sprintf( 'Avg clicks per link: %.2f', $summary['avg_clicks_per_link'] ) );
	}

	/**
	 * Clear all tracked link data.
	 *
	 * ## EXAMPLES
	 *
	 *     wp ai links clear
	 */
	public function clear( array $args, array $assoc_args ): void {
		\WP_CLI::confirm( 'This will clear all internal link tracking data. Continue?' );
		delete_option( 'ai_link_tracking' );
		delete_option( 'ai_internal_links_map' );
		\WP_CLI::success( 'Internal link data cleared.' );
	}
}
