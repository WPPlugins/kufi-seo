/* Mounts the SEO box: a sidebar in the block editor, the meta box in the classic editor. */
(function () {
	'use strict';

	var cfg = window.KUFI_SEO_CONFIG;
	if (!cfg || !window.KUFI_SEO) return;

	var block = !!(window.wp && wp.data && wp.plugins && wp.data.select('core/editor') && document.body.classList.contains('block-editor-page'));
	var current = null;

	function classicContent() {
		var ed = window.tinymce && tinymce.get && tinymce.get('content');
		if (ed && !ed.isHidden()) return ed.getContent();
		var ta = document.getElementById('content');
		return ta ? ta.value : '';
	}

	function getContent() {
		if (block) {
			var sel = wp.data.select('core/editor');
			return { html: sel.getEditedPostContent() || '', title: sel.getEditedPostAttribute('title') || '', slug: sel.getEditedPostAttribute('slug') || '' };
		}
		var t = document.getElementById('title');
		var slug = document.getElementById('editable-post-name-full') || document.getElementById('post_name');
		return { html: classicContent(), title: t ? t.value : cfg.post.title, slug: slug ? (slug.value || slug.textContent) : cfg.post.slug };
	}

	var refresh = (function () { var t; return function () { clearTimeout(t); t = setTimeout(function () { if (current) current.refresh(); }, 700); }; })();

	if (!block) {
		var root = document.getElementById('kufi-seo-app');
		if (!root) return;
		current = window.KUFI_SEO.mount(root, cfg, { getContent: getContent, fieldsEl: document.getElementById('kufi-seo-fields') });
		document.addEventListener('input', function (e) { if (e.target && (e.target.id === 'title' || e.target.id === 'content')) refresh(); });
		var tries = 0, timer = setInterval(function () {
			var ed = window.tinymce && tinymce.get && tinymce.get('content');
			if (ed) { ed.on('keyup change SetContent', refresh); clearInterval(timer); }
			if (++tries > 40) clearInterval(timer);
		}, 250);
		return;
	}

	var el = wp.element.createElement;
	var Sidebar = (wp.editor && wp.editor.PluginSidebar) || (wp.editPost && wp.editPost.PluginSidebar);
	var MenuItem = (wp.editor && wp.editor.PluginSidebarMoreMenuItem) || (wp.editPost && wp.editPost.PluginSidebarMoreMenuItem);
	var DocPanel = (wp.editor && wp.editor.PluginDocumentSettingPanel) || (wp.editPost && wp.editPost.PluginDocumentSettingPanel);
	if (!Sidebar) return;

	// The full box lives in its own sidebar; this panel in the page settings shows where it is.
	function openSidebar() {
		var ui = wp.data.dispatch('core/interface');
		if (ui && ui.enableComplementaryArea) ui.enableComplementaryArea('core', 'kufi-seo/kufi-seo');
		else wp.data.dispatch('core/edit-post').openGeneralSidebar('kufi-seo/kufi-seo');
	}

	var icon = el('svg', { viewBox: '0 0 24 24', width: 24, height: 24, fill: 'none', stroke: 'currentColor', strokeWidth: 1.8, strokeLinecap: 'round' },
		el('circle', { cx: 11, cy: 11, r: 6.5 }), el('path', { d: 'm20 20-4.2-4.2M8.5 11l1.8 1.8 3.4-3.6' }));

	function Panel() {
		var ref = wp.element.useRef(null);
		wp.element.useEffect(function () {
			if (ref.current) current = window.KUFI_SEO.mount(ref.current, cfg, { getContent: getContent, compact: true });
			return function () { current = null; };
		}, []);
		return el('div', { ref: ref, className: 'kufi-seo-sidebar' });
	}

	wp.plugins.registerPlugin('kufi-seo', {
		icon: icon,
		render: function () {
			return el(wp.element.Fragment, null,
				MenuItem ? el(MenuItem, { target: 'kufi-seo', icon: icon }, cfg.i18n.seo) : null,
				DocPanel ? el(DocPanel, { name: 'kufi-seo-panel', title: cfg.i18n.seo, className: 'kufi-seo-docpanel' },
					el('p', null, cfg.i18n.panelText),
					el('button', { type: 'button', className: 'components-button is-secondary', onClick: openSidebar }, cfg.i18n.panelOpen)) : null,
				el(Sidebar, { name: 'kufi-seo', title: cfg.i18n.seo, icon: icon }, el(Panel)));
		}
	});

	var last = '', lastBlocks = null;
	wp.data.subscribe(function () {
		var sel = wp.data.select('core/editor');
		var be = wp.data.select('core/block-editor');
		var blocks = be ? be.getBlocks() : null;
		var key = (sel.getEditedPostAttribute('title') || '') + '|' + (sel.getEditedPostAttribute('slug') || '');
		if (key !== last || blocks !== lastBlocks) { last = key; lastBlocks = blocks; refresh(); }
	});
})();
