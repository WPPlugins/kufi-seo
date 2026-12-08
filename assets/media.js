/* Image picker fields on settings and term screens. */
jQuery(function ($) {
	'use strict';
	$(document).on('click', '[data-kufi-seo-pick]', function (e) {
		e.preventDefault();
		var box = $(this).closest('[data-kufi-seo-media]');
		var frame = wp.media({ title: window.KUFI_SEO_MEDIA.title, button: { text: window.KUFI_SEO_MEDIA.button }, library: { type: 'image' }, multiple: false });
		frame.on('select', function () {
			var a = frame.state().get('selection').first().toJSON();
			var src = (a.sizes && (a.sizes.medium || a.sizes.full) || a).url;
			box.find('input[type=hidden]').val(a.id).trigger('change');
			box.find('img').attr('src', src).show();
			box.find('[data-kufi-seo-clear]').show();
		});
		frame.open();
	});
	$(document).on('click', '[data-kufi-seo-clear]', function (e) {
		e.preventDefault();
		var box = $(this).closest('[data-kufi-seo-media]');
		box.find('input[type=hidden]').val('').trigger('change');
		box.find('img').attr('src', '').hide();
		$(this).hide();
	});
});
