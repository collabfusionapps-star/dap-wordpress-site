<?php
/**
 * YAML workflow parser (optional dependency).
 *
 * @package AIWorkflowGenerator\Workflow\Definition
 * @since   1.0.0
 */

namespace WPAgency\WorkflowGenerator\Workflow\Definition;

defined( 'ABSPATH' ) || exit;

/**
 * Parses YAML workflow definitions.
 *
 * Requires the `symfony/yaml` Composer package.
 * If the package is not installed, parse() will throw a clear error.
 *
 * @since 1.0.0
 */
class YamlParser implements ParserInterface {

	/**
	 * Whether symfony/yaml is available.
	 *
	 * @var bool|null
	 */
	private static ?bool $yaml_available = null;

	/**
	 * Parse a YAML workflow definition into a structured array.
	 *
	 * @since 1.0.0
	 * @param string $yaml YAML-encoded workflow definition.
	 * @return array Parsed workflow configuration.
	 * @throws \RuntimeException If symfony/yaml is not installed.
	 */
	public function parse( string $yaml ): array {
		if ( ! self::is_yaml_available() ) {
			throw new \RuntimeException(
				esc_html__(
					'YAML parsing requires the symfony/yaml package. Run: composer require symfony/yaml',
					'workflow-generator'
				)
			);
		}

		$data = \Symfony\Component\Yaml\Yaml::parse( $yaml );

		if ( ! is_array( $data ) ) {
			return array();
		}

		return $data;
	}

	/**
	 * Check if symfony/yaml is available.
	 *
	 * @since 1.0.0
	 * @return bool
	 */
	public static function is_yaml_available(): bool {
		if ( null === self::$yaml_available ) {
			self::$yaml_available = class_exists( '\Symfony\Component\Yaml\Yaml' );
		}

		return self::$yaml_available;
	}
}
