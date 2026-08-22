<?php
/**
 * Content Generator Interface
 *
 * Defines the contract for content generation services. Generators create
 * WordPress content (pages, posts, custom post types, users, etc.) based
 * on a blueprint's specification.
 *
 * @package AgencyAutomation\Automation\Generator
 * @since   1.0.0
 */

declare(strict_types=1);

namespace AgencyAutomation\Automation\Generator;

/**
 * Interface for content generators.
 */
interface ContentGeneratorInterface {

	/**
	 * Generate content from the given configuration.
	 *
	 * @param array<string, mixed> $config Generation configuration.
	 * @return array{success: bool, created: int, errors: array<int, string>, data?: array}
	 */
	public function generate( array $config = [] ): array;

	/**
	 * Get a description of what this generator creates.
	 *
	 * @return string
	 */
	public function getDescription(): string;
}
