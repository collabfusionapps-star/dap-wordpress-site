/**
 * Admin Scripts
 *
 * Enhances the WordPress admin experience for this theme's custom
 * post types and ACF block editor.
 *
 * @package ModernTheme
 */

// Import admin CSS.
import '../css/admin.css';

/**
 * Initialize admin enhancements on DOM ready.
 */
document.addEventListener( 'DOMContentLoaded', () => {
	// Add visual indicators for our custom post types.
	const cptIndicators = () => {
		const postTypes = [
			{ type: 'project', label: 'Project' },
			{ type: 'testimonial', label: 'Testimonial' },
			{ type: 'team_member', label: 'Team' },
		];

		postTypes.forEach( ( { type, label } ) => {
			const rows = document.querySelectorAll(
				`tr[data-post-type="${ type }"] .row-title`
			);
			rows.forEach( ( row ) => {
				const badge = document.createElement( 'span' );
				badge.className = 'post-state-format';
				badge.textContent = label;
				row.appendChild( badge );
			} );
		} );
	};

	cptIndicators();
} );
