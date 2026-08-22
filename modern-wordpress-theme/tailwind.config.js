/** @type {import('tailwindcss').Config} */
module.exports = {
	// Light theme only. The site is designed white; `darkMode: 'class'` means
	// every `dark:` variant is inert unless a `.dark` class is added to <html>,
	// which nothing does anymore. This makes the appearance identical across
	// devices regardless of the OS-level `prefers-color-scheme` (previously the
	// unset default `media` made OS-dark PCs render dark while light phones
	// stayed white).
	darkMode: 'class',

	content: [
		'./**/*.php',                           // Scan all PHP templates
		'./src/js/**/*.js',                     // JS entry files
		'./blocks/**/*.php',                    // ACF block render templates
		'./template-parts/**/*.php',            // Template parts
	],

	// Safelist classes that might be dynamically added via Alpine.js or ACF fields.
	safelist: [
		'grid-cols-2',
		'grid-cols-3',
		'grid-cols-4',
	],

	theme: {
		extend: {
			container: {
				center: true,
				padding: '1rem',
			},
			colors: {
				primary: {
					50:  '#eff6ff',
					100: '#dbeafe',
					200: '#bfdbfe',
					300: '#93c5fd',
					400: '#60a5fa',
					500: '#3b82f6',
					600: '#2563eb',
					700: '#1d4ed8',
					800: '#1e40af',
					900: '#1e3a8a',
					950: '#172554',
				},
			},
			fontFamily: {
				sans: [
					'Inter',
					'-apple-system',
					'BlinkMacSystemFont',
					'"Segoe UI"',
					'Roboto',
					'Oxygen-Sans',
					'Ubuntu',
					'Cantarell',
					'"Helvetica Neue"',
					'sans-serif',
				],
			},
			animation: {
				'fade-in': 'fadeIn 0.6s ease-out forwards',
				'slide-up': 'slideUp 0.5s ease-out forwards',
			},
			keyframes: {
				fadeIn: {
					'0%': { opacity: '0' },
					'100%': { opacity: '1' },
				},
				slideUp: {
					'0%': { opacity: '0', transform: 'translateY(20px)' },
					'100%': { opacity: '1', transform: 'translateY(0)' },
				},
			},
		},
	},

	plugins: [
		require( '@tailwindcss/typography' ),
		require( '@tailwindcss/forms' ),
	],
};
