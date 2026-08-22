<?php
/**
 * Blueprint Repository
 *
 * Central registry that discovers and provides access to all available
 * site blueprints. Blueprints can be registered programmatically or
 * auto-discovered from the Blueprint/Types directory.
 *
 * @package AgencyAutomation\Automation\Blueprint
 * @since   1.0.0
 */

declare(strict_types=1);

namespace AgencyAutomation\Automation\Blueprint;

/**
 * Registry for all site blueprints.
 */
class BlueprintRepository {

	/**
	 * Registered blueprint instances, keyed by slug.
	 *
	 * @var array<string, BlueprintInterface>
	 */
	private array $blueprints = [];

	/**
	 * Whether auto-discovery has run.
	 *
	 * @var bool
	 */
	private bool $discovered = false;

	/**
	 * Register a single blueprint.
	 *
	 * @param BlueprintInterface $blueprint The blueprint to register.
	 * @return self
	 */
	public function register( BlueprintInterface $blueprint ): self {
		$this->blueprints[ $blueprint->getSlug() ] = $blueprint;
		return $this;
	}

	/**
	 * Get a blueprint by slug.
	 *
	 * @param string $slug Blueprint slug.
	 * @return BlueprintInterface|null
	 */
	public function get( string $slug ): ?BlueprintInterface {
		$this->autoDiscover();

		return $this->blueprints[ $slug ] ?? null;
	}

	/**
	 * Get all registered blueprints.
	 *
	 * @return array<string, BlueprintInterface>
	 */
	public function getAll(): array {
		$this->autoDiscover();

		return $this->blueprints;
	}

	/**
	 * Get all blueprint slugs.
	 *
	 * @return array<int, string>
	 */
	public function getSlugs(): array {
		return array_keys( $this->getAll() );
	}

	/**
	 * Check if a blueprint exists.
	 *
	 * @param string $slug Blueprint slug.
	 * @return bool
	 */
	public function has( string $slug ): bool {
		return null !== $this->get( $slug );
	}

	/**
	 * Get the total count of available blueprints.
	 *
	 * @return int
	 */
	public function count(): int {
		return count( $this->getAll() );
	}

	/**
	 * Convert all blueprints to an array keyed by slug.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function toArray(): array {
		$result = [];
		foreach ( $this->getAll() as $slug => $blueprint ) {
			$result[ $slug ] = $blueprint->toArray();
		}
		return $result;
	}

	/**
	 * Auto-discover blueprints from the Types subdirectory.
	 *
	 * Scans for files matching *Blueprint.php and loads them if they
	 * implement BlueprintInterface.
	 */
	private function autoDiscover(): void {
		if ( $this->discovered ) {
			return;
		}
		$this->discovered = true;

		$types_dir = __DIR__ . '/Types';
		if ( ! is_dir( $types_dir ) ) {
			return;
		}

		$files = glob( $types_dir . '/*Blueprint.php' );
		if ( ! $files ) {
			return;
		}

		foreach ( $files as $file ) {
			$class_name = basename( $file, '.php' );
			$fqcn       = __NAMESPACE__ . '\\Types\\' . $class_name;

			// Skip if already registered or class doesn't exist.
			if ( ! class_exists( $fqcn ) ) {
				continue;
			}

			try {
				$reflection = new \ReflectionClass( $fqcn );
				if ( $reflection->isAbstract() || $reflection->isInterface() ) {
					continue;
				}
				if ( ! $reflection->implementsInterface( BlueprintInterface::class ) ) {
					continue;
				}

				/** @var BlueprintInterface $instance */
				$instance = $reflection->newInstance();
				$slug     = $instance->getSlug();

				if ( ! isset( $this->blueprints[ $slug ] ) ) {
					$this->blueprints[ $slug ] = $instance;
				}
			} catch ( \Throwable $e ) {
				// Log and skip malformed blueprints.
				if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
					// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
					error_log( sprintf(
						'Blueprint auto-discovery failed for %s: %s',
						$file,
						$e->getMessage()
					) );
				}
			}
		}
	}
}
