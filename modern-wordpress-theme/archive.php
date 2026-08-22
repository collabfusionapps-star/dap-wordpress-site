<?php
/**
 * The template for displaying archive pages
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
		<?php
		the_archive_title( '<h1 class="text-4xl md:text-5xl font-bold mb-2">', '</h1>' );
		the_archive_description( '<div class="archive-description text-gray-600 dark:text-gray-400 mb-10">', '</div>' );
		?>

		<?php if ( have_posts() ) : ?>
			<div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-8">
				<?php
				while ( have_posts() ) :
					the_post();
					get_template_part( 'template-parts/content', get_post_type() );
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
			<?php get_template_part( 'template-parts/content', 'none' ); ?>
		<?php endif; ?>
	</div>
</main>

<?php
get_footer();
