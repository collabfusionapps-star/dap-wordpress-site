<?php
/**
 * The template for displaying search results
 *
 * @link https://developer.wordpress.org/themes/template-files/
 *
 * @package ModernTheme
 * @since   1.0.0
 */

get_header();
?>

<main id="main-content" class="main-content py-12">
	<div class="container mx-auto px-4">
		<header class="page-header mb-10">
			<h1 class="text-3xl md:text-4xl font-bold">
				<?php
				printf(
					/* translators: %s: Search query. */
					esc_html__( 'Search Results for: %s', 'modern-theme' ),
					'<span class="text-blue-600">' . get_search_query() . '</span>'
				);
				?>
			</h1>

			<div class="mt-4 max-w-md">
				<?php get_search_form(); ?>
			</div>
		</header>

		<?php if ( have_posts() ) : ?>
			<div class="space-y-8">
				<?php
				while ( have_posts() ) :
					the_post();
					get_template_part( 'template-parts/content', 'search' );
				endwhile;
				?>
			</div>

			<div class="mt-12">
				<?php
				the_posts_pagination(
					[
						'mid_size'  => 2,
						'prev_text' => __( '&laquo; Previous', 'modern-theme' ),
						'next_text' => __( 'Next &raquo;', 'modern-theme' ),
					]
				);
				?>
			</div>
		<?php else : ?>
			<div class="text-center py-12">
				<p class="text-xl text-gray-500 dark:text-gray-400">
					<?php esc_html_e( 'Sorry, no results matched your search. Try different keywords.', 'modern-theme' ); ?>
				</p>
			</div>
		<?php endif; ?>
	</div>
</main>

<?php
get_footer();
