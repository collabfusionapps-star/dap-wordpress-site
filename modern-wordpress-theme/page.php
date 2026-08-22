<?php
/**
 * The template for displaying all pages
 *
 * @link https://developer.wordpress.org/themes/template-files/
 *
 * @package ModernTheme
 * @since   1.0.0
 */

get_header();
?>

<main id="main-content" class="main-content">
	<?php
	while ( have_posts() ) :
		the_post();
		?>
		<article id="post-<?php the_ID(); ?>" <?php post_class(); ?>>
			<header class="entry-header py-16 bg-gray-50 dark:bg-gray-900/50 border-b border-gray-200 dark:border-gray-800">
				<div class="container mx-auto px-4 max-w-4xl text-center">
					<?php the_title( '<h1 class="entry-title text-4xl md:text-5xl font-bold leading-tight text-gray-900 dark:text-white">', '</h1>' ); ?>
				</div>
			</header>

			<div class="container mx-auto px-4 max-w-4xl py-12">

				<?php if ( has_post_thumbnail() ) : ?>
					<div class="post-thumbnail mb-8">
						<?php the_post_thumbnail( 'large', [ 'class' => 'w-full h-auto rounded-lg shadow-md' ] ); ?>
					</div>
				<?php endif; ?>

				<div class="entry-content prose prose-lg max-w-none dark:prose-invert">
					<?php
					the_content();

					wp_link_pages(
						[
							'before' => '<div class="page-links mt-8">' . __( 'Pages:', 'modern-theme' ),
							'after'  => '</div>',
						]
					);
					?>
				</div>

				<?php if ( comments_open() || get_comments_number() ) : ?>
					<div class="mt-12 pt-8 border-t border-gray-200 dark:border-gray-800">
						<?php comments_template(); ?>
					</div>
				<?php endif; ?>
			</div>
		</article>
		<?php
	endwhile;
	?>
</main>

<?php
get_footer();
