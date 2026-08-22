<?php
/**
 * Call to Action Block Render Template
 *
 * @package ModernTheme
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$heading    = get_field( 'heading' ) ?: __( 'Ready to Get Started?', 'modern-theme' );
$desc       = get_field( 'description' ) ?: '';
$btn_text   = get_field( 'button_text' ) ?: __( 'Get in Touch', 'modern-theme' );
$btn_url    = get_field( 'button_url' ) ?: '#';
$bg_color   = get_field( 'background_color' ) ?: '#2563eb';
$text_color = get_field( 'text_color' ) ?: '#ffffff';

$class_name = 'cta-block py-16 md:py-20 px-4';
if ( ! empty( $block['className'] ) ) {
	$class_name .= ' ' . $block['className'];
}
?>

<section class="<?php echo esc_attr( $class_name ); ?>" style="background-color: <?php echo esc_attr( $bg_color ); ?>; color: <?php echo esc_attr( $text_color ); ?>;">
	<div class="container mx-auto text-center max-w-3xl">
		<?php if ( $heading ) : ?>
			<h2 class="text-3xl md:text-4xl font-bold mb-4">
				<?php echo esc_html( $heading ); ?>
			</h2>
		<?php endif; ?>

		<?php if ( $desc ) : ?>
			<p class="text-lg opacity-90 mb-8 max-w-2xl mx-auto">
				<?php echo esc_html( $desc ); ?>
			</p>
		<?php endif; ?>

		<?php if ( $btn_text && $btn_url ) : ?>
			<a
				href="<?php echo esc_url( $btn_url ); ?>"
				class="inline-flex items-center gap-2 px-8 py-4 text-lg font-semibold rounded-lg transition-all duration-200"
				style="background-color: <?php echo esc_attr( $text_color ); ?>; color: <?php echo esc_attr( $bg_color ); ?>;"
			>
				<?php echo esc_html( $btn_text ); ?>
				<span aria-hidden="true">&rarr;</span>
			</a>
		<?php endif; ?>
	</div>
</section>
