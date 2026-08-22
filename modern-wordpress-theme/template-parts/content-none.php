<?php
/**
 * Template part for displaying "no content" message
 *
 * @link https://developer.wordpress.org/themes/template-files/
 *
 * @package ModernTheme
 * @since   1.0.0
 */

?>

<div class="text-center py-16">
	<div class="max-w-md mx-auto">
		<div class="text-6xl mb-6 opacity-50">
			📭
		</div>

		<h2 class="text-2xl font-bold mb-3">
			<?php
			if ( is_search() ) {
				esc_html_e( 'Nothing Found', 'modern-theme' );
			} else {
				esc_html_e( 'No content available', 'modern-theme' );
			}
			?>
		</h2>

		<p class="text-gray-600 dark:text-gray-400 mb-6">
			<?php
			if ( is_search() ) {
				esc_html_e( 'Sorry, no results matched your search. Try adjusting your keywords.', 'modern-theme' );
			} elseif ( is_home() ) {
				esc_html_e( 'No posts have been published yet.', 'modern-theme' );
			} else {
				esc_html_e( 'No content has been found in this section.', 'modern-theme' );
			}
			?>
		</p>

		<?php if ( is_search() ) : ?>
			<div class="max-w-xs mx-auto">
				<?php get_search_form(); ?>
			</div>
		<?php else : ?>
			<a href="<?php echo esc_url( home_url( '/' ) ); ?>" class="inline-flex items-center gap-2 px-6 py-3 bg-blue-600 text-white font-medium rounded-lg hover:bg-blue-700 transition-colors">
				<?php esc_html_e( 'Back to Home', 'modern-theme' ); ?>
			</a>
		<?php endif; ?>
	</div>
</div>
