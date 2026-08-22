<?php
/**
 * Blueprint Validator
 *
 * Validates blueprint configurations against the expected schema.
 * Ensures that all required fields exist and that the blueprint can
 * be safely applied to a site.
 *
 * @package AgencyAutomation\Automation\Blueprint
 * @since   1.0.0
 */

declare(strict_types=1);

namespace AgencyAutomation\Automation\Blueprint;

/**
 * Validates blueprints for correctness.
 */
class BlueprintValidator {

	/**
	 * Validation errors collected during validation.
	 *
	 * @var array<int, string>
	 */
	private array $errors = [];

	/**
	 * Validation warnings.
	 *
	 * @var array<int, string>
	 */
	private array $warnings = [];

	/**
	 * Validate a blueprint for correctness.
	 *
	 * @param BlueprintInterface $blueprint The blueprint to validate.
	 * @return bool True if valid.
	 */
	public function validate( BlueprintInterface $blueprint ): bool {
		$this->errors   = [];
		$this->warnings = [];

		$this->validateBasicInfo( $blueprint );
		$this->validatePages( $blueprint );
		$this->validatePostTypes( $blueprint );
		$this->validatePlugins( $blueprint );
		$this->validateMenus( $blueprint );
		$this->validateRoles( $blueprint );
		$this->validateSettings( $blueprint );

		return empty( $this->errors );
	}

	/**
	 * Get validation errors.
	 *
	 * @return array<int, string>
	 */
	public function getErrors(): array {
		return $this->errors;
	}

	/**
	 * Get validation warnings.
	 *
	 * @return array<int, string>
	 */
	public function getWarnings(): array {
		return $this->warnings;
	}

	/**
	 * Get all validation messages.
	 *
	 * @return array{errors: array<int, string>, warnings: array<int, string>}
	 */
	public function getMessages(): array {
		return [
			'errors'   => $this->errors,
			'warnings' => $this->warnings,
		];
	}

	/**
	 * Validate basic blueprint information.
	 *
	 * @param BlueprintInterface $blueprint The blueprint.
	 */
	private function validateBasicInfo( BlueprintInterface $blueprint ): void {
		$slug = $blueprint->getSlug();
		if ( '' === $slug ) {
			$this->errors[] = 'Blueprint slug cannot be empty.';
		} elseif ( ! preg_match( '/^[a-z][a-z0-9_-]*$/', $slug ) ) {
			$this->errors[] = sprintf(
				'Blueprint slug "%s" must start with a letter and contain only lowercase letters, numbers, hyphens, and underscores.',
				$slug
			);
		}

		if ( '' === $blueprint->getLabel() ) {
			$this->errors[] = sprintf( 'Blueprint "%s" has an empty label.', $slug );
		}

		if ( '' === $blueprint->getDescription() ) {
			$this->warnings[] = sprintf( 'Blueprint "%s" has no description.', $slug );
		}
	}

	/**
	 * Validate page definitions.
	 *
	 * @param BlueprintInterface $blueprint The blueprint.
	 */
	private function validatePages( BlueprintInterface $blueprint ): void {
		$slugs      = [];
		$parent_ref = [];

		foreach ( $blueprint->getPages() as $i => $page ) {
			if ( ! isset( $page['slug'] ) || '' === (string) $page['slug'] ) {
				$this->errors[] = sprintf(
					'Blueprint "%s" page #%d is missing a slug.',
					$blueprint->getSlug(),
					$i + 1
				);
				continue;
			}

			$slug = (string) $page['slug'];

			if ( isset( $slugs[ $slug ] ) ) {
				$this->errors[] = sprintf(
					'Blueprint "%s" has duplicate page slug "%s".',
					$blueprint->getSlug(),
					$slug
				);
			}
			$slugs[ $slug ] = true;

			if ( ! isset( $page['title'] ) || '' === (string) $page['title'] ) {
				$this->warnings[] = sprintf(
					'Blueprint "%s" page "%s" has no title.',
					$blueprint->getSlug(),
					$slug
				);
			}

			if ( isset( $page['parent'] ) && '' !== (string) $page['parent'] ) {
				$parent_ref[] = [ 'slug' => $slug, 'parent' => (string) $page['parent'] ];
			}
		}

		// Validate parent references.
		foreach ( $parent_ref as $ref ) {
			if ( ! isset( $slugs[ $ref['parent'] ] ) ) {
				$this->errors[] = sprintf(
					'Blueprint "%s" page "%s" references undefined parent "%s".',
					$blueprint->getSlug(),
					$ref['slug'],
					$ref['parent']
				);
			}
		}
	}

	/**
	 * Validate custom post types.
	 *
	 * @param BlueprintInterface $blueprint The blueprint.
	 */
	private function validatePostTypes( BlueprintInterface $blueprint ): void {
		$slugs = [];
		foreach ( $blueprint->getPostTypes() as $i => $cpt ) {
			$slug = $cpt['slug'] ?? '';
			if ( '' === $slug ) {
				$this->errors[] = sprintf(
					'Blueprint "%s" post type #%d is missing a slug.',
					$blueprint->getSlug(),
					$i + 1
				);
				continue;
			}

			if ( isset( $slugs[ $slug ] ) ) {
				$this->errors[] = sprintf(
					'Blueprint "%s" has duplicate post type "%s".',
					$blueprint->getSlug(),
					$slug
				);
			}
			$slugs[ $slug ] = true;

			if ( empty( $cpt['singular'] ) ) {
				$this->warnings[] = sprintf(
					'Blueprint "%s" post type "%s" has no singular name.',
					$blueprint->getSlug(),
					$slug
				);
			}
		}
	}

	/**
	 * Validate plugin definitions.
	 *
	 * @param BlueprintInterface $blueprint The blueprint.
	 */
	private function validatePlugins( BlueprintInterface $blueprint ): void {
		foreach ( $blueprint->getPlugins() as $i => $plugin ) {
			if ( empty( $plugin['slug'] ) ) {
				$this->errors[] = sprintf(
					'Blueprint "%s" plugin #%d is missing a slug.',
					$blueprint->getSlug(),
					$i + 1
				);
			}
		}
	}

	/**
	 * Validate menu definitions.
	 *
	 * @param BlueprintInterface $blueprint The blueprint.
	 */
	private function validateMenus( BlueprintInterface $blueprint ): void {
		$page_slugs = [];
		foreach ( $blueprint->getPages() as $page ) {
			if ( isset( $page['slug'] ) ) {
				$page_slugs[ (string) $page['slug'] ] = true;
			}
		}

		foreach ( $blueprint->getMenus() as $i => $menu ) {
			if ( empty( $menu['name'] ) ) {
				$this->errors[] = sprintf(
					'Blueprint "%s" menu #%d has no name.',
					$blueprint->getSlug(),
					$i + 1
				);
			}
			if ( empty( $menu['location'] ) ) {
				$this->warnings[] = sprintf(
					'Blueprint "%s" menu "%s" has no location assigned.',
					$blueprint->getSlug(),
					$menu['name'] ?? 'unnamed'
				);
			}

			// Check page-type menu items reference existing pages.
			if ( ! empty( $menu['items'] ) ) {
				foreach ( $menu['items'] as $j => $item ) {
					if ( ( $item['type'] ?? '' ) === 'page' && ! empty( $item['ref'] ) ) {
						if ( ! isset( $page_slugs[ $item['ref'] ] ) ) {
							$this->warnings[] = sprintf(
								'Blueprint "%s" menu "%s" item #%d references unknown page "%s".',
								$blueprint->getSlug(),
								$menu['name'] ?? 'unnamed',
								$j + 1,
								$item['ref']
							);
						}
					}
				}
			}
		}
	}

	/**
	 * Validate role definitions.
	 *
	 * @param BlueprintInterface $blueprint The blueprint.
	 */
	private function validateRoles( BlueprintInterface $blueprint ): void {
		$roles = [];
		foreach ( $blueprint->getRoles() as $i => $role ) {
			if ( empty( $role['role'] ) ) {
				$this->errors[] = sprintf(
					'Blueprint "%s" role #%d is missing a role slug.',
					$blueprint->getSlug(),
					$i + 1
				);
				continue;
			}
			if ( isset( $roles[ $role['role'] ] ) ) {
				$this->errors[] = sprintf(
					'Blueprint "%s" has duplicate role "%s".',
					$blueprint->getSlug(),
					$role['role']
				);
			}
			$roles[ $role['role'] ] = true;
		}
	}

	/**
	 * Validate settings.
	 *
	 * @param BlueprintInterface $blueprint The blueprint.
	 */
	private function validateSettings( BlueprintInterface $blueprint ): void {
		$settings = $blueprint->getSettings();

		if ( isset( $settings['posts_per_page'] ) && (int) $settings['posts_per_page'] < 1 ) {
			$this->warnings[] = sprintf(
				'Blueprint "%s": posts_per_page should be at least 1.',
				$blueprint->getSlug()
			);
		}

		if ( isset( $settings['permalink_structure'] ) && ! str_starts_with( (string) $settings['permalink_structure'], '/' ) ) {
			$this->warnings[] = sprintf(
				'Blueprint "%s": permalink_structure should start with "/".',
				$blueprint->getSlug()
			);
		}
	}
}
