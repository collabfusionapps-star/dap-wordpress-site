/**
 * Main Frontend Bundle
 *
 * - Alpine.js for reactive UI components
 * - Custom theme interactions
 *
 * @package ModernTheme
 */

// Import Tailwind CSS.
import '../css/app.css';

// Alpine.js.
import Alpine from 'alpinejs';

// ---------------------------------------------------------------------------
// Theme Components (Alpine.js)
// ---------------------------------------------------------------------------

/**
 * Mobile navigation toggle.
 */
document.addEventListener( 'alpine:init', () => {
	Alpine.data( 'mobileMenu', () => ( {
		open: false,
		toggle() {
			this.open = ! this.open;
		},
		close() {
			this.open = false;
		},
	} ) );

	/**
	 * Scroll-to-top button visibility.
	 */
	Alpine.data( 'scrollTop', () => ( {
		visible: false,
		init() {
			window.addEventListener( 'scroll', () => {
				this.visible = window.scrollY > 400;
			}, { passive: true } );
		},
		scrollToTop() {
			window.scrollTo( { top: 0, behavior: 'smooth' } );
		},
	} ) );

	/**
	 * Dropdown menu (for mobile sub-menus).
	 */
	Alpine.data( 'dropdown', () => ( {
		open: false,
		toggle() {
			this.open = ! this.open;
		},
		close() {
			this.open = false;
		},
	} ) );

	/**
	 * Live search — debounced queries against the core `wp/v2/search`
	 * REST route (no custom endpoint needed; it's available out of the box
	 * and already covers posts and pages).
	 */
	Alpine.data( 'liveSearch', () => ( {
		query: '',
		results: [],
		loading: false,
		open: false,
		activeIndex: -1,
		debounceTimer: null,

		onInput() {
			clearTimeout( this.debounceTimer );
			this.activeIndex = -1;

			const term = this.query.trim();
			if ( term.length < 2 ) {
				this.results = [];
				this.open = false;
				return;
			}

			this.debounceTimer = setTimeout( () => this.search( term ), 300 );
		},

		async search( term ) {
			this.loading = true;

			try {
				const url = `${ window.modernTheme.restUrl }wp/v2/search?search=${ encodeURIComponent( term ) }&per_page=6`;
				const response = await fetch( url, {
					headers: { 'X-WP-Nonce': window.modernTheme.restNonce },
				} );

				if ( ! response.ok ) {
					throw new Error( 'Search request failed' );
				}

				this.results = await response.json();
				this.open = true;
			} catch ( error ) {
				this.results = [];
				this.open = false;
			} finally {
				this.loading = false;
			}
		},

		selectNext() {
			if ( this.results.length ) {
				this.activeIndex = ( this.activeIndex + 1 ) % this.results.length;
			}
		},

		selectPrev() {
			if ( this.results.length ) {
				this.activeIndex = ( this.activeIndex - 1 + this.results.length ) % this.results.length;
			}
		},

		goToActive() {
			const result = this.results[ this.activeIndex ];
			if ( result ) {
				window.location.href = result.url;
			}
		},

		closeResults() {
			this.open = false;
		},
	} ) );
} );

// ---------------------------------------------------------------------------
// Generic Utilities
// ---------------------------------------------------------------------------

/**
 * Handle anchor links with smooth scroll.
 */
document.addEventListener( 'click', ( e ) => {
	const link = e.target.closest( 'a[href^="#"]' );
	if ( ! link ) {
		return;
	}

	const targetId = link.getAttribute( 'href' );
	if ( ! targetId || targetId === '#' ) {
		return;
	}

	const target = document.querySelector( targetId );
	if ( target ) {
		e.preventDefault();
		target.scrollIntoView( { behavior: 'smooth', block: 'start' } );
	}
} );

/**
 * Add loading="lazy" to all images without explicit loading attribute.
 */
document.addEventListener( 'DOMContentLoaded', () => {
	document.querySelectorAll( 'img:not([loading])' ).forEach( ( img ) => {
		img.setAttribute( 'loading', 'lazy' );
	} );
} );

// ---------------------------------------------------------------------------
// Bootstrap Alpine.js
// ---------------------------------------------------------------------------
window.Alpine = Alpine;
Alpine.start();
