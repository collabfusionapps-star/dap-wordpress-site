<?php
/**
 * The main template file
 *
 * This is the most generic template file in a WordPress theme
 * and one of the two required files for a theme (the other being style.css).
 *
 * @link https://developer.wordpress.org/themes/basics/template-hierarchy/
 *
 * @package ModernTheme
 * @since   1.0.0
 */

get_header();

$theme = ModernTheme\Theme::get_instance();
?>

<main id="main-content" class="main-content py-12">
	<div class="container mx-auto px-4">
		<?php
		if ( have_posts() ) :
			if ( is_home() && ! is_front_page() ) :
				?>
				<header class="page-header mb-10">
					<h1 class="page-title text-4xl font-bold"><?php single_post_title(); ?></h1>
				</header>
				<?php
			endif;

			echo '<div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-8">';

			while ( have_posts() ) :
				the_post();
				get_template_part( 'template-parts/content', get_post_type() );
			endwhile;

			echo '</div>';

			the_posts_pagination(
				[
					'mid_size'  => 2,
					'prev_text' => __( '&laquo; Previous', 'modern-theme' ),
					'next_text' => __( 'Next &raquo;', 'modern-theme' ),
				]
			);

		else :
			get_template_part( 'template-parts/content', 'none' );
		endif;
		?>
	</div>
</main>

<?php
get_footer();
