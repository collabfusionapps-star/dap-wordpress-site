<?php
/**
 * Main template render coordinator.
 *
 * @package TemplateFactory\Renderer
 * @since   1.0.0
 */

namespace WPAgency\TemplateFactory\Renderer;

use WPAgency\TemplateFactory\Contracts\RendererInterface;
use WPAgency\TemplateFactory\Registry\TemplateRegistry;

defined( 'ABSPATH' ) || exit;

/**
 * Coordinates all render stages in priority order.
 *
 * Runs registered render stages (ContentInjector, AcfMapper,
 * SeoGenerator, ShortcodeProcessor, etc.) over content at render time.
 *
 * @since 1.0.0
 */
class TemplateRenderer {

	/**
	 * Template registry instance.
	 *
	 * @var TemplateRegistry
	 */
	private TemplateRegistry $registry;

	/**
	 * Registered render stages.
	 *
	 * @var RendererInterface[]
	 */
	private array $stages = array();

	/**
	 * Content injector stage.
	 *
	 * @var ContentInjector
	 */
	private ContentInjector $content_injector;

	/**
	 * ACF field mapper stage.
	 *
	 * @var AcfMapper
	 */
	private AcfMapper $acf_mapper;

	/**
	 * Image optimizer stage.
	 *
	 * @var ImageOptimizer
	 */
	private ImageOptimizer $image_optimizer;

	/**
	 * SEO meta generator stage.
	 *
	 * @var SeoGenerator
	 */
	private SeoGenerator $seo_generator;

	/**
	 * Shortcode processor stage.
	 *
	 * @var ShortcodeProcessor
	 */
	private ShortcodeProcessor $shortcode_processor;

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 * @param TemplateRegistry $registry Template registry.
	 */
	public function __construct( TemplateRegistry $registry ) {
		$this->registry            = $registry;
		$this->content_injector    = new ContentInjector();
		$this->acf_mapper          = new AcfMapper();
		$this->image_optimizer     = new ImageOptimizer();
		$this->seo_generator       = new SeoGenerator();
		$this->shortcode_processor = new ShortcodeProcessor();

		$this->register_default_stages();
	}

	/**
	 * Register the default render stages in priority order.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	private function register_default_stages(): void {
		$this->add_stage( $this->seo_generator );         // Priority 5
		$this->add_stage( $this->content_injector );       // Priority 10
		$this->add_stage( $this->acf_mapper );             // Priority 20
		$this->add_stage( $this->image_optimizer );        // Priority 30
		$this->add_stage( $this->shortcode_processor );    // Priority 100
	}

	/**
	 * Register a render stage.
	 *
	 * @since 1.0.0
	 * @param RendererInterface $stage The stage to add.
	 * @return void
	 */
	public function add_stage( RendererInterface $stage ): void {
		$this->stages[] = $stage;

		// Sort by priority (lowest first).
		usort( $this->stages, function ( RendererInterface $a, RendererInterface $b ) {
			return $a->get_priority() - $b->get_priority();
		} );
	}

	/**
	 * Render content by running all stages over it.
	 *
	 * @since 1.0.0
	 * @param string $content  Raw content.
	 * @param array  $template Template model data (from Template->to_array()).
	 * @param array  $context  Render context (post_id, user, query vars, etc.).
	 * @return string Fully rendered content.
	 */
	public function render( string $content, array $template, array $context = array() ): string {
		$output = $content;

		// Always set the template in context for downstream stages.
		$context['_template'] = $template;

		foreach ( $this->stages as $stage ) {
			$output = $stage->render( $output, $template, $context );
		}

		return $output;
	}

	/**
	 * Setup render hooks on WordPress 'wp' action.
	 *
	 * Hooks the render pipeline into the_content filter when the
	 * current post was generated from a template.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function setup_render_hooks(): void {
		global $post;

		if ( ! $post || ! is_singular() ) {
			return;
		}

		$template_id = get_post_meta( $post->ID, '_tfactory_template_id', true );
		if ( ! $template_id ) {
			return;
		}

		$template = $this->registry->get( (int) $template_id );
		if ( ! $template ) {
			return;
		}

		add_filter(
			'the_content',
			function ( string $content ) use ( $template, $post ): string {
				return $this->render( $content, $template, array(
					'post_id'  => $post->ID,
					'post'     => $post,
					'is_singular' => true,
				) );
			},
			20
		);

		// Setup image optimization hooks.
		if ( ! empty( $template['config']['image_optimization'] ) ) {
			$this->image_optimizer->register_hooks();
		}
	}
}
