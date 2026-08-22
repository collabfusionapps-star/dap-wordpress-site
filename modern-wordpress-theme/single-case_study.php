<?php
/**
 * The template for displaying a single Case Study.
 *
 * A dedicated template is required because the Case Study CPT does not
 * support 'editor' (see class-post-types.php) — its content lives entirely
 * in ACF fields, not post_content. Falling back to the generic single.php
 * would call the_content() against an empty post body and rely on
 * unrelated `the_content` filters for anything to render at all.
 *
 * @package ModernTheme
 * @since   1.0.0
 */

get_header();

$industry_labels = [
	'healthcare' => __( 'Healthcare', 'modern-theme' ),
	'legal'      => __( 'Legal', 'modern-theme' ),
	'finance'    => __( 'Finance', 'modern-theme' ),
	'technology' => __( 'Technology', 'modern-theme' ),
	'other'      => __( 'Other', 'modern-theme' ),
];
?>

<main id="main-content" class="main-content py-12">
	<div class="container mx-auto px-4 max-w-3xl">
		<?php
		while ( have_posts() ) :
			the_post();

			$client_name     = get_field( 'client_name' );
			$industry_value  = get_field( 'industry' );
			$industry_label  = $industry_labels[ $industry_value ] ?? $industry_value;
			$result_headline = get_field( 'result_headline' );
			$result_body     = get_field( 'result_body' );
			$is_featured     = (bool) get_field( 'featured' );
			?>
			<article id="post-<?php the_ID(); ?>" <?php post_class( 'not-prose' ); ?>>

				<?php if ( has_post_thumbnail() ) : ?>
					<div class="aspect-video overflow-hidden rounded-xl mb-8">
						<?php the_post_thumbnail( 'large', [ 'class' => 'w-full h-full object-cover' ] ); ?>
					</div>
				<?php endif; ?>

				<header class="entry-header mb-8">
					<?php if ( $is_featured ) : ?>
						<span class="inline-block text-xs font-semibold px-2.5 py-1 rounded-full bg-amber-100 text-amber-800 dark:bg-amber-900 dark:text-amber-300 mb-3">
							<?php esc_html_e( 'Featured', 'modern-theme' ); ?>
						</span>
					<?php endif; ?>

					<?php if ( $industry_label ) : ?>
						<span class="inline-block text-xs font-medium px-2.5 py-1 rounded-full bg-blue-100 text-blue-700 dark:bg-blue-900 dark:text-blue-300 mb-3 ml-2">
							<?php echo esc_html( $industry_label ); ?>
						</span>
					<?php endif; ?>

					<?php if ( $client_name ) : ?>
						<p class="text-sm font-medium text-gray-500 dark:text-gray-400 mb-1"><?php echo esc_html( $client_name ); ?></p>
					<?php endif; ?>

					<h1 class="entry-title text-3xl md:text-4xl font-bold leading-tight">
						<?php echo esc_html( $result_headline ?: get_the_title() ); ?>
					</h1>
				</header>

				<?php if ( $result_body ) : ?>
					<div class="entry-content text-lg leading-relaxed text-gray-700 dark:text-gray-300">
						<p><?php echo esc_html( $result_body ); ?></p>
					</div>
				<?php endif; ?>

				<p class="mt-10">
					<a href="<?php echo esc_url( get_post_type_archive_link( 'case_study' ) ); ?>" class="text-blue-600 dark:text-blue-400 hover:underline">
						<?php esc_html_e( '← Back to all Case Studies', 'modern-theme' ); ?>
					</a>
				</p>
			</article>
		<?php endwhile; ?>
	</div>
</main>

<?php
get_footer();
