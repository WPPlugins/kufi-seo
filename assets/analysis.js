/* Content analysis for the SEO box. Pure functions: HTML and fields in, checks out. */
(function (root) {
	'use strict';

	var TITLE_MAX = 580, TITLE_MIN = 200, DESC_MAX = 920, DESC_MIN = 400;
	var ctx2d = null;

	function textWidth(text, font) {
		if (typeof document === 'undefined') return text.length * (font.indexOf('20px') === 0 ? 9.5 : 6.6);
		if (!ctx2d) ctx2d = document.createElement('canvas').getContext('2d');
		ctx2d.font = font;
		return ctx2d.measureText(text).width;
	}

	function fold(s) {
		return String(s || '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/[ً-ٰٟ]/g, '').replace(/\s+/g, ' ').trim();
	}

	function escapeRe(s) { return s.replace(/[.*+?^${}()|[\]\\]/g, '\\$&'); }

	function countIn(haystack, needle) {
		if (!needle) return 0;
		var re = new RegExp('(^|[^\\p{L}\\p{N}])' + escapeRe(needle) + '(?=$|[^\\p{L}\\p{N}])', 'gu');
		var m = fold(haystack).match(re);
		return m ? m.length : 0;
	}

	function has(haystack, needle) {
		if (countIn(haystack, needle) > 0) return true;
		// Every word of a multi-word keyword present, in any order (catches small word-order changes).
		var words = needle.split(' ').filter(function (w) { return w.length > 2; });
		if (words.length < 2) return false;
		return words.every(function (w) { return countIn(haystack, w) > 0; });
	}

	// WordPress stores non-Latin slugs percent-encoded.
	function safeDecode(s) {
		try { return decodeURIComponent(String(s || '')); } catch (e) { return String(s || ''); }
	}

	function slugify(s) {
		return fold(s).replace(/[^\p{L}\p{N}]+/gu, '-').replace(/^-+|-+$/g, '');
	}

	function parse(html) {
		var doc;
		if (typeof DOMParser !== 'undefined') {
			doc = new DOMParser().parseFromString('<body>' + (html || '') + '</body>', 'text/html');
		} else {
			return null;
		}
		var body = doc.body;
		Array.prototype.forEach.call(body.querySelectorAll('script,style,noscript,template,svg,[hidden],[aria-hidden="true"],.kufi-ui,.kufi-empty,[data-kufi-empty],.screen-reader-text'), function (n) { n.remove(); });
		return body;
	}

	function words(text) {
		var t = String(text || '').trim();
		if (!t) return [];
		return t.split(/\s+/u).filter(function (w) { return /[\p{L}\p{N}]/u.test(w); });
	}

	function sentences(text) {
		return String(text || '').split(/(?<=[.!?؟。！？])\s+|\n+/u).map(function (s) { return s.trim(); }).filter(function (s) { return words(s).length > 0; });
	}

	function blockText(el) { return (el.textContent || '').replace(/\s+/g, ' ').trim(); }

	/**
	 * Run all checks.
	 * input: html, title (rendered SEO title), desc (rendered description, may be ''), slug,
	 * keywords (array), host, isFront, isPost, modified (unix seconds), builder (bool).
	 */
	function run(input) {
		var body = parse(input.html);
		var checks = [];
		function add(id, group, status, key, arg, weight) {
			checks.push({ id: id, group: group, status: status, key: key, arg: arg, weight: weight === undefined ? 1 : weight });
		}
		var paragraphs = [], headings = [], text = '';
		var imgs = [], links = { internal: 0, external: 0 }, h1 = 0, lists = 0;
		if (body) {
			text = (body.innerText !== undefined && body.innerText) ? body.innerText : body.textContent;
			paragraphs = Array.prototype.map.call(body.querySelectorAll('p:not(.eyebrow), li > div.kufi-prose, .kufi-prose > div'), blockText).filter(function (t) { return words(t).length > 0; });
			if (!paragraphs.length) {
				paragraphs = String(body.textContent || '').split(/\n{2,}/).map(function (t) { return t.trim(); }).filter(Boolean);
			}
			headings = Array.prototype.map.call(body.querySelectorAll('h1,h2,h3,h4,h5,h6,summary,.kufi-acc__title'), function (h) { return { tag: h.tagName.toLowerCase(), text: blockText(h), el: h }; });
			h1 = body.querySelectorAll('h1').length;
			lists = body.querySelectorAll('ul li, ol li, table tr, dl dt').length;
			imgs = Array.prototype.map.call(body.querySelectorAll('img'), function (i) { return { alt: (i.getAttribute('alt') || '').trim(), src: i.getAttribute('src') || '' }; });
			Array.prototype.forEach.call(body.querySelectorAll('a[href]'), function (a) {
				var href = a.getAttribute('href') || '';
				if (/^(#|mailto:|tel:|javascript:)/i.test(href)) return;
				var m = href.match(/^https?:\/\/([^\/?#]+)/i);
				if (!m || (input.host && m[1].toLowerCase().replace(/^www\./, '') === String(input.host).toLowerCase().replace(/^www\./, ''))) links.internal++;
				else links.external++;
			});
		} else {
			text = String(input.html || '').replace(/<[^>]+>/g, ' ');
		}
		text = text.replace(/[ \t]+/g, ' ').trim();
		var allWords = words(text);
		var wc = allWords.length;
		var kws = (input.keywords || []).map(fold).filter(Boolean);
		var kw = kws[0] || '';
		var titleW = textWidth(input.title || '', '20px Arial');
		var descW = textWidth(input.desc || '', '14px Arial');

		if (!kw) {
			add('kw', 'seo', 'none', 'c_kw_none', null, 0);
		} else {
			var t = fold(input.title);
			if (t.indexOf(kw) === 0) add('kw_title', 'seo', 'good', 'c_kw_title_front', null, 2);
			else if (has(input.title, kw)) add('kw_title', 'seo', 'good', 'c_kw_title_ok', null, 2);
			else add('kw_title', 'seo', 'bad', 'c_kw_title_bad', null, 2);
			add('kw_desc', 'seo', input.desc && has(input.desc, kw) ? 'good' : 'ok', input.desc && has(input.desc, kw) ? 'c_kw_desc_ok' : 'c_kw_desc_bad');
			if (!input.isFront) {
				var slug = slugify(safeDecode(input.slug));
				var slugOk = slug.indexOf(slugify(kw)) !== -1 || kw.split(' ').filter(function (w) { return w.length > 2; }).every(function (w) { return slug.indexOf(slugify(w)) !== -1; });
				add('kw_slug', 'seo', slugOk ? 'good' : 'ok', slugOk ? 'c_kw_slug_ok' : 'c_kw_slug_bad');
			}
			var intro = paragraphs.slice(0, 2).join(' ');
			add('kw_intro', 'seo', has(intro, kw) ? 'good' : 'ok', has(intro, kw) ? 'c_kw_intro_ok' : 'c_kw_intro_bad');
			var sub = headings.filter(function (h) { return h.tag !== 'h1'; }).some(function (h) { return has(h.text, kw); });
			add('kw_head', 'seo', sub ? 'good' : 'ok', sub ? 'c_kw_head_ok' : 'c_kw_head_bad');
			var n = countIn(text, kw);
			var kwWords = Math.max(1, kw.split(' ').length);
			var dens = wc ? (n * kwWords / wc) * 100 : 0;
			if (wc >= 100) {
				if (dens > 3) add('kw_dens', 'seo', 'bad', 'c_kw_dens_high', dens.toFixed(1));
				else if (n < 2 || dens < 0.4) add('kw_dens', 'seo', 'ok', 'c_kw_dens_low', n);
				else add('kw_dens', 'seo', 'good', 'c_kw_dens_ok', dens.toFixed(1));
			}
			if (imgs.length) {
				var altKw = imgs.some(function (i) { return has(i.alt, kw); });
				add('kw_alt', 'seo', altKw ? 'good' : 'ok', altKw ? 'c_kw_alt_ok' : 'c_kw_alt_bad', null, 0.5);
			}
			if (kws.length > 1) {
				var missing = (input.keywords || []).slice(1).filter(function (k) { return !has(text, fold(k)); });
				add('kw_more', 'seo', missing.length ? 'ok' : 'good', missing.length ? 'c_kw_more_bad' : 'c_kw_more_ok', missing.join(', '), 0.5);
			}
		}
		if (titleW > TITLE_MAX) add('title_len', 'seo', 'bad', 'c_title_long');
		else if (titleW < TITLE_MIN) add('title_len', 'seo', 'ok', 'c_title_short');
		else add('title_len', 'seo', 'good', 'c_title_ok');
		if (!input.desc) add('desc_len', 'seo', 'bad', 'c_desc_none');
		else if (input.descAuto) add('desc_len', 'seo', 'ok', 'c_desc_none');
		else if (descW > DESC_MAX) add('desc_len', 'seo', 'ok', 'c_desc_long');
		else if (descW < DESC_MIN) add('desc_len', 'seo', 'ok', 'c_desc_short');
		else add('desc_len', 'seo', 'good', 'c_desc_ok');

		var minGood = input.isPost ? 600 : 300, minOk = input.isPost ? 300 : 150;
		if (wc >= minGood) add('length', 'seo', 'good', 'c_len_ok', wc, 2);
		else if (wc >= minOk) add('length', 'seo', 'ok', 'c_len_low', wc, 2);
		else add('length', 'seo', 'bad', 'c_len_bad', wc, 2);
		add('links_int', 'seo', links.internal ? 'good' : 'ok', links.internal ? 'c_int_ok' : 'c_int_bad');
		if (input.isPost) add('links_ext', 'seo', links.external ? 'good' : 'ok', links.external ? 'c_ext_ok' : 'c_ext_bad', null, 0.5);
		if (!imgs.length) add('images', 'seo', 'ok', 'c_img_none', null, 0.5);
		else {
			var noAlt = imgs.filter(function (i) { return !i.alt; }).length;
			add('images', 'seo', noAlt ? 'ok' : 'good', noAlt ? 'c_img_alt' : 'c_img_ok', noAlt);
		}
		if (h1 > 1) add('h1', 'seo', 'bad', 'c_h1_many', h1);
		else if (input.builder && h1 === 0) add('h1', 'seo', 'ok', 'c_h1_none');
		else if (input.builder) add('h1', 'seo', 'good', 'c_h1_ok');

		if (wc >= 50) {
			var sents = sentences(text);
			var longS = sents.filter(function (s) { return words(s).length > 20; }).length;
			var pct = sents.length ? Math.round(longS / sents.length * 100) : 0;
			add('sentences', 'read', pct > 25 ? 'ok' : 'good', pct > 25 ? 'c_sent_bad' : 'c_sent_ok', pct);
			var longP = paragraphs.filter(function (p) { return words(p).length > 150; }).length;
			add('paragraphs', 'read', longP ? 'ok' : 'good', longP ? 'c_para_bad' : 'c_para_ok', longP);
			if (wc > 300) {
				var subs = headings.filter(function (h) { return h.tag !== 'h1'; }).length;
				var subOk = subs > 0 && wc / (subs + 1) <= 350;
				add('subheads', 'read', subOk ? 'good' : 'ok', subOk ? 'c_sub_ok' : 'c_sub_bad');
			}
		}

		if (wc >= 80) {
			var first = paragraphs.length ? words(paragraphs[0]).length : 0;
			var answerOk = first >= 12 && first <= 70;
			add('answer', 'ai', answerOk ? 'good' : 'ok', answerOk ? 'c_ans_ok' : 'c_ans_bad');
			var qRe = /[?؟？]\s*$|^(what|how|why|when|where|who|which|can|does|do|is|are|should|will|was|wie|was|warum|wann|wo|wer|kann|ist|que|qué|cómo|por qué|comment|pourquoi|quand|où|ne|nasıl|neden|ماذا|كيف|لماذا|متى|أين|من|هل)(?=[\s?؟,:]|$)/iu;
			var qOk = headings.some(function (h) { return qRe.test(h.text); });
			add('questions', 'ai', qOk ? 'good' : 'ok', qOk ? 'c_q_ok' : 'c_q_bad');
			add('lists', 'ai', lists >= 2 ? 'good' : 'ok', lists >= 2 ? 'c_list_ok' : 'c_list_bad', null, 0.5);
		}
		if (input.isPost && input.modified) {
			var fresh = (Date.now() / 1000 - input.modified) < 365 * 86400;
			add('fresh', 'ai', fresh ? 'good' : 'ok', fresh ? 'c_fresh_ok' : 'c_fresh_bad', null, 0.5);
		}

		var max = 0, got = 0;
		checks.forEach(function (c) {
			if (!c.weight || c.status === 'none') return;
			max += c.weight;
			got += c.weight * (c.status === 'good' ? 1 : c.status === 'ok' ? 0.5 : 0);
		});
		var score = max ? Math.round(got / max * 100) : 0;
		return { score: score, checks: checks, words: wc, titleWidth: titleW, descWidth: descW };
	}

	root.KUFI_SEO_Analysis = { run: run, textWidth: textWidth, fold: fold, TITLE_MAX: TITLE_MAX, TITLE_MIN: TITLE_MIN, DESC_MAX: DESC_MAX, DESC_MIN: DESC_MIN };
	if (typeof module !== 'undefined' && module.exports) module.exports = root.KUFI_SEO_Analysis;
})(typeof window !== 'undefined' ? window : globalThis);
