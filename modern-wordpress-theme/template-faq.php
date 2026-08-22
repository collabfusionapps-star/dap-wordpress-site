<?php
/**
 * Template Name: FAQ Page
 *
 * Dedicated /faq page — Alpine.js accordion (the theme already ships Alpine
 * for header.php's mobile menu, so no new JS dependency is introduced).
 *
 * @package ModernTheme
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header();

$faqs = [
	[
		'q' => __( 'What services does Meridian Digital offer?', 'modern-theme' ),
		'a' => __( 'We handle web development, mobile apps, cloud solutions, UI/UX design, digital marketing, and consulting — see the Services page for details on each.', 'modern-theme' ),
	],
	[
		'q' => __( 'How long does a typical project take?', 'modern-theme' ),
		'a' => __( 'Most website and application projects run 4-12 weeks depending on scope. We\'ll give you a firm timeline after an initial scoping call.', 'modern-theme' ),
	],
	[
		'q' => __( 'Do you work with businesses outside our industry?', 'modern-theme' ),
		'a' => __( 'Yes — our team has delivered projects across retail, SaaS, healthcare, and professional services. The Portfolio page has examples.', 'modern-theme' ),
	],
	[
		'q' => __( 'What does the onboarding process look like?', 'modern-theme' ),
		'a' => __( 'After an initial consultation, we scope the work, agree on milestones, and assign a dedicated project lead as your single point of contact throughout.', 'modern-theme' ),
	],
	[
		'q' => __( 'Do you offer ongoing support after launch?', 'modern-theme' ),
		'a' => __( 'Yes — every project includes a post-launch warranty period, and we offer monthly maintenance and support retainers after that.', 'modern-theme' ),
	],
	[
		'q' => __( 'How is pricing structured?', 'modern-theme' ),
		'a' => __( 'We quote fixed-price for well-defined projects and time-and-materials for ongoing or evolving work. You\'ll always get a written estimate before we start.', 'modern-theme' ),
	],
	[
		'q' => __( 'Can you work with our existing team or codebase?', 'modern-theme' ),
		'a' => __( 'Absolutely. We regularly join existing projects and teams, and we\'ll do a short audit up front so recommendations fit what you already have.', 'modern-theme' ),
	],
	[
		'q' => __( 'Are you hiring?', 'modern-theme' ),
		'a' => __( 'We\'re always interested in meeting strong candidates — check the Careers page for current openings.', 'modern-theme' ),
	],
];
?>

<main id="main-content" class="main-content">

	<section class="py-20 bg-gray-50 dark:bg-gray-900/50">
		<div class="container mx-auto px-4 text-center">
			<?php the_title( '<h1 class="text-4xl md:text-5xl font-bold mb-4 text-gray-900 dark:text-white">', '</h1>' ); ?>
			<div class="prose dark:prose-invert mx-auto max-w-2xl text-gray-600 dark:text-gray-400">
				<?php while ( have_posts() ) : the_post(); the_content(); endwhile; ?>
			</div>
		</div>
	</section>

	<section class="py-20">
		<div class="container mx-auto px-4 max-w-3xl">
			<div class="space-y-4">
				<?php foreach ( $faqs as $i => $faq ) : ?>
					<div
						class="bg-white dark:bg-gray-900 rounded-xl border border-gray-200 dark:border-gray-800 shadow-sm overflow-hidden"
						x-data="{ open: <?php echo 0 === $i ? 'true' : 'false'; ?> }"
					>
						<button
							type="button"
							class="w-full flex items-center justify-between gap-4 text-left px-6 py-5 font-semibold text-gray-900 dark:text-white"
							@click="open = !open"
							:aria-expanded="open"
						>
							<span><?php echo esc_html( $faq['q'] ); ?></span>
							<svg class="w-5 h-5 flex-shrink-0 text-gray-400 transition-transform" :class="{ 'rotate-180': open }" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
								<path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7" />
							</svg>
						</button>
						<div x-show="open" x-cloak x-transition class="px-6 pb-5 text-gray-600 dark:text-gray-400 leading-relaxed">
							<?php echo esc_html( $faq['a'] ); ?>
						</div>
					</div>
				<?php endforeach; ?>
			</div>
		</div>
	</section>

	<section class="py-20 bg-blue-600">
		<div class="container mx-auto px-4 text-center">
			<h2 class="text-3xl md:text-4xl font-bold text-white mb-4"><?php esc_html_e( "Still have questions?", 'modern-theme' ); ?></h2>
			<p class="text-blue-100 mb-8 max-w-xl mx-auto"><?php esc_html_e( "Our team is happy to walk through the details with you.", 'modern-theme' ); ?></p>
			<a href="<?php echo esc_url( home_url( '/contact/' ) ); ?>" class="inline-flex items-center gap-2 px-8 py-4 text-lg font-semibold rounded-lg bg-white text-blue-600 hover:bg-gray-100 transition-all duration-200">
				<?php esc_html_e( 'Contact Us', 'modern-theme' ); ?>
				<span aria-hidden="true">&rarr;</span>
			</a>
		</div>
	</section>

</main>

<?php
get_footer();
