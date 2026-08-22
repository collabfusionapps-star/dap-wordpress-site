<?php
/**
 * Case Study ACF Fields Class
 *
 * Registers the ACF field group for the "Case Study" post type
 * programmatically. This repo has no acf-json/ convention (every other ACF
 * touchpoint — AcfMapper.php, block render.php files — reaches ACF at
 * runtime via get_field()), so the field group is registered the same way:
 * one acf_add_local_field_group() call, co-located with the CPT it
 * describes, hooked on ACF's own 'acf/init' bootstrap hook.
 *
 * @package ModernTheme
 * @since   1.0.0
 */

declare(strict_types=1);

namespace ModernTheme;

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Case Study ACF field group manager.
 */
class Case_Study_Fields {

	/**
	 * Instance (singleton).
	 *
	 * @var self|null
	 */
	private static ?self $instance = null;

	/**
	 * Get singleton instance.
	 */
	public static function get_instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		$this->hooks();
	}

	/**
	 * Register hooks.
	 */
	private function hooks(): void {
		add_action( 'acf/init', [ $this, 'register_field_group' ] );
	}

	/**
	 * Register the Case Study Details field group.
	 */
	public function register_field_group(): void {
		if ( ! function_exists( 'acf_add_local_field_group' ) ) {
			return;
		}

		acf_add_local_field_group(
			[
				'key'      => 'group_case_study_details',
				'title'    => __( 'Case Study Details', 'modern-theme' ),
				'fields'   => [
					[
						'key'      => 'field_cs_client_name',
						'name'     => 'client_name',
						'label'    => __( 'Client Name', 'modern-theme' ),
						'type'     => 'text',
						'required' => 1,
					],
					[
						'key'           => 'field_cs_industry',
						'name'          => 'industry',
						'label'         => __( 'Industry', 'modern-theme' ),
						'type'          => 'select',
						'required'      => 1,
						'choices'       => [
							'healthcare' => __( 'Healthcare', 'modern-theme' ),
							'legal'      => __( 'Legal', 'modern-theme' ),
							'finance'    => __( 'Finance', 'modern-theme' ),
							'technology' => __( 'Technology', 'modern-theme' ),
							'other'      => __( 'Other', 'modern-theme' ),
						],
						'default_value' => '',
						'allow_null'    => 0,
						'ui'            => 1,
					],
					[
						'key'      => 'field_cs_result_headline',
						'name'     => 'result_headline',
						'label'    => __( 'Result Headline', 'modern-theme' ),
						'type'     => 'text',
						'required' => 1,
					],
					[
						'key'      => 'field_cs_result_body',
						'name'     => 'result_body',
						'label'    => __( 'Result Body', 'modern-theme' ),
						'type'     => 'textarea',
						'required' => 0,
						'rows'     => 4,
					],
					[
						'key'           => 'field_cs_featured',
						'name'          => 'featured',
						'label'         => __( 'Featured', 'modern-theme' ),
						'type'          => 'true_false',
						'default_value' => 0,
						'ui'            => 1,
					],
				],
				'location' => [
					[
						[
							'param'    => 'post_type',
							'operator' => '==',
							'value'    => 'case_study',
						],
					],
				],
			]
		);
	}
}
