<?php
/**
 * Custom search form template
 *
 * Overrides the default WordPress search form with a Tailwind-styled version.
 *
 * @package ModernTheme
 * @since   1.0.0
 */

$search_query = get_search_query();
?>

<form
	role="search"
	method="get"
	class="search-form"
	action="<?php echo esc_url( home_url( '/' ) ); ?>"
	x-data="liveSearch()"
	@click.outside="closeResults()"
	@keydown.escape="closeResults()"
>
	<label class="sr-only">
		<?php esc_html_e( 'Search for:', 'modern-theme' ); ?>
	</label>

	<div class="relative">
		<input
			type="search"
			class="search-field w-full pl-10 pr-4 py-2.5 text-sm rounded-lg border border-gray-300 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 placeholder-gray-400 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent transition-colors"
			placeholder="<?php esc_attr_e( 'Search...', 'modern-theme' ); ?>"
			value="<?php echo esc_attr( $search_query ); ?>"
			name="s"
			title="<?php esc_attr_e( 'Search for:', 'modern-theme' ); ?>"
			autocomplete="off"
			x-model="query"
			@input="onInput()"
			@focus="if ( results.length ) open = true"
			@keydown.down.prevent="selectNext()"
			@keydown.up.prevent="selectPrev()"
			@keydown.enter="if ( activeIndex > -1 ) { $event.preventDefault(); goToActive(); }"
			role="combobox"
			:aria-expanded="open"
			aria-autocomplete="list"
			aria-controls="live-search-results"
		/>

		<button
			type="submit"
			class="absolute left-0 top-0 bottom-0 flex items-center pl-3 text-gray-400 hover:text-blue-600 transition-colors"
			aria-label="<?php esc_attr_e( 'Submit search', 'modern-theme' ); ?>"
		>
			<svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
				<path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
			</svg>
		</button>

		<!-- Live search results dropdown -->
		<div
			id="live-search-results"
			x-show="open"
			x-cloak
			x-transition
			class="absolute left-0 right-0 top-full mt-2 bg-white dark:bg-gray-900 rounded-lg shadow-lg border border-gray-200 dark:border-gray-700 overflow-hidden z-50 max-h-96 overflow-y-auto"
		>
			<template x-if="loading">
				<div class="px-4 py-3 text-sm text-gray-500 dark:text-gray-400"><?php esc_html_e( 'Searching…', 'modern-theme' ); ?></div>
			</template>

			<template x-if="! loading && results.length === 0">
				<div class="px-4 py-3 text-sm text-gray-500 dark:text-gray-400"><?php esc_html_e( 'No results found.', 'modern-theme' ); ?></div>
			</template>

			<template x-if="! loading && results.length > 0">
				<ul class="divide-y divide-gray-100 dark:divide-gray-800 list-none m-0 p-0">
					<template x-for="(result, index) in results" :key="result.id">
						<li>
							<a
								:href="result.url"
								class="block px-4 py-3 text-sm"
								:class="index === activeIndex ? 'bg-blue-50 dark:bg-blue-950 text-blue-700 dark:text-blue-300' : 'text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-800'"
								x-text="result.title"
							></a>
						</li>
					</template>
				</ul>
			</template>
		</div>
	</div>
</form>
