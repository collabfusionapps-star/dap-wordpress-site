<?php
/**
 * The template for displaying 404 pages
 *
 * @link https://developer.wordpress.org/themes/template-files/
 *
 * @package ModernTheme
 * @since   1.0.0
 */

get_header();
?>

<main id="main-content" class="main-content py-20">
	<div class="container mx-auto px-4 text-center">
		<div class="max-w-2xl mx-auto">
			<span class="text-9xl font-black text-gray-200 dark:text-gray-800 select-none">404</span>

			<h1 class="text-3xl md:text-4xl font-bold mt-6 mb-4">
				<?php esc_html_e( 'Page Not Found', 'modern-theme' ); ?>
			</h1>

			<p class="text-lg text-gray-600 dark:text-gray-400 mb-8">
				<?php esc_html_e( "Sorry, we couldn't find the page you're looking for. Perhaps searching can help.", 'modern-theme' ); ?>
			</p>

			<div class="max-w-md mx-auto">
				<?php get_search_form(); ?>
			</div>

			<div class="mt-12">
				<a
					href="<?php echo esc_url( home_url( '/' ) ); ?>"
					class="inline-flex items-center gap-2 px-6 py-3 bg-blue-600 text-white font-medium rounded-lg hover:bg-blue-700 transition-colors"
				>
					<span>&larr;</span>
					<?php esc_html_e( 'Back to Home', 'modern-theme' ); ?>
				</a>
			</div>
		</div>
	</div>
</main>

<?php
get_footer();
