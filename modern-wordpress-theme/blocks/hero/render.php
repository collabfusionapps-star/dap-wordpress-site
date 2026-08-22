<?php
/**
 * Hero Block Render Template
 *
 * @param array $block The block settings and attributes.
 * @param string $content The block inner HTML (empty for ACF blocks).
 * @param bool $is_preview True during AJAX preview.
 * @param int $post_id The post ID this block is rendered on.
 *
 * @package ModernTheme
 */

declare(strict_types=1);

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Defaults.
$heading       = get_field( 'heading' ) ?: __( 'Welcome', 'modern-theme' );
$text          = get_field( 'text' ) ?: '';
$button_text   = get_field( 'button_text' ) ?: __( 'Learn More', 'modern-theme' );
$button_url    = get_field( 'button_url' ) ?: '#';
$button_style  = get_field( 'button_style' ) ?: 'primary';
$background_image = get_field( 'background_image' );
$overlay       = get_field( 'overlay_opacity' ) ?: 50;
$align         = $block['align'] ?? 'full';

// Build class names.
$class_name = 'hero-block relative flex items-center min-h-[60vh] overflow-hidden';
if ( ! empty( $block['className'] ) ) {
	$class_name .= ' ' . $block['className'];
}
if ( 'full' === $align ) {
	$class_name .= ' w-full';
}

$wrapper_style = '';
if ( $background_image ) {
	$wrapper_style = sprintf( 'background-image: url(%s);', esc_url( $background_image['url'] ) );
}
?>

<section class="<?php echo esc_attr( $class_name ); ?>" style="<?php echo esc_attr( $wrapper_style ); ?> background-size: cover; background-position: center;">
	<?php if ( $background_image ) : ?>
		<div class="absolute inset-0 bg-black" style="opacity: <?php echo esc_attr( $overlay / 100 ); ?>;"></div>
	<?php endif; ?>

	<div class="relative z-10 container mx-auto px-4 py-20">
		<div class="max-w-3xl <?php echo is_admin() ? '' : 'animate-fade-in'; ?>">
			<?php if ( $heading ) : ?>
				<h1 class="text-4xl md:text-5xl lg:text-6xl font-bold leading-tight mb-6 <?php echo $background_image ? 'text-white' : 'text-gray-900 dark:text-white'; ?>">
					<?php echo esc_html( $heading ); ?>
				</h1>
			<?php endif; ?>

			<?php if ( $text ) : ?>
				<p class="text-lg md:text-xl leading-relaxed mb-8 max-w-2xl <?php echo $background_image ? 'text-gray-200' : 'text-gray-600 dark:text-gray-400'; ?>">
					<?php echo esc_html( $text ); ?>
				</p>
			<?php endif; ?>

			<?php if ( $button_text && $button_url ) : ?>
				<a
					href="<?php echo esc_url( $button_url ); ?>"
					class="inline-flex items-center gap-2 px-8 py-4 text-lg font-semibold rounded-lg transition-all duration-200 <?php echo 'primary' === $button_style ? 'bg-blue-600 text-white hover:bg-blue-700 shadow-lg hover:shadow-xl' : 'bg-white text-blue-600 hover:bg-gray-100 border-2 border-white'; ?>"
				>
					<?php echo esc_html( $button_text ); ?>
					<span aria-hidden="true">&rarr;</span>
				</a>
			<?php endif; ?>
		</div>
	</div>
</section>
