/* SEO panel in the Kufi builder. Reads the live canvas, saves through REST. */
(function () {
	'use strict';

	var cfg = window.KUFI_SEO_CONFIG;
	if (!cfg || !window.KUFI_SEO) return;

	var box = null;
	var icon = '<svg viewBox="0 0 24 24"><circle cx="11" cy="11" r="6.5"/><path d="m20 20-4.2-4.2M8.5 11l1.8 1.8 3.4-3.6"/></svg>';

	var panel = {
		id: 'seo',
		label: cfg.i18n.seo,
		icon: icon,
		render: function (api) {
			var el = document.createElement('div');
			el.className = 'kufi-pane kufi-seo-panel';
			box = window.KUFI_SEO.mount(el, cfg, {
				builder: true,
				getContent: function () {
					var doc = api.doc();
					var root = doc && doc.querySelector('[data-kufi-root]');
					return { html: root ? root.innerHTML : '', title: api.post().title || cfg.post.title };
				}
			});
			return el;
		}
	};

	document.addEventListener('kufi:rendered', function () { if (box) box.refresh(); });
	document.addEventListener('kufi:saved', function () { if (box) box.refresh(); });

	window.KUFI_EXT = window.KUFI_EXT || { panels: [] };
	window.KUFI_EXT.panels.push(panel);
	if (window.KUFI_EDITOR && typeof window.KUFI_EDITOR.addPanel === 'function') window.KUFI_EDITOR.addPanel(panel);
})();
