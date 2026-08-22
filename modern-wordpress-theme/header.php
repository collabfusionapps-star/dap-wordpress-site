<?php
/**
 * The header for our theme
 *
 * @link https://developer.wordpress.org/themes/basics/template-files/#template-partials
 *
 * @package ModernTheme
 * @since   1.0.0
 */

?><!doctype html>
<html <?php language_attributes(); ?> class="scroll-smooth">
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<meta http-equiv="X-UA-Compatible" content="ie=edge">
	<?php wp_head(); ?>
</head>

<body <?php body_class( 'antialiased bg-white text-gray-900 dark:bg-gray-950 dark:text-gray-100' ); ?>>
<?php
if ( function_exists( 'wp_body_open' ) ) {
	wp_body_open();
}
?>

<div id="page" class="site min-h-screen flex flex-col">

	<a
		href="#main-content"
		class="sr-only focus:not-sr-only focus:fixed focus:top-4 focus:left-4 focus:z-50 focus:px-4 focus:py-2 focus:bg-blue-600 focus:text-white focus:rounded"
	>
		<?php esc_html_e( 'Skip to content', 'modern-theme' ); ?>
	</a>

	<header id="masthead" class="site-header sticky top-0 z-40 bg-white/90 backdrop-blur-md border-b border-gray-200 dark:bg-gray-900/90 dark:border-gray-800" x-data="{ mobileOpen: false }">
		<div class="container mx-auto px-4 flex items-center justify-between h-16">

			<div class="site-branding flex items-center gap-3">
				<?php if ( has_custom_logo() ) : ?>
					<div class="custom-logo max-h-10 w-auto">
						<?php the_custom_logo(); ?>
					</div>
				<?php endif; ?>
			</div>

			<nav id="site-navigation" class="hidden lg:flex items-center gap-1" aria-label="<?php esc_attr_e( 'Primary Navigation', 'modern-theme' ); ?>">
				<?php
				wp_nav_menu(
					[
						'theme_location' => 'primary',
						'depth'          => 3,
						'container'      => false,
						'menu_class'     => 'flex items-center gap-1 list-none m-0 p-0',
						'fallback_cb'    => false,
						'walker'         => new ModernTheme\Navigation_Walker(),
					]
				);
				?>
			</nav>

			<div class="flex items-center gap-3">
				<?php get_search_form(); ?>

				<!-- Mobile menu button -->
				<button
					type="button"
					class="lg:hidden inline-flex items-center justify-center p-2 rounded-md text-gray-700 hover:text-blue-600 hover:bg-gray-100 dark:text-gray-300 dark:hover:text-blue-400 dark:hover:bg-gray-800"
					@click="mobileOpen = !mobileOpen"
					:aria-expanded="mobileOpen"
					aria-controls="mobile-menu"
					aria-label="<?php esc_attr_e( 'Toggle mobile menu', 'modern-theme' ); ?>"
				>
					<svg x-show="!mobileOpen" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
						<path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16" />
					</svg>
					<svg x-show="mobileOpen" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" style="display: none;">
						<path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
					</svg>
				</button>
			</div>
		</div>

		<!-- Mobile menu -->
		<div
			id="mobile-menu"
			class="lg:hidden border-t border-gray-200 dark:border-gray-800"
			x-show="mobileOpen"
			x-cloak
			x-transition:enter="transition ease-out duration-200"
			x-transition:enter-start="opacity-0 -translate-y-2"
			x-transition:enter-end="opacity-100 translate-y-0"
			x-transition:leave="transition ease-in duration-150"
			x-transition:leave-start="opacity-100 translate-y-0"
			x-transition:leave-end="opacity-0 -translate-y-2"
		>
			<?php
			wp_nav_menu(
				[
					'theme_location' => 'primary',
					'depth'          => 2,
					'container'      => false,
					'menu_class'     => 'px-4 py-3 space-y-1 list-none m-0',
					'fallback_cb'    => false,
				]
			);
			?>
		</div>
	</header>

	<div id="content" class="site-content flex-1">
