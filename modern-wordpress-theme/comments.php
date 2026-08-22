<?php
/**
 * The template for displaying comments
 *
 * @link https://developer.wordpress.org/themes/template-files/
 *
 * @package ModernTheme
 * @since   1.0.0
 */

if ( post_password_required() ) {
	return;
}
?>

<div id="comments" class="comments-area">
	<?php if ( have_comments() ) : ?>
		<h2 class="text-2xl font-bold mb-6">
			<?php
			$comment_count = get_comments_number();
			printf(
				/* translators: 1: number of comments, 2: post title */
				esc_html( _nx( '%1$s Comment on "%2$s"', '%1$s Comments on "%2$s"', $comment_count, 'comments title', 'modern-theme' ) ),
				number_format_i18n( $comment_count ),
				'<span>' . get_the_title() . '</span>'
			);
			?>
		</h2>

		<?php the_comments_navigation(); ?>

		<ol class="comment-list list-none p-0">
			<?php
			wp_list_comments(
				[
					'style'       => 'ol',
					'short_ping'  => true,
					'avatar_size' => 48,
				]
			);
			?>
		</ol>

		<?php the_comments_navigation(); ?>

		<?php if ( ! comments_open() ) : ?>
			<p class="no-comments text-gray-500 italic mt-6">
				<?php esc_html_e( 'Comments are closed.', 'modern-theme' ); ?>
			</p>
		<?php endif; ?>
	<?php endif; ?>

	<?php
	comment_form(
		[
			'title_reply_before' => '<h2 id="reply-title" class="text-xl font-bold mb-4">',
			'title_reply_after'  => '</h2>',
			'class_submit'       => 'inline-flex items-center px-6 py-3 bg-blue-600 text-white font-medium rounded-lg hover:bg-blue-700 transition-colors cursor-pointer',
			'comment_field'      => '<p class="comment-form-comment mb-4"><label for="comment" class="block text-sm font-medium mb-1">' . _x( 'Comment', 'noun', 'modern-theme' ) . '</label><textarea id="comment" name="comment" cols="45" rows="6" class="w-full rounded-lg border-gray-300 dark:border-gray-700 bg-white dark:bg-gray-900 px-4 py-3 focus:border-blue-500 focus:ring-blue-500" required></textarea></p>',
		]
	);
	?>
</div>
