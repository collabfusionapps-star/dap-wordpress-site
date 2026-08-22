<?php
/**
 * Template part for displaying posts in loops
 *
 * @link https://developer.wordpress.org/themes/template-files/
 *
 * @package ModernTheme
 * @since   1.0.0
 */

?>

<article id="post-<?php the_ID(); ?>" <?php post_class( 'bg-white dark:bg-gray-900 rounded-xl shadow-sm border border-gray-200 dark:border-gray-800 overflow-hidden hover:shadow-md transition-shadow' ); ?>>
	<?php if ( has_post_thumbnail() ) : ?>
		<a href="<?php the_permalink(); ?>" class="block aspect-video overflow-hidden" tabindex="-1">
			<?php the_post_thumbnail( 'card-md', [ 'class' => 'w-full h-full object-cover transition-transform duration-300 hover:scale-105', 'loading' => 'lazy' ] ); ?>
		</a>
	<?php endif; ?>

	<div class="p-6">
		<?php
		if ( 'post' === get_post_type() ) :
			$categories = get_the_category();
			if ( ! empty( $categories ) ) :
				?>
				<div class="flex flex-wrap gap-2 mb-3">
					<?php foreach ( $categories as $category ) : ?>
						<a href="<?php echo esc_url( get_category_link( $category->term_id ) ); ?>" class="inline-block text-xs font-medium px-2.5 py-1 rounded-full bg-blue-100 text-blue-700 dark:bg-blue-900 dark:text-blue-300 hover:bg-blue-200 dark:hover:bg-blue-800 transition-colors">
							<?php echo esc_html( $category->name ); ?>
						</a>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
		<?php endif; ?>

		<?php the_title( sprintf( '<h2 class="entry-title text-xl font-semibold leading-snug mb-2"><a href="%s" rel="bookmark" class="text-gray-900 dark:text-white hover:text-blue-600 dark:hover:text-blue-400 no-underline">', esc_url( get_permalink() ) ), '</a></h2>' ); ?>

		<div class="entry-summary text-gray-600 dark:text-gray-400 text-sm leading-relaxed mb-4">
			<?php the_excerpt(); ?>
		</div>

		<div class="flex items-center justify-between text-xs text-gray-500 dark:text-gray-500">
			<span class="posted-on">
				<time datetime="<?php echo esc_attr( get_the_date( DATE_W3C ) ); ?>">
					<?php echo esc_html( get_the_date() ); ?>
				</time>
			</span>

			<?php if ( ! post_password_required() && ( comments_open() || get_comments_number() ) ) : ?>
				<span class="comments-link">
					<?php comments_popup_link( '💬 0', '💬 1', '💬 %' ); ?>
				</span>
			<?php endif; ?>
		</div>
	</div>
</article>
