<?php
/**
 * Template Name: Contact Page
 *
 * Referenced by the Corporate blueprint's Contact page but never actually
 * built until now — WordPress was silently falling back to the generic
 * page template instead.
 *
 * @package ModernTheme
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header();
?>

<main id="main-content" class="main-content py-16">
	<div class="container mx-auto px-4 max-w-5xl">
		<header class="text-center mb-12">
			<?php the_title( '<h1 class="text-4xl md:text-5xl font-bold text-gray-900 dark:text-white mb-4">', '</h1>' ); ?>
			<p class="text-lg text-gray-600 dark:text-gray-400"><?php esc_html_e( "We'd love to hear from you.", 'modern-theme' ); ?></p>
		</header>

		<div class="grid grid-cols-1 md:grid-cols-2 gap-12">
			<div class="prose dark:prose-invert max-w-none">
				<?php while ( have_posts() ) : the_post(); the_content(); endwhile; ?>
			</div>

			<div class="bg-white dark:bg-gray-900 rounded-xl p-8 shadow-sm border border-gray-200 dark:border-gray-800">
				<?php if ( shortcode_exists( 'contact-form-7' ) ) : ?>
					<?php
					$forms = get_posts( [ 'post_type' => 'wpcf7_contact_form', 'posts_per_page' => 1 ] );
					if ( ! empty( $forms ) ) {
						echo do_shortcode( '[contact-form-7 id="' . (int) $forms[0]->ID . '"]' );
					} else {
						esc_html_e( 'Contact form is being configured. Please check back shortly.', 'modern-theme' );
					}
					?>
				<?php else : ?>
					<p class="text-gray-600 dark:text-gray-400"><?php esc_html_e( 'Email us at', 'modern-theme' ); ?>
						<a href="mailto:<?php echo esc_attr( get_option( 'admin_email' ) ); ?>" class="text-blue-600 dark:text-blue-400 hover:underline"><?php echo esc_html( get_option( 'admin_email' ) ); ?></a>
					</p>
				<?php endif; ?>
			</div>
		</div>
	</div>
</main>

<?php
get_footer();
