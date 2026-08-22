<?php
/**
 * Blueprint Command
 *
 * Manages site blueprints — list available types, inspect details,
 * validate definitions, and export blueprint manifests.
 *
 * ## USAGE
 *
 *     wp ai blueprint list [--format=<format>]
 *     wp ai blueprint show <type> [--format=<format>]
 *     wp ai blueprint validate <type>
 *
 * @package AgencyAutomation\Automation\Command
 * @since   1.0.0
 */

declare(strict_types=1);

namespace AgencyAutomation\Automation\Command;

use AgencyAutomation\Automation\Blueprint\BlueprintRepository;
use AgencyAutomation\Automation\Blueprint\BlueprintValidator;

// Prevent direct access.
if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit;
}

/**
 * Lists and inspects site generation blueprints.
 */
class BlueprintCommand {

	/**
	 * List all available site blueprints.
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
	 *   - csv
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp ai blueprint list
	 *     wp ai blueprint list --format=json
	 */
	public function list( array $args, array $assoc_args ): void {
		$format = $assoc_args['format'] ?? 'table';

		$repository = new BlueprintRepository();
		$blueprints = $repository->getAll();

		if ( empty( $blueprints ) ) {
			\WP_CLI::error( 'No blueprints found.' );
		}

		if ( 'json' === $format ) {
			$data = [];
			foreach ( $blueprints as $slug => $bp ) {
				$data[] = [
					'slug'        => $slug,
					'label'       => $bp->getLabel(),
					'description' => $bp->getDescription(),
					'pages'       => count( $bp->getPages() ),
					'post_types'  => count( $bp->getPostTypes() ),
					'plugins'     => count( $bp->getPlugins() ),
					'memory'      => $bp->getMemoryLimit(),
				];
			}
			\WP_CLI::line( json_encode( $data, JSON_PRETTY_PRINT ) );
			return;
		}

		$rows = [];
		foreach ( $blueprints as $slug => $bp ) {
			$rows[] = [
				'Slug'       => $slug,
				'Name'       => $bp->getLabel(),
				'Pages'      => (string) count( $bp->getPages() ),
				'Post Types' => (string) count( $bp->getPostTypes() ),
				'Plugins'    => (string) count( $bp->getPlugins() ),
				'Memory'     => $bp->getMemoryLimit(),
			];
		}

		\WP_CLI\Utils\format_items( $format, $rows, [ 'Slug', 'Name', 'Pages', 'Post Types', 'Plugins', 'Memory' ] );
	}

	/**
	 * Show details for a specific blueprint.
	 *
	 * ## OPTIONS
	 *
	 * <type>
	 * : Blueprint type slug.
	 *
	 * [--format=<format>]
	 * : Output format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 *   - yaml
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp ai blueprint show ecommerce
	 *     wp ai blueprint show corporate --format=json
	 */
	public function show( array $args, array $assoc_args ): void {
		$type   = $args[0] ?? '';
		$format = $assoc_args['format'] ?? 'table';

		if ( '' === $type ) {
			\WP_CLI::error( 'A blueprint type is required. Usage: wp ai blueprint show <type>' );
		}

		$repository = new BlueprintRepository();
		$blueprint  = $repository->get( $type );

		if ( null === $blueprint ) {
			\WP_CLI::error( sprintf(
				'Unknown blueprint "%s". Available: %s',
				$type,
				implode( ', ', $repository->getSlugs() )
			) );
		}

		$data = $blueprint->toArray();

		if ( 'json' === $format ) {
			\WP_CLI::line( json_encode( $data, JSON_PRETTY_PRINT ) );
			return;
		}

		\WP_CLI::log( sprintf( 'Blueprint: %s (%s)', $blueprint->getLabel(), $blueprint->getSlug() ) );
		\WP_CLI::log( sprintf( 'Description: %s', $blueprint->getDescription() ) );
		\WP_CLI::log( sprintf( 'Memory Limit: %s', $blueprint->getMemoryLimit() ) );
		\WP_CLI::log( '' );

		// Pages.
		\WP_CLI::log( sprintf( 'Pages (%d):', count( $data['pages'] ) ) );
		foreach ( $data['pages'] as $p ) {
			\WP_CLI::log( sprintf( '  - %s (%s)', $p['title'], $p['slug'] ) );
		}

		// Post Types.
		if ( ! empty( $data['post_types'] ) ) {
			\WP_CLI::log( '' );
			\WP_CLI::log( sprintf( 'Custom Post Types (%d):', count( $data['post_types'] ) ) );
			foreach ( $data['post_types'] as $cpt ) {
				\WP_CLI::log( sprintf( '  - %s (%s)', $cpt['singular'] ?? $cpt['slug'], $cpt['slug'] ) );
			}
		}

		// Plugins.
		if ( ! empty( $data['plugins'] ) ) {
			\WP_CLI::log( '' );
			\WP_CLI::log( sprintf( 'Plugins (%d):', count( $data['plugins'] ) ) );
			foreach ( $data['plugins'] as $pl ) {
				\WP_CLI::log( sprintf( '  - %s [%s]', $pl['slug'], $pl['source'] ?? 'wordpress.org' ) );
			}
		}

		// ACF.
		if ( ! empty( $data['acf_field_groups'] ) ) {
			\WP_CLI::log( '' );
			\WP_CLI::log( sprintf( 'ACF Field Groups: %d', count( $data['acf_field_groups'] ) ) );
		}
	}

	/**
	 * Validate a blueprint definition.
	 *
	 * ## OPTIONS
	 *
	 * [<type>]
	 * : Blueprint type slug. If omitted, validates all.
	 *
	 * ## EXAMPLES
	 *
	 *     wp ai blueprint validate ecommerce
	 *     wp ai blueprint validate
	 */
	public function validate( array $args, array $assoc_args ): void {
		$type     = $args[0] ?? '';
		$repository = new BlueprintRepository();
		$validator  = new BlueprintValidator();

		if ( '' !== $type ) {
			$blueprint = $repository->get( $type );
			if ( null === $blueprint ) {
				\WP_CLI::error( sprintf( 'Unknown blueprint "%s".', $type ) );
				return;
			}
			$this->validateAndReport( $validator, $blueprint );
			return;
		}

		// Validate all.
		$all     = $repository->getAll();
		$passed  = 0;
		$failed  = 0;

		foreach ( $all as $slug => $bp ) {
			$valid = $validator->validate( $bp );
			$msgs  = $validator->getMessages();

			if ( $valid && empty( $msgs['warnings'] ) ) {
				\WP_CLI::log( sprintf( '✓ %s', $slug ) );
				$passed++;
			} elseif ( $valid && ! empty( $msgs['warnings'] ) ) {
				\WP_CLI::log( sprintf( '⚠ %s (with warnings)', $slug ) );
				\WP_CLI::log( '  Warnings:' );
				foreach ( $msgs['warnings'] as $w ) {
					\WP_CLI::log( sprintf( '    - %s', $w ) );
				}
				$passed++;
			} else {
				\WP_CLI::warning( sprintf( '✗ %s', $slug ) );
				foreach ( $msgs['errors'] as $e ) {
					\WP_CLI::log( sprintf( '  - %s', $e ) );
				}
				$failed++;
			}
		}

		\WP_CLI::log( '' );
		\WP_CLI::log( sprintf( '%d passed, %d failed', $passed, $failed ) );
	}

	/**
	 * Validate a single blueprint and report results.
	 *
	 * @param BlueprintValidator $validator Validator instance.
	 * @param object             $blueprint Blueprint to validate.
	 */
	private function validateAndReport( BlueprintValidator $validator, $blueprint ): void {
		$valid = $validator->validate( $blueprint );
		$msgs  = $validator->getMessages();

		if ( $valid && empty( $msgs['warnings'] ) ) {
			\WP_CLI::success( sprintf( 'Blueprint "%s" is valid.', $blueprint->getSlug() ) );
			return;
		}

		if ( ! empty( $msgs['warnings'] ) ) {
			\WP_CLI::warning( sprintf( 'Blueprint "%s" has warnings:', $blueprint->getSlug() ) );
			foreach ( $msgs['warnings'] as $w ) {
				\WP_CLI::log( sprintf( '  - %s', $w ) );
			}
		}

		if ( ! empty( $msgs['errors'] ) ) {
			\WP_CLI::error( sprintf( 'Blueprint "%s" has errors:', $blueprint->getSlug() ) );
			foreach ( $msgs['errors'] as $e ) {
				\WP_CLI::log( sprintf( '  - %s', $e ) );
			}
		}
	}
}
