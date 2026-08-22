/**
 * Template Factory Admin JavaScript
 */
(function($) {
	'use strict';

	const tfactory = {
		init: function() {
			this.bindEvents();
		},

		bindEvents: function() {
			// Handle template generation form
			$('.tfactory-generate-form').on('submit', function(e) {
				const count = parseInt($('#tfactory-count').val(), 10);
				if (count > 100) {
					if (!confirm(tfactoryAdmin?.i18n?.confirmLargeGeneration ||
						`You are about to generate ${count} pages. Continue?`)) {
						e.preventDefault();
						return false;
					}
				}
			});
		}
	};

	$(document).ready(function() {
		tfactory.init();
	});

})(jQuery);
