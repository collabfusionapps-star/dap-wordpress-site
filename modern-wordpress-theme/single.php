<?php
/**
 * The main template for single posts
 *
 * @link https://developer.wordpress.org/themes/template-files/
 *
 * @package ModernTheme
 * @since   1.0.0
 */

get_header();
?>

<main id="main-content" class="main-content py-12">
	<div class="container mx-auto px-4 max-w-4xl">
		<?php
		while ( have_posts() ) :
			the_post();
			?>
			<article id="post-<?php the_ID(); ?>" <?php post_class( 'prose prose-lg max-w-none dark:prose-invert' ); ?>>
				<header class="entry-header mb-8 not-prose">
					<?php
					the_title( '<h1 class="entry-title text-4xl md:text-5xl font-bold leading-tight mb-4">', '</h1>' );

					if ( 'post' === get_post_type() ) :
						?>
						<div class="entry-meta text-gray-500 dark:text-gray-400 text-sm flex flex-wrap gap-4">
							<span class="posted-on">
								<?php
								printf(
									'<time datetime="%1$s">%2$s</time>',
									esc_attr( get_the_date( DATE_W3C ) ),
									esc_html( get_the_date() )
								);
								?>
							</span>
							<span class="byline">
								<?php
								printf(
									'<span class="author vcard"><a href="%1$s" class="url fn n hover:text-blue-600">%2$s</a></span>',
									esc_url( get_author_posts_url( get_the_author_meta( 'ID' ) ) ),
									esc_html( get_the_author() )
								);
								?>
							</span>
							<?php if ( has_category() ) : ?>
								<span class="cat-links"><?php the_category( ', ' ); ?></span>
							<?php endif; ?>
							<?php if ( has_tag() ) : ?>
								<span class="tags-links"><?php the_tags( '', ', ', '' ); ?></span>
							<?php endif; ?>
							<span class="comments-link">
								<?php comments_popup_link( '0', '1', '%' ); ?>
							</span>
						</div>
					<?php endif; ?>
				</header>

				<?php if ( has_post_thumbnail() ) : ?>
					<div class="post-thumbnail mb-8 not-prose">
						<?php the_post_thumbnail( 'large', [ 'class' => 'w-full h-auto rounded-lg shadow-md' ] ); ?>
					</div>
				<?php endif; ?>

				<div class="entry-content">
					<?php
					the_content(
						sprintf(
							wp_kses(
								/* translators: %s: Name of current post. */
								__( 'Continue reading<span class="sr-only"> "%s"</span>', 'modern-theme' ),
								[ 'span' => [ 'class' => [] ] ]
							),
							wp_kses_post( get_the_title() )
						)
					);

					wp_link_pages(
						[
							'before' => '<div class="page-links mt-8">' . __( 'Pages:', 'modern-theme' ),
							'after'  => '</div>',
						]
					);
					?>
				</div>
			</article>

			<?php
			the_post_navigation(
				[
					'class' => 'mt-12 pt-8 border-t border-gray-200 dark:border-gray-800',
				]
			);

			if ( comments_open() || get_comments_number() ) :
				comments_template();
			endif;

		endwhile;
		?>
	</div>
</main>

<?php
get_footer();
