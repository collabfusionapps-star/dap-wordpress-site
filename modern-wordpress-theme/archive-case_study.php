<?php
/**
 * The template for displaying the Case Study archive.
 *
 * Uses ModernTheme\Case_Study_Query::get_case_studies() instead of the main
 * WP loop — the featured-first ordering and the 50-post performance cap
 * both live in that dedicated, capped query, and letting the main query
 * drive this page would bypass the guard entirely.
 *
 * No pagination controls: the guard caps the query at
 * Case_Study_Query::MAX_RESULTS, and the brief asks for "a template that
 * lists all Case Studies," not paginated browsing.
 *
 * @package ModernTheme
 * @since   1.0.0
 */

get_header();

$case_studies = ModernTheme\Case_Study_Query::get_case_studies();
?>

<main id="main-content" class="main-content py-12">
	<div class="container mx-auto px-4">
		<h1 class="text-4xl md:text-5xl font-bold mb-2"><?php esc_html_e( 'Case Studies', 'modern-theme' ); ?></h1>
		<div class="archive-description text-gray-600 dark:text-gray-400 mb-10">
			<?php esc_html_e( 'Client results, by industry.', 'modern-theme' ); ?>
		</div>

		<?php if ( $case_studies->have_posts() ) : ?>
			<div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-8">
				<?php
				$industry_labels = [
					'healthcare' => __( 'Healthcare', 'modern-theme' ),
					'legal'      => __( 'Legal', 'modern-theme' ),
					'finance'    => __( 'Finance', 'modern-theme' ),
					'technology' => __( 'Technology', 'modern-theme' ),
					'other'      => __( 'Other', 'modern-theme' ),
				];

				while ( $case_studies->have_posts() ) :
					$case_studies->the_post();

					$client_name     = get_field( 'client_name' );
					$industry_value  = get_field( 'industry' );
					$industry_label  = $industry_labels[ $industry_value ] ?? $industry_value;
					$result_headline = get_field( 'result_headline' );
					$result_body     = get_field( 'result_body' );
					$is_featured     = (bool) get_field( 'featured' );
					?>
					<article id="post-<?php the_ID(); ?>" <?php post_class( 'relative bg-white dark:bg-gray-900 rounded-xl shadow-sm border border-gray-200 dark:border-gray-800 overflow-hidden hover:shadow-md transition-shadow' ); ?>>
						<?php if ( $is_featured ) : ?>
							<span class="absolute top-4 right-4 z-10 inline-block text-xs font-semibold px-2.5 py-1 rounded-full bg-amber-100 text-amber-800 dark:bg-amber-900 dark:text-amber-300">
								<?php esc_html_e( 'Featured', 'modern-theme' ); ?>
							</span>
						<?php endif; ?>

						<?php if ( has_post_thumbnail() ) : ?>
							<a href="<?php the_permalink(); ?>" class="block aspect-video overflow-hidden" tabindex="-1">
								<?php the_post_thumbnail( 'card-md', [ 'class' => 'w-full h-full object-cover transition-transform duration-300 hover:scale-105', 'loading' => 'lazy' ] ); ?>
							</a>
						<?php endif; ?>

						<div class="p-6">
							<?php if ( $industry_label ) : ?>
								<span class="inline-block text-xs font-medium px-2.5 py-1 rounded-full bg-blue-100 text-blue-700 dark:bg-blue-900 dark:text-blue-300 mb-3">
									<?php echo esc_html( $industry_label ); ?>
								</span>
							<?php endif; ?>

							<?php if ( $client_name ) : ?>
								<p class="text-sm font-medium text-gray-500 dark:text-gray-400 mb-1"><?php echo esc_html( $client_name ); ?></p>
							<?php endif; ?>

							<h2 class="entry-title text-xl font-semibold leading-snug mb-2">
								<a href="<?php the_permalink(); ?>" class="text-gray-900 dark:text-white hover:text-blue-600 dark:hover:text-blue-400 no-underline">
									<?php echo esc_html( $result_headline ?: get_the_title() ); ?>
								</a>
							</h2>

							<?php if ( $result_body ) : ?>
								<p class="text-gray-600 dark:text-gray-400 text-sm leading-relaxed"><?php echo esc_html( $result_body ); ?></p>
							<?php endif; ?>
						</div>
					</article>
				<?php endwhile; ?>
			</div>
		<?php else : ?>
			<p class="text-gray-600 dark:text-gray-400"><?php esc_html_e( 'No case studies found.', 'modern-theme' ); ?></p>
		<?php endif; ?>
	</div>
</main>

<?php
wp_reset_postdata();
get_footer();
