/* SEO box: snippet preview, fields and live checks. Mounted by wp-editor.js (post edit screens) and builder.js (Kufi builder). */
(function () {
	'use strict';

	var A = window.KUFI_SEO_Analysis;
	var stores = {};

	function h(tag, props) {
		var el = document.createElement(tag);
		if (props) {
			Object.keys(props).forEach(function (k) {
				var v = props[k];
				if (v === null || v === undefined || v === false) return;
				if (k === 'class') el.className = v;
				else if (k === 'text') el.textContent = v;
				else if (k === 'html') el.innerHTML = v; // Static SVG strings only.
				else if (k.slice(0, 2) === 'on') el.addEventListener(k.slice(2), v);
				else if (v === true) el.setAttribute(k, '');
				else el.setAttribute(k, v);
			});
		}
		for (var i = 2; i < arguments.length; i++) add(el, arguments[i]);
		return el;
	}
	function add(el, kid) {
		if (kid === null || kid === undefined || kid === false) return;
		if (Array.isArray(kid)) { kid.forEach(function (k) { add(el, k); }); return; }
		el.appendChild(kid instanceof Node ? kid : document.createTextNode(String(kid)));
	}
	function debounce(fn, ms) { var t; return function () { var a = arguments; clearTimeout(t); t = setTimeout(function () { fn.apply(null, a); }, ms); }; }
	function fmt(s, arg) { return String(s || '').replace(/%(\d+\$)?[sd]/, arg === undefined || arg === null ? '' : String(arg)).replace('%%', '%'); }

	var ICON = {
		good: '<svg viewBox="0 0 20 20"><circle cx="10" cy="10" r="9"/><path d="m6 10.5 2.5 2.5L14 7.5"/></svg>',
		ok: '<svg viewBox="0 0 20 20"><circle cx="10" cy="10" r="9"/><path d="M10 6v5M10 14h.01"/></svg>',
		bad: '<svg viewBox="0 0 20 20"><circle cx="10" cy="10" r="9"/><path d="m7 7 6 6M13 7l-6 6"/></svg>',
		none: '<svg viewBox="0 0 20 20"><circle cx="10" cy="10" r="9"/><path d="M7 10h6"/></svg>',
		x: '<svg viewBox="0 0 20 20"><path d="m6 6 8 8M14 6l-8 8"/></svg>',
		desktop: '<svg viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="12" rx="2"/><path d="M8.5 20h7M12 16v4"/></svg>',
		mobile: '<svg viewBox="0 0 24 24"><rect x="7" y="3" width="10" height="18" rx="2"/><path d="M11 18h2"/></svg>',
		image: '<svg viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="9" cy="10" r="2"/><path d="m21 17-5-5-9 8"/></svg>',
		globe: '<svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a14 14 0 0 1 0 18M12 3a14 14 0 0 0 0 18"/></svg>'
	};

	function fill(tpl, vars) {
		var out = String(tpl || '').replace(/\{([a-z_]+)\}/g, function (m, k) { return vars[k] !== undefined ? vars[k] : ''; });
		var sep = vars.sep || '';
		out = out.replace(/\s+/g, ' ');
		if (sep) {
			var s = sep.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
			out = out.replace(new RegExp('(' + s + '\\s*){2,}', 'g'), sep + ' ').replace(new RegExp('^\\s*' + s + '\\s*|\\s*' + s + '\\s*$', 'g'), '');
		}
		return out.trim();
	}

	function excerpt(html, limit) {
		var d = document.createElement('div');
		d.innerHTML = String(html || '').replace(/<(script|style|svg|noscript)[\s\S]*?<\/\1>/gi, ' ');
		Array.prototype.forEach.call(d.querySelectorAll('h1,h2,h3,nav,button,.kufi-ui,.kufi-empty,[data-kufi-empty],figure figcaption'), function (n) { n.remove(); });
		var p = Array.prototype.map.call(d.querySelectorAll('p'), function (x) { return x.textContent.trim(); }).filter(function (t) { return t.split(/\s+/).length > 5; });
		var text = (p.length ? p.join(' ') : d.textContent).replace(/\s+/g, ' ').trim();
		if (text.length <= limit) return text;
		var cut = text.slice(0, limit), sp = cut.lastIndexOf(' ');
		return (sp > limit * 0.6 ? cut.slice(0, sp) : cut).replace(/[ ,.;:–-]+$/, '') + '…';
	}

	function truncatePx(text, px, font) {
		if (A.textWidth(text, font) <= px) return text;
		var lo = 0, hi = text.length;
		while (lo < hi) { var mid = (lo + hi + 1) >> 1; if (A.textWidth(text.slice(0, mid) + ' …', font) <= px) lo = mid; else hi = mid - 1; }
		var cut = text.slice(0, lo), sp = cut.lastIndexOf(' ');
		return (sp > lo * 0.7 ? cut.slice(0, sp) : cut) + ' …';
	}

	/**
	 * Mount the box.
	 * opts: getContent() => {html, title, slug}, subscribe(fn), builder (bool), fieldsEl (hidden inputs host), onSaved(meta)
	 */
	function mount(root, cfg, opts) {
		var T = cfg.i18n;
		var id = cfg.post.id;
		var st = stores[id] || (stores[id] = { meta: Object.assign({}, cfg.meta), saved: JSON.stringify(cfg.meta), kwNote: null, kwChecked: '' });
		var mode = 'simple', tab = 'search', device = 'desktop', showAll = false;
		try { mode = localStorage.getItem('kufi_seo_mode') || 'simple'; device = localStorage.getItem('kufi_seo_device') || 'desktop'; } catch (e) { /* storage off */ }
		var content = { html: '', title: cfg.post.title, slug: cfg.post.slug };
		var result = null;
		var dom = {};

		function vars() {
			return Object.assign({}, cfg.vars, { title: content.title || cfg.post.title, excerpt: autoDesc(), page: '' });
		}
		function autoDesc() { return excerpt(content.html, 155); }
		function effTitle() { return fill(st.meta.title || cfg.tpl.title || '{title} {sep} {site}', vars()); }
		function effDesc() {
			if (st.meta.desc) return { text: fill(st.meta.desc, vars()), auto: false };
			if (cfg.tpl.desc) { var t = fill(cfg.tpl.desc, vars()); if (t) return { text: t, auto: false }; }
			return { text: autoDesc(), auto: true };
		}
		function keywords() { return String(st.meta.keywords || '').split(',').map(function (k) { return k.trim(); }).filter(Boolean); }

		var saveTimer = null;
		function changed() {
			writeFields();
			if (JSON.stringify(st.meta) === st.saved) return;
			clearTimeout(saveTimer);
			setStatus(T.saving);
			saveTimer = setTimeout(save, 900);
		}
		function save() {
			var body = JSON.stringify({ meta: st.meta });
			fetch(cfg.rest + 'post/' + id, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': cfg.nonce }, body: body })
				.then(function (r) { if (!r.ok) throw new Error(r.status); return r.json(); })
				.then(function () { st.saved = JSON.stringify(st.meta); setStatus(T.saved); if (opts.onSaved) opts.onSaved(st.meta); })
				.catch(function () { setStatus(''); });
		}
		function setStatus(t) { if (dom.status) { dom.status.textContent = t; dom.status.classList.toggle('is-on', !!t); } }
		function writeFields() {
			if (!opts.fieldsEl) return;
			opts.fieldsEl.innerHTML = '';
			Object.keys(st.meta).forEach(function (k) {
				opts.fieldsEl.appendChild(h('input', { type: 'hidden', name: 'kufi-seo[' + k + ']', value: String(st.meta[k] === null || st.meta[k] === undefined ? '' : st.meta[k]) }));
			});
		}
		function set(k, v) { st.meta[k] = v; changed(); }

		function field(label, input, help, extra) {
			return h('div', { class: 'kufi-seo-field' }, h('label', { class: 'kufi-seo-label' }, h('span', { text: label }), extra || null), input, help ? h('p', { class: 'kufi-seo-help', text: help }) : null);
		}
		function toggle(key, label, help) {
			var cb = h('input', { type: 'checkbox', onchange: function () { set(key, cb.checked ? '1' : ''); if (key === 'noindex') update(); } });
			cb.checked = st.meta[key] === '1';
			return h('div', { class: 'kufi-seo-field' }, h('label', { class: 'kufi-seo-switch' }, cb, h('span', { class: 'kufi-seo-switch__ui' }), h('span', { class: 'kufi-seo-switch__label', text: label })), help ? h('p', { class: 'kufi-seo-help', text: help }) : null);
		}
		function meter() { return h('div', { class: 'kufi-seo-meter' }, h('span', { class: 'kufi-seo-meter__track' }, h('span', { class: 'kufi-seo-meter__bar' })), h('span', { class: 'kufi-seo-meter__text' })); }
		function setMeter(m, px, min, max, emptyText) {
			var bar = m.firstChild.firstChild, txt = m.lastChild;
			var pct = Math.min(100, Math.round(px / max * 100));
			var cls = px === 0 ? 'none' : px > max ? 'bad' : px < min ? 'ok' : 'good';
			bar.style.width = (px === 0 ? 0 : Math.max(4, pct)) + '%';
			m.className = 'kufi-seo-meter is-' + cls;
			txt.textContent = px === 0 ? (emptyText || '') : cls === 'bad' ? T.tooLong : cls === 'ok' ? T.tooShort : T.good;
		}

		function chips() {
			var wrap = h('div', { class: 'kufi-seo-chips' });
			var input = h('input', { type: 'text', class: 'kufi-seo-chips__input', placeholder: keywords().length ? '' : T.kwPlaceholder, 'aria-label': T.keywords });
			function draw() {
				Array.prototype.slice.call(wrap.querySelectorAll('.kufi-seo-chip')).forEach(function (c) { c.remove(); });
				keywords().forEach(function (k, i) {
					wrap.insertBefore(h('span', { class: 'kufi-seo-chip' + (i === 0 ? ' is-main' : '') }, h('span', { text: k }),
						h('button', { type: 'button', class: 'kufi-seo-chip__x', 'aria-label': T.remove + ' ' + k, html: ICON.x, onclick: function () {
							var list = keywords(); list.splice(i, 1); set('keywords', list.join(', ')); draw(); update(); checkKeyword();
						} })), input);
				});
				input.placeholder = keywords().length ? '' : T.kwPlaceholder;
				input.hidden = keywords().length >= 5;
			}
			function commit() {
				var v = input.value.replace(/,/g, ' ').trim();
				if (!v) return;
				var list = keywords();
				if (list.map(function (x) { return x.toLowerCase(); }).indexOf(v.toLowerCase()) === -1 && list.length < 5) list.push(v);
				input.value = '';
				set('keywords', list.join(', '));
				draw(); update(); checkKeyword();
			}
			input.addEventListener('keydown', function (e) {
				if (e.key === 'Enter' || e.key === ',') { e.preventDefault(); commit(); }
				else if (e.key === 'Backspace' && !input.value && keywords().length) { var list = keywords(); list.pop(); set('keywords', list.join(', ')); draw(); update(); checkKeyword(); }
			});
			input.addEventListener('blur', commit);
			wrap.addEventListener('click', function (e) { if (e.target === wrap) input.focus(); });
			wrap.appendChild(input);
			draw();
			return wrap;
		}

		var checkKeyword = debounce(function () {
			var kw = keywords()[0] || '';
			if (!kw) { st.kwNote = null; drawKwNote(); return; }
			if (kw === st.kwChecked) { drawKwNote(); return; }
			st.kwChecked = kw;
			fetch(cfg.rest + 'keyword?kw=' + encodeURIComponent(kw) + '&exclude=' + id, { credentials: 'same-origin', headers: { 'X-WP-Nonce': cfg.nonce } })
				.then(function (r) { return r.ok ? r.json() : []; })
				.then(function (list) { st.kwNote = list; drawKwNote(); })
				.catch(function () { st.kwNote = null; });
		}, 600);
		function drawKwNote() {
			if (!dom.kwNote) return;
			dom.kwNote.innerHTML = '';
			var list = st.kwNote;
			if (!list) { dom.kwNote.hidden = true; return; }
			dom.kwNote.hidden = false;
			if (!list.length) { dom.kwNote.className = 'kufi-seo-kwnote is-good'; dom.kwNote.textContent = T.notUsed; return; }
			dom.kwNote.className = 'kufi-seo-kwnote is-ok';
			var parts = String(T.usedOn).split('%s');
			add(dom.kwNote, parts[0]);
			list.forEach(function (p, i) { add(dom.kwNote, h('a', { href: p.edit, target: '_blank', rel: 'noopener', text: p.title || ('#' + p.id) })); if (i < list.length - 1) add(dom.kwNote, ', '); });
			add(dom.kwNote, parts[1] || '');
		}

		function serp() {
			dom.serp = h('div', { class: 'kufi-seo-serp' });
			dom.serpSite = h('div', { class: 'kufi-seo-serp__site' });
			dom.serpTitle = h('div', { class: 'kufi-seo-serp__title' });
			dom.serpDesc = h('div', { class: 'kufi-seo-serp__desc' });
			add(dom.serp, [dom.serpSite, dom.serpTitle, dom.serpDesc]);
			var seg = h('div', { class: 'kufi-seo-seg', role: 'group', 'aria-label': T.preview }, ['desktop', 'mobile'].map(function (d) {
				return h('button', { type: 'button', class: 'kufi-seo-seg__btn' + (device === d ? ' is-on' : ''), 'aria-pressed': device === d ? 'true' : 'false', title: T[d], 'aria-label': T[d], html: ICON[d], onclick: function () {
					device = d; try { localStorage.setItem('kufi_seo_device', d); } catch (e) { /* ignore */ }
					Array.prototype.forEach.call(seg.children, function (b) { var on = b.title === T[d]; b.classList.toggle('is-on', on); b.setAttribute('aria-pressed', on ? 'true' : 'false'); });
					update();
				} });
			}));
			return h('div', { class: 'kufi-seo-block' }, h('div', { class: 'kufi-seo-block__head' }, h('span', { class: 'kufi-seo-block__title', text: T.preview }), seg), dom.serp);
		}

		function social() {
			dom.og = h('div', { class: 'kufi-seo-og' });
			dom.ogImg = h('div', { class: 'kufi-seo-og__img' });
			dom.ogHost = h('div', { class: 'kufi-seo-og__host' });
			dom.ogTitle = h('div', { class: 'kufi-seo-og__title' });
			dom.ogDesc = h('div', { class: 'kufi-seo-og__desc' });
			add(dom.og, [dom.ogImg, h('div', { class: 'kufi-seo-og__body' }, dom.ogHost, dom.ogTitle, dom.ogDesc)]);
			var t = h('input', { type: 'text', class: 'kufi-seo-input', value: st.meta.og_title || '', oninput: function () { set('og_title', t.value); update(); } });
			var d = h('textarea', { class: 'kufi-seo-input', rows: '2', oninput: function () { set('og_desc', d.value); update(); } });
			d.value = st.meta.og_desc || '';
			var thumb = h('div', { class: 'kufi-seo-pick__thumb' });
			var clear = h('button', { type: 'button', class: 'kufi-seo-link', text: T.remove, onclick: function () { set('og_image', 0); cfg.images.og = ''; update(); } });
			var pick = h('button', { type: 'button', class: 'kufi-seo-btn', onclick: function () {
				if (!window.wp || !wp.media) return;
				var frame = wp.media({ title: T.ogImage, button: { text: T.useImage }, library: { type: 'image' }, multiple: false });
				frame.on('select', function () {
					var a = frame.state().get('selection').first().toJSON();
					cfg.images.og = (a.sizes && (a.sizes.medium_large || a.sizes.large || a.sizes.full) || a).url;
					set('og_image', a.id); update();
				});
				frame.open();
			} }, h('span', { html: ICON.image }), T.chooseImage);
			dom.ogClear = clear;
			dom.ogThumb = thumb;
			return [
				h('div', { class: 'kufi-seo-block' }, dom.og),
				h('p', { class: 'kufi-seo-help', text: T.sameAsSearch }),
				field(T.ogTitle, t),
				field(T.ogDesc, d),
				field(T.ogImage, h('div', { class: 'kufi-seo-pick' }, thumb, pick, clear), T.ogImageHelp)
			];
		}

		function advanced() {
			var canon = h('input', { type: 'url', class: 'kufi-seo-input', value: st.meta.canonical || '', placeholder: cfg.post.url, oninput: function () { set('canonical', canon.value.trim()); } });
			var sel = h('select', { class: 'kufi-seo-input', onchange: function () { set('schema', sel.value); } },
				h('option', { value: '', text: T.schemaDefault + ' (' + (cfg.schema.types[cfg.schema.default] || cfg.schema.default) + ')' }),
				Object.keys(cfg.schema.types).map(function (k) { return h('option', { value: k, text: cfg.schema.types[k] }); }));
			sel.value = st.meta.schema || '';
			var crumb = h('input', { type: 'text', class: 'kufi-seo-input', value: st.meta.crumb || '', placeholder: content.title || cfg.post.title, oninput: function () { set('crumb', crumb.value); } });
			return [
				toggle('noindex', T.noindex, T.noindexHelp),
				toggle('nofollow', T.nofollow),
				field(T.canonical, canon, T.canonicalHelp),
				field(T.schemaType, sel),
				field(T.crumb, crumb, T.crumbHelp)
			];
		}

		function translations() {
			var tr = cfg.translate;
			if (!tr || !tr.from.length) return null;
			if (!tr.rest) return h('p', { class: 'kufi-seo-tr' }, h('a', { href: tr.pricing, target: '_blank', rel: 'noopener', text: T.trUpsell }));
			dom.trNote = h('p', { class: 'kufi-seo-help', hidden: true });
			var btns = tr.from.map(function (l) {
				return h('button', { type: 'button', class: 'kufi-seo-btn', text: fmt(tr.text.from, l.name), onclick: function () {
					if (!window.confirm(fmt(tr.text.confirm, l.name))) return;
					btns.forEach(function (b) { b.disabled = true; });
					clearTimeout(saveTimer);
					setStatus(tr.text.working);
					fetch(tr.rest + id, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': cfg.nonce }, body: JSON.stringify({ from: l.id }) })
						.then(function (r) { return r.json().then(function (d) { return { ok: r.ok, d: d }; }); })
						.then(function (res) {
							if (res.ok) {
								st.meta = Object.assign({}, res.d.meta);
								st.saved = JSON.stringify(st.meta);
								build(); update(); writeFields();
							}
							setStatus(res.ok ? tr.text.done : '');
							note(res.d.message);
						})
						.catch(function (e) { setStatus(''); note(e.message); });
				} });
			});
			function note(msg) {
				btns.forEach(function (b) { b.disabled = false; });
				dom.trNote.textContent = msg || '';
				dom.trNote.hidden = !msg;
			}
			return h('div', { class: 'kufi-seo-tr' }, btns, dom.trNote);
		}

		function build() {
			root.innerHTML = '';
			root.classList.add('kufi-seo');
			root.classList.toggle('kufi-seo--compact', !!(opts.builder || opts.compact));
			dom.ring = h('div', { class: 'kufi-seo-ring', role: 'img', title: T.score }, h('span', { class: 'kufi-seo-ring__num' }));
			dom.kwNote = h('p', { class: 'kufi-seo-kwnote', hidden: true });
			dom.status = h('span', { class: 'kufi-seo-status', 'aria-live': 'polite' });
			var modeSeg = h('div', { class: 'kufi-seo-seg kufi-seo-mode', role: 'group' }, [['simple', T.simple], ['all', T.all]].map(function (m) {
				return h('button', { type: 'button', class: 'kufi-seo-seg__btn kufi-seo-seg__btn--text' + (mode === m[0] ? ' is-on' : ''), 'aria-pressed': mode === m[0] ? 'true' : 'false', text: m[1], onclick: function () {
					mode = m[0]; try { localStorage.setItem('kufi_seo_mode', mode); } catch (e) { /* ignore */ }
					if (mode === 'simple') tab = 'search';
					build(); update();
				} });
			}));
			var head = h('div', { class: 'kufi-seo-head' }, dom.ring,
				h('div', { class: 'kufi-seo-head__main' },
					h('div', { class: 'kufi-seo-label' }, h('span', { text: T.keywords }), dom.status),
					chips(),
					h('p', { class: 'kufi-seo-help', text: T.kwHelp }),
					dom.kwNote));
			var notices = h('div', { class: 'kufi-seo-notices' });
			if (cfg.conflict) notices.appendChild(h('p', { class: 'kufi-seo-notice is-bad', text: fmt(T.conflict, cfg.conflict) }));
			if (cfg.site.hidden) notices.appendChild(h('p', { class: 'kufi-seo-notice is-ok', text: T.siteHidden }));
			if (cfg.typeHidden) notices.appendChild(h('p', { class: 'kufi-seo-notice is-ok' }, T.typeHidden + ' ', h('a', { href: cfg.settings, target: '_blank', rel: 'noopener', text: '→' })));
			dom.hiddenNote = h('p', { class: 'kufi-seo-notice is-ok', text: T.isHidden, hidden: true });
			notices.appendChild(dom.hiddenNote);

			var tabs = null;
			var panes = {};
			if (mode === 'all') {
				tabs = h('div', { class: 'kufi-seo-tabs', role: 'tablist' }, [['search', T.search], ['social', T.social], ['advanced', T.advanced]].map(function (t) {
					return h('button', { type: 'button', role: 'tab', class: 'kufi-seo-tab' + (tab === t[0] ? ' is-on' : ''), 'aria-selected': tab === t[0] ? 'true' : 'false', text: t[1], onclick: function () {
						tab = t[0];
						Array.prototype.forEach.call(tabs.children, function (b, i) { var on = ['search', 'social', 'advanced'][i] === tab; b.classList.toggle('is-on', on); b.setAttribute('aria-selected', on ? 'true' : 'false'); });
						Object.keys(panes).forEach(function (k) { panes[k].hidden = k !== tab; });
						update();
					} });
				}));
			}
			var title = h('input', { type: 'text', class: 'kufi-seo-input', value: st.meta.title || '', placeholder: fill(cfg.tpl.title || '{title} {sep} {site}', vars()), oninput: function () { set('title', title.value); update(); } });
			dom.titleInput = title;
			var tokens = h('span', { class: 'kufi-seo-tokens' }, ['{title}', '{sep}', '{site}', '{category}', '{year}'].map(function (tok) {
				if (tok === '{category}' && !cfg.vars.category) return null;
				return h('button', { type: 'button', class: 'kufi-seo-token', text: tok, onclick: function () {
					var v = title.value || cfg.tpl.title || '';
					var pos = title.selectionStart === null || !title.value ? v.length : title.selectionStart;
					title.value = (v.slice(0, pos) + (pos && v[pos - 1] !== ' ' ? ' ' : '') + tok + ' ' + v.slice(pos)).replace(/\s+/g, ' ').trim();
					set('title', title.value); update(); title.focus();
				} });
			}));
			var desc = h('textarea', { class: 'kufi-seo-input', rows: '3', placeholder: '', oninput: function () { set('desc', desc.value); update(); } });
			desc.value = st.meta.desc || '';
			dom.descInput = desc;
			dom.titleMeter = meter();
			dom.descMeter = meter();
			dom.checks = h('div', { class: 'kufi-seo-checks' });
			panes.search = h('div', { class: 'kufi-seo-pane' },
				serp(),
				field(T.title, title),
				mode === 'all' ? h('p', { class: 'kufi-seo-help' }, T.titleHelp + ' ', tokens) : null,
				dom.titleMeter,
				field(T.desc, desc, T.descHelp),
				dom.descMeter,
				dom.checks,
				mode === 'simple' ? toggle('noindex', T.noindex) : null,
				translations()
			);
			if (mode === 'all') {
				panes.social = h('div', { class: 'kufi-seo-pane', hidden: tab !== 'social' }, social());
				panes.advanced = h('div', { class: 'kufi-seo-pane', hidden: tab !== 'advanced' }, advanced());
				panes.search.hidden = tab !== 'search';
			}
			add(root, [
				h('div', { class: 'kufi-seo-top' }, h('strong', { class: 'kufi-seo-top__title', text: T.seo }), modeSeg),
				head, notices, tabs, panes.search, panes.social || null, panes.advanced || null
			]);
			drawKwNote();
		}

		function drawChecks() {
			var box = dom.checks;
			box.innerHTML = '';
			if (!result) return;
			var order = { bad: 0, ok: 1, good: 2, none: 3 };
			var list = result.checks.slice();
			function row(c) {
				var text = fmt(T[c.key], c.arg);
				return h('li', { class: 'kufi-seo-check is-' + c.status }, h('span', { class: 'kufi-seo-check__icon', html: ICON[c.status] || ICON.none }), h('span', { text: text }));
			}
			if (mode === 'simple' && !showAll) {
				var fixes = list.filter(function (c) { return c.status === 'bad' || c.status === 'ok' || c.status === 'none'; })
					.sort(function (a, b) { return (order[a.status] - order[b.status]) || (b.weight - a.weight); }).slice(0, 3);
				box.appendChild(h('div', { class: 'kufi-seo-block__head' }, h('span', { class: 'kufi-seo-block__title', text: T.topFixes })));
				box.appendChild(fixes.length ? h('ul', { class: 'kufi-seo-list' }, fixes.map(row)) : h('p', { class: 'kufi-seo-allgood', text: T.allGood }));
				box.appendChild(h('button', { type: 'button', class: 'kufi-seo-link', text: T.showAll, onclick: function () { showAll = true; drawChecks(); } }));
				return;
			}
			[['seo', T.grpSeo], ['read', T.grpRead], ['ai', T.grpAi]].forEach(function (g) {
				var items = list.filter(function (c) { return c.group === g[0]; }).sort(function (a, b) { return order[a.status] - order[b.status]; });
				if (!items.length) return;
				var bad = items.filter(function (c) { return c.status === 'bad'; }).length, ok = items.filter(function (c) { return c.status === 'ok'; }).length;
				var details = h('details', { class: 'kufi-seo-group', open: g[0] === 'seo' || bad > 0 ? true : null },
					h('summary', null, h('span', { text: g[1] }), h('span', { class: 'kufi-seo-group__count' },
						bad ? h('span', { class: 'is-bad', text: String(bad) }) : null,
						ok ? h('span', { class: 'is-ok', text: String(ok) }) : null,
						!bad && !ok ? h('span', { class: 'is-good', html: ICON.good }) : null)),
					h('ul', { class: 'kufi-seo-list' }, items.map(row)));
				box.appendChild(details);
			});
		}

		function update() {
			var title = effTitle();
			var d = effDesc();
			var url = cfg.post.url || cfg.site.home;
			var path = url.replace(/^https?:\/\/[^\/]+/, '').replace(/\/$/, '');
			var crumbs = cfg.site.host + (path ? ' › ' + path.split('/').filter(Boolean).map(decodeURIComponent).join(' › ') : '');
			var px = device === 'mobile' ? 0.86 : 1;
			dom.serp.className = 'kufi-seo-serp is-' + device;
			dom.serpSite.innerHTML = '';
			add(dom.serpSite, [
				h('span', { class: 'kufi-seo-serp__fav' }, cfg.site.favicon ? h('img', { src: cfg.site.favicon, alt: '' }) : h('span', { html: ICON.globe })),
				h('span', { class: 'kufi-seo-serp__name' }, h('span', { text: cfg.site.name }), h('span', { class: 'kufi-seo-serp__url', text: crumbs }))
			]);
			dom.serpTitle.textContent = truncatePx(title, A.TITLE_MAX * px, '20px Arial');
			dom.serpDesc.textContent = d.text ? truncatePx(d.text, A.DESC_MAX * (device === 'mobile' ? 0.9 : 1), '14px Arial') : '';
			dom.serpDesc.classList.toggle('is-empty', !d.text);
			if (!d.text) dom.serpDesc.textContent = T.descEmpty;
			if (dom.descInput) dom.descInput.placeholder = d.auto ? d.text : '';
			if (dom.titleInput) dom.titleInput.placeholder = fill(cfg.tpl.title || '{title} {sep} {site}', vars());
			setMeter(dom.titleMeter, A.textWidth(title, '20px Arial'), A.TITLE_MIN, A.TITLE_MAX);
			setMeter(dom.descMeter, st.meta.desc || !d.auto ? A.textWidth(d.text, '14px Arial') : 0, A.DESC_MIN, A.DESC_MAX, T.descEmpty);
			if (dom.og) {
				var img = cfg.images.og || cfg.images.featured || cfg.images.default;
				dom.ogImg.innerHTML = '';
				dom.ogImg.appendChild(img ? h('img', { src: img, alt: '' }) : h('span', { html: ICON.image }));
				dom.ogHost.textContent = cfg.site.host.toUpperCase();
				dom.ogTitle.textContent = st.meta.og_title ? fill(st.meta.og_title, vars()) : title;
				dom.ogDesc.textContent = st.meta.og_desc ? fill(st.meta.og_desc, vars()) : d.text;
				dom.ogThumb.innerHTML = '';
				if (cfg.images.og) dom.ogThumb.appendChild(h('img', { src: cfg.images.og, alt: '' }));
				dom.ogClear.hidden = !cfg.images.og;
			}
			dom.hiddenNote.hidden = st.meta.noindex !== '1';
			result = A.run({
				html: content.html,
				title: title,
				desc: d.text,
				descAuto: d.auto && !st.meta.desc,
				slug: content.slug || cfg.post.slug,
				keywords: keywords(),
				host: cfg.site.host,
				isFront: cfg.post.isFront,
				isPost: cfg.post.isPost,
				modified: cfg.post.modified,
				builder: !!opts.builder
			});
			var num = dom.ring.querySelector('.kufi-seo-ring__num');
			var score = result.score;
			var cls = score >= 80 ? 'good' : score >= 50 ? 'ok' : 'bad';
			dom.ring.className = 'kufi-seo-ring is-' + cls;
			dom.ring.style.setProperty('--p', score);
			dom.ring.setAttribute('aria-label', T.score + ': ' + score);
			num.textContent = String(score);
			if (String(st.meta.score) !== String(score)) { st.meta.score = score; changed(); }
			drawChecks();
		}

		function refresh() {
			var c = opts.getContent() || {};
			content.html = c.html || '';
			if (c.title !== undefined) content.title = c.title;
			if (c.slug !== undefined) content.slug = c.slug;
			update();
		}

		build();
		refresh();
		checkKeyword();
		writeFields();
		if (opts.subscribe) opts.subscribe(debounce(refresh, 700));
		return { refresh: refresh };
	}

	window.KUFI_SEO = { mount: mount };
})();
