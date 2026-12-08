/* Scores list rows that have no SEO score yet by running the same checks as the SEO box, then saves them. */
(function () {
	'use strict';

	var cfg = window.KUFI_SEO_LIST;
	var cells = Array.prototype.slice.call(document.querySelectorAll('[data-kufi-seo-score]'));
	if (!cfg || !window.KUFI_SEO || !cells.length) return;

	var byId = {};
	cells.forEach(function (c) { byId[c.dataset.kufiSeoScore] = c; });

	fetch(cfg.rest + 'score?ids=' + Object.keys(byId).join(','), { credentials: 'same-origin', headers: { 'X-WP-Nonce': cfg.nonce } })
		.then(function (r) { if (!r.ok) throw new Error(r.status); return r.json(); })
		.then(function (rows) {
			rows.forEach(function (row) {
				var cell = byId[row.config.post.id];
				window.KUFI_SEO.mount(document.createElement('div'), row.config, {
					builder: row.builder,
					getContent: function () { return { html: row.html, title: row.config.post.title, slug: row.config.post.slug }; },
					onSaved: function (meta) {
						var n = parseInt(meta.score, 10) || 0;
						if (!cell || !n) return;
						cell.textContent = String(n);
						cell.className = 'kufi-seo-pill kufi-seo-pill--' + (n >= 80 ? 'good' : n >= 50 ? 'ok' : 'bad');
					}
				});
			});
		})
		.catch(function () {});
})();
