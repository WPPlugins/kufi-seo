/* Kufi SEO admin: show/hide dependent fields, confirmations, importer. */
(function () {
	'use strict';
	var A = window.KUFI_SEO_ADMIN || {};

	function valueOf(name) {
		var els = document.querySelectorAll('[name="kufi-seo[' + name.split('.').join('][') + ']"]');
		var v = '';
		Array.prototype.forEach.call(els, function (el) {
			if (el.type === 'radio') { if (el.checked) v = el.value; }
			else if (el.type === 'checkbox') { if (el.checked) v = el.value; }
			else if (el.type !== 'hidden' || !v) v = el.value;
		});
		return v;
	}
	function applyShow() {
		Array.prototype.forEach.call(document.querySelectorAll('[data-kufi-seo-show]'), function (el) {
			var rule = el.getAttribute('data-kufi-seo-show');
			var parts = rule.split('=');
			var v = valueOf(parts[0]);
			el.hidden = parts.length > 1 ? v !== parts[1] : !(v && v !== '0');
		});
	}
	document.addEventListener('change', applyShow);
	applyShow();

	document.addEventListener('click', function (e) {
		var btn = e.target.closest('[data-kufi-seo-confirm]');
		if (btn && !window.confirm(A.confirm)) e.preventDefault();
		var all = e.target.closest('[data-kufi-seo-all]');
		if (all) {
			Array.prototype.forEach.call(all.closest('table').querySelectorAll('tbody input[type=checkbox]'), function (c) { c.checked = all.checked; });
		}
		var run = e.target.closest('[data-kufi-seo-run]');
		if (run) runImport(run.closest('[data-kufi-seo-import]'), run);
	});

	function runImport(box, btn) {
		var src = box.getAttribute('data-kufi-seo-import');
		var overwrite = box.querySelector('[data-kufi-seo-overwrite]').checked;
		var status = box.querySelector('.kufi-seo-import__status');
		var total = 0;
		btn.disabled = true;
		status.className = 'kufi-seo-import__status';
		status.textContent = A.running;
		function step(offset) {
			fetch(A.rest + 'import', {
				method: 'POST',
				credentials: 'same-origin',
				headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': A.nonce },
				body: JSON.stringify({ source: src, offset: offset, overwrite: overwrite })
			}).then(function (r) {
				return r.json().then(function (j) { if (!r.ok) throw new Error(j && j.message || r.status); return j; });
			}).then(function (j) {
				total += j.imported || 0;
				if (j.done) {
					status.className = 'kufi-seo-import__status is-good';
					status.textContent = String(A.done).replace('%d', total);
					btn.disabled = false;
				} else {
					status.textContent = A.running + ' ' + j.next;
					step(j.next);
				}
			}).catch(function (err) {
				status.className = 'kufi-seo-import__status is-bad';
				status.textContent = String(A.failed).replace('%s', err.message);
				btn.disabled = false;
			});
		}
		step(0);
	}
})();
