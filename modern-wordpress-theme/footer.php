<?php
/**
 * The footer template
 *
 * @link https://developer.wordpress.org/themes/basics/template-files/#template-partials
 *
 * @package ModernTheme
 * @since   1.0.0
 */

?>
	</div><!-- #content -->

	<footer id="colophon" class="site-footer bg-gray-50 border-t border-gray-200 dark:bg-gray-900 dark:border-gray-800">
		<div class="container mx-auto px-4 py-12">
			<div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-8">
				<?php for ( $i = 1; $i <= 4; $i++ ) : ?>
					<?php if ( is_active_sidebar( "footer-{$i}" ) ) : ?>
						<div class="footer-widget-area">
							<?php dynamic_sidebar( "footer-{$i}" ); ?>
						</div>
					<?php endif; ?>
				<?php endfor; ?>
			</div>
		</div>

		<div class="bg-gray-100 dark:bg-gray-950 py-6">
			<div class="container mx-auto px-4 flex flex-col sm:flex-row items-center justify-between gap-4 text-sm text-gray-600 dark:text-gray-400">
				<div class="site-info">
					<?php
					printf(
						/* translators: %s: WordPress */
						esc_html__( 'Proudly powered by %s', 'modern-theme' ),
						'<a href="' . esc_url( __( 'https://wordpress.org/', 'modern-theme' ) ) . '" class="hover:text-blue-600 dark:hover:text-blue-400">WordPress</a>'
					);
					?>
					<span class="sep mx-1">|</span>
					<?php
					printf(
						/* translators: %s: Theme name */
						esc_html__( 'Theme: %s', 'modern-theme' ),
						'<a href="https://example.com/modern-theme" class="hover:text-blue-600 dark:hover:text-blue-400">Modern Theme</a>'
					);
					?>
				</div>

				<nav aria-label="<?php esc_attr_e( 'Footer Navigation', 'modern-theme' ); ?>">
					<?php
					wp_nav_menu(
						[
							'theme_location' => 'footer',
							'depth'          => 1,
							'container'      => false,
							'menu_class'     => 'flex gap-4 list-none m-0 p-0',
							'fallback_cb'    => false,
						]
					);
					?>
				</nav>
			</div>
		</div>
	</footer>
</div><!-- #page -->

<?php wp_footer(); ?>
</body>
</html>
