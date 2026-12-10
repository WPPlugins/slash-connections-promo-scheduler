/* global PromoSched */
(function () {
	'use strict';

	var $ = function (sel, ctx) { return (ctx || document).querySelector(sel); };
	var $$ = function (sel, ctx) { return Array.prototype.slice.call((ctx || document).querySelectorAll(sel)); };
	var esc = function (s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); };
	var fmt = function (tpl) { var a = Array.prototype.slice.call(arguments, 1), i = 0; return tpl.replace(/%(\d+\$)?[sd]/g, function (m, n) { var idx = n ? parseInt(n, 10) - 1 : i++; return a[idx]; }); };
	var debounce = function (fn, ms) { var t; return function () { var a = arguments, c = this; clearTimeout(t); t = setTimeout(function () { fn.apply(c, a); }, ms); }; };

	function ajax(action, data, files) {
		var fd = new FormData();
		fd.append('action', 'promosched_' + action);
		fd.append('nonce', PromoSched.nonce);
		Object.keys(data || {}).forEach(function (k) {
			if (Array.isArray(data[k])) { data[k].forEach(function (v) { fd.append(k + '[]', v); }); } else { fd.append(k, data[k]); }
		});
		if (files) { Object.keys(files).forEach(function (k) { fd.append(k, files[k]); }); }
		return fetch(PromoSched.ajax, { method: 'POST', credentials: 'same-origin', body: fd }).then(function (r) { return r.json(); }).then(function (j) {
			if (!j || !j.success) { throw new Error((j && j.data && j.data.message) || 'error'); }
			return j.data;
		});
	}

	/* ---------------- list page: row menus + confirms ---------------- */
	document.addEventListener('click', function (e) {
		var toggle = e.target.closest('.promosched-menu-toggle');
		$$('.promosched-menu.is-open').forEach(function (m) { if (!toggle || m !== toggle.parentNode) { m.classList.remove('is-open'); } });
		if (toggle) { toggle.parentNode.classList.toggle('is-open'); e.preventDefault(); return; }
		var link = e.target.closest('a[data-confirm]');
		if (link && !window.confirm(link.getAttribute('data-confirm'))) { e.preventDefault(); }
	});

	/* ---------------- editor ---------------- */
	var editor = $('.promosched-editor');
	if (!editor) { return; }

	var campaignId = editor.getAttribute('data-campaign');
	var state = {
		page: 1, search: '', total: 0,
		status: window.PromoSchedInitial.status,
		sources: window.PromoSchedInitial.sources,
		categories: JSON.parse($('#promosched-categories-json').value || '[]')
	};
	var money = function (v) {
		if (v == null) { return '—'; }
		return PromoSched.currency + Number(v).toFixed(PromoSched.decimals).replace(/\B(?=(\d{3})+(?!\d))/g, ',');
	};
	var computePromo = function (regular, type, value) {
		if (regular == null) { return null; }
		var p = type === 'fixed' ? regular - value : regular * (1 - value / 100);
		return Math.max(0, p);
	};

	// Submit buttons decide the action.
	$$('#promosched-form button[type=submit][data-do]').forEach(function (b) {
		b.addEventListener('click', function () { $('#promosched-do').value = b.getAttribute('data-do'); });
	});
	// Enter inside the items table should not submit the form.
	$('#promosched-items').addEventListener('keydown', function (e) { if (e.key === 'Enter' && e.target.tagName === 'INPUT') { e.preventDefault(); e.target.blur(); } });

	// Live name / badge preview / tag path.
	$('#promosched-name').addEventListener('input', function () { $('#promosched-head-name').textContent = this.value || '…'; });
	var badgeText = $('#promosched-badge-text'), badgeColor = $('#promosched-badge-color'), badgePicker = $('#promosched-badge-color-picker'), preview = $('#promosched-badge-preview');
	function syncBadge() {
		var c = badgeColor.value.trim(); if (c && c[0] !== '#') { c = '#' + c; }
		if (/^#[0-9a-fA-F]{6}$/.test(c)) { preview.style.background = c; badgePicker.value = c; }
		preview.textContent = badgeText.value || '-15%';
	}
	badgeText.addEventListener('input', syncBadge);
	badgeColor.addEventListener('input', syncBadge);
	badgePicker.addEventListener('input', function () { badgeColor.value = this.value; syncBadge(); });
	$('#promosched-tag').addEventListener('input', function () {
		var slug = this.value.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '');
		$('#promosched-tag-path').textContent = '/product-tag/' + (slug || '…');
	});

	/* ---- status panel ---- */
	var pollTimer = null;
	function renderStatus(s) {
		state.status = s;
		var h = s.health || {};
		var healthEl = $('#promosched-proc-health');
		var labels = PromoSched.i18n.health;
		var hs = s.processing ? 'busy' : h.state;
		healthEl.className = 'promosched-health promosched-small promosched-health-' + hs;
		healthEl.lastElementChild.textContent = labels[hs] || hs;
		$('#promosched-proc-last').textContent = s.last_run;
		$('#promosched-proc-batches').textContent = s.batches_done + ' / ' + s.batches_total;
		$('#promosched-proc-size').textContent = fmt(PromoSched.i18n.products, s.batch_size);
		$('#promosched-proc-queue').textContent = s.counts.queue;
		$('#promosched-proc-failed').textContent = s.failed;
		$('#promosched-proc-drift').textContent = s.drift;
		var bar = $('#promosched-proc-bar'), wrap = bar.parentNode;
		var pct = s.batches_total > 0 ? Math.round(100 * s.batches_done / s.batches_total) : (s.counts.queue > 0 ? 0 : 100);
		bar.style.width = pct + '%';
		wrap.classList.toggle('is-busy', !!s.processing);
		editor.setAttribute('data-status', s.status);
		var st = $('#promosched-head-status');
		st.className = 'promosched-status promosched-status-' + s.status;
		st.lastChild.textContent = s.status_label;

		$('#promosched-tasks').innerHTML = s.tasks.map(function (t) {
			return '<li class="is-' + esc(t.state) + '"><span class="promosched-dot"></span><div class="promosched-task-text"><code>' + esc(t.hook) + '</code><span class="promosched-muted">' + esc(t.text) + '</span></div></li>';
		}).join('');

		var summary = [];
		summary.push(fmt(PromoSched.i18n.products, s.counts.total - s.counts.reverted));
		if (state.sources.categories.length) { summary.push(fmt(PromoSched.i18n.fullCats, state.sources.categories.length)); }
		if (state.sources.manual) { summary.push(fmt(PromoSched.i18n.manual, state.sources.manual)); }
		if (s.counts.queue) { summary.push(fmt(PromoSched.i18n.queued, s.counts.queue)); }
		$('#promosched-items-summary').textContent = summary.join(' · ');

		clearTimeout(pollTimer);
		if (s.processing) { pollTimer = setTimeout(function () { ajax('status', { campaign_id: campaignId }).then(function (d) { renderStatus(d); if (!d.processing) { loadItems(); } }); }, 3000); }
	}

	$('#promosched-reprocess').addEventListener('click', function () {
		var btn = this; btn.disabled = true;
		ajax('reprocess', { campaign_id: campaignId }).then(function (d) {
			renderStatus(d.status);
			var msg = $('#promosched-proc-msg');
			if (d.status.status !== 'active') { msg.textContent = PromoSched.i18n.notActive; }
			else { msg.textContent = d.counts.queue ? fmt(PromoSched.i18n.reprocessed, d.counts.queue) : PromoSched.i18n.nothing; }
			loadItems();
		}).catch(function (e) { $('#promosched-proc-msg').textContent = e.message; }).then(function () { btn.disabled = false; });
	});

	/* ---- chips (category rules + CSV sources) ---- */
	function renderChips() {
		var html = '';
		state.categories.forEach(function (r, i) {
			var src = state.sources.categories.filter(function (c) { return c.term_id === r.term_id; })[0];
			var name = r.name || (src && src.name) || ('#' + r.term_id);
			var count = src ? src.count : null;
			html += '<span class="promosched-chip">' + esc(PromoSched.i18n.category) + ' · ' + esc(name) +
				(count != null ? ' <span class="promosched-count">' + count + '</span>' : '') +
				' <span class="promosched-rule">· ' + (r.type === 'fixed' ? money(r.value) : r.value + ' %') + (r.include_children ? ' · ' + esc(PromoSched.i18n.children) : '') + '</span>' +
				'<button type="button" data-remove-cat="' + i + '" aria-label="×">×</button></span>';
		});
		state.sources.csv.forEach(function (s) {
			html += '<span class="promosched-chip promosched-chip-csv">CSV · ' + esc(s.name) + ' <span class="promosched-count">' + s.count + '</span>' +
				(s.missing ? ' <span class="promosched-rule">· ' + s.missing + ' ' + esc(PromoSched.i18n.unmatched) + '</span>' : '') +
				(PromoSched.features.csv ? '<button type="button" data-remove-csv="' + esc(s.name) + '" aria-label="×">×</button>' : '') + '</span>';
		});
		$('#promosched-chips').innerHTML = html;
		$('#promosched-categories-json').value = JSON.stringify(state.categories.map(function (r) { return { term_id: r.term_id, type: r.type, value: r.value, include_children: !!r.include_children }; }));
	}
	$('#promosched-chips').addEventListener('click', function (e) {
		var b = e.target.closest('button'); if (!b) { return; }
		if (b.hasAttribute('data-remove-cat')) {
			state.categories.splice(parseInt(b.getAttribute('data-remove-cat'), 10), 1); renderChips();
		}
	});

	/* ---- category panel ---- */
	var catPanel = $('#promosched-category-panel'), catSelect = $('#promosched-category-select'), catCache = [];
	function loadCategories(q) {
		ajax('categories', { campaign_id: campaignId, q: q || '' }).then(function (list) {
			catCache = list;
			var byId = {}; list.forEach(function (t) { byId[t.id] = t; });
			catSelect.innerHTML = list.map(function (t) {
				var depth = 0, p = t.parent; while (p && byId[p] && depth < 6) { depth++; p = byId[p].parent; }
				return '<option value="' + t.id + '">' + '  '.repeat(depth) + esc(t.name) + ' (' + t.count + ')</option>';
			}).join('');
		});
	}
	$('#promosched-add-category').addEventListener('click', function () { $('#promosched-search-panel').classList.add('promosched-hidden'); catPanel.classList.toggle('promosched-hidden'); if (!catPanel.classList.contains('promosched-hidden')) { loadCategories(''); $('#promosched-category-search').focus(); } });
	$('#promosched-category-search').addEventListener('input', debounce(function () { loadCategories(this.value); }, 250));
	$('#promosched-category-add').addEventListener('click', function () {
		var id = parseInt(catSelect.value, 10); if (!id) { return; }
		var term = catCache.filter(function (t) { return t.id === id; })[0];
		var rule = { term_id: id, name: term ? term.name : '#' + id, type: $('#promosched-category-type').value, value: parseFloat($('#promosched-category-value').value) || 0, include_children: $('#promosched-category-children').checked };
		state.categories = state.categories.filter(function (r) { return r.term_id !== id; });
		state.categories.push(rule);
		renderChips();
		catPanel.classList.add('promosched-hidden');
		$('#promosched-proc-msg').textContent = PromoSched.i18n.ruleAdded;
	});
	$$('[data-close-panel]').forEach(function (b) { b.addEventListener('click', function () { b.closest('.promosched-panel').classList.add('promosched-hidden'); }); });

	/* ---- product search ---- */
	var searchPanel = $('#promosched-search-panel'), results = $('#promosched-search-results');
	$('#promosched-search-btn').addEventListener('click', function () { catPanel.classList.add('promosched-hidden'); searchPanel.classList.toggle('promosched-hidden'); if (!searchPanel.classList.contains('promosched-hidden')) { $('#promosched-product-search').focus(); } });
	$('#promosched-product-search').addEventListener('input', debounce(function () {
		var q = this.value.trim(); if (q.length < 2) { results.innerHTML = ''; return; }
		ajax('search_products', { campaign_id: campaignId, q: q }).then(function (list) {
			results.innerHTML = list.length ? list.map(function (p) {
				return '<li><span><strong>' + esc(p.title) + '</strong> <span class="promosched-muted">' + esc(p.sku ? 'SKU ' + p.sku : '#' + p.id) + (p.price ? ' · ' + esc(p.price) : '') + '</span></span><button type="button" class="promosched-btn promosched-btn-primary promosched-btn-sm" data-add="' + p.id + '">+</button></li>';
			}).join('') : '<li class="promosched-muted">' + esc(PromoSched.i18n.noResults) + '</li>';
		});
	}, 250));
	results.addEventListener('click', function (e) {
		var b = e.target.closest('button[data-add]'); if (!b) { return; }
		b.disabled = true;
		ajax('add_products', { campaign_id: campaignId, product_ids: [b.getAttribute('data-add')], type: $('#promosched-search-type').value, value: $('#promosched-search-value').value || 0 }).then(function (d) {
			b.textContent = '✓'; state.sources.manual += d.added; renderStatus(d.status); loadItems();
		});
	});

	/* ---- items table ---- */
	var body = $('#promosched-items-body');
	function rowHtml(r) {
		var sym = r.discount_type === 'fixed' ? PromoSched.currency : '%';
		var promo = computePromo(r.regular_price, r.discount_type, r.discount_value);
		return '<div class="promosched-grid promosched-grid-items promosched-row' + (r.overlap ? ' is-overlap' : '') + '" data-id="' + r.id + '" data-regular="' + (r.regular_price == null ? '' : r.regular_price) + '">' +
			'<div class="promosched-prod">' + (r.thumb ? '<img class="promosched-thumb" src="' + esc(r.thumb) + '" alt="">' : '<span class="promosched-thumb"></span>') +
			'<div class="promosched-prod-text"><a href="' + esc(r.edit_link) + '" target="_blank" rel="noopener">' + esc(r.title) + '</a>' +
			(r.overlap ? '<span class="promosched-overlap">' + esc(fmt(PromoSched.i18n.overlap, r.overlap)) + '</span>' : '<span class="promosched-sku">' + esc((r.sku ? 'SKU ' + r.sku : '#' + r.product_id) + ' · ' + r.source) + '</span>') + '</div></div>' +
			'<span>' + esc(r.regular_html) + '</span>' +
			'<select class="promosched-type"><option value="percent"' + (r.discount_type === 'percent' ? ' selected' : '') + '>' + esc(PromoSched.i18n.percent) + '</option><option value="fixed"' + (r.discount_type === 'fixed' ? ' selected' : '') + '>' + esc(PromoSched.i18n.fixed) + '</option></select>' +
			'<div class="promosched-val">' + (r.discount_type === 'fixed' ? '<span>' + esc(sym) + '</span>' : '') + '<input type="text" inputmode="decimal" class="promosched-value" value="' + esc(r.discount_value) + '" aria-label="' + esc(PromoSched.i18n.value) + '">' + (r.discount_type === 'percent' ? '<span>%</span>' : '') + '</div>' +
			'<span class="promosched-promo-price">' + esc(promo == null ? '—' : money(promo)) + '</span>' +
			'<span class="promosched-state promosched-state-' + esc(r.state) + '" title="' + esc(r.last_error) + '">' + esc(PromoSched.i18n.states[r.state] || r.state) + '</span>' +
			'<button type="button" class="promosched-remove" aria-label="' + esc(PromoSched.i18n.remove) + '"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M6 6l12 12M18 6 6 18"/></svg></button>' +
			'</div>';
	}
	function loadItems() {
		body.classList.add('promosched-loading');
		return ajax('items', { campaign_id: campaignId, paged: state.page, s: state.search }).then(function (d) {
			state.total = d.total;
			body.innerHTML = d.rows.length ? d.rows.map(rowHtml).join('') : '<div class="promosched-empty">' + esc(PromoSched.i18n.empty) + '</div>';
			$('#promosched-items-showing').textContent = fmt(PromoSched.i18n.showing, d.rows.length ? ((d.page - 1) * 20 + 1) + '–' + ((d.page - 1) * 20 + d.rows.length) : 0, d.total);
			$('#promosched-prev').disabled = d.page <= 1;
			$('#promosched-next').disabled = d.page >= d.pages;
			body.classList.remove('promosched-loading');
		});
	}
	$('#promosched-prev').addEventListener('click', function () { if (state.page > 1) { state.page--; loadItems(); } });
	$('#promosched-next').addEventListener('click', function () { state.page++; loadItems(); });
	$('#promosched-items-search').addEventListener('input', debounce(function () { state.search = this.value.trim(); state.page = 1; loadItems(); }, 300));

	var saveRow = debounce(function (row) {
		var type = $('.promosched-type', row).value, value = parseFloat($('.promosched-value', row).value.replace(',', '.')) || 0;
		ajax('update_item', { campaign_id: campaignId, item_id: row.getAttribute('data-id'), type: type, value: value }).then(function (d) { renderStatus(d.status); });
	}, 500);
	body.addEventListener('input', function (e) {
		var row = e.target.closest('.promosched-row'); if (!row) { return; }
		var type = $('.promosched-type', row).value, value = parseFloat($('.promosched-value', row).value.replace(',', '.')) || 0;
		var regular = row.getAttribute('data-regular'); regular = regular === '' ? null : parseFloat(regular);
		var promo = computePromo(regular, type, value);
		$('.promosched-promo-price', row).textContent = promo == null ? '—' : money(promo);
		if (e.target.classList.contains('promosched-type')) {
			var val = $('.promosched-val', row);
			val.innerHTML = (type === 'fixed' ? '<span>' + esc(PromoSched.currency) + '</span>' : '') + '<input type="text" inputmode="decimal" class="promosched-value" value="' + esc(value) + '" aria-label="' + esc(PromoSched.i18n.value) + '">' + (type === 'percent' ? '<span>%</span>' : '');
		}
		saveRow(row);
	});
	body.addEventListener('click', function (e) {
		var b = e.target.closest('.promosched-remove'); if (!b) { return; }
		var row = b.closest('.promosched-row'); row.style.opacity = '.4';
		ajax('remove_item', { campaign_id: campaignId, item_id: row.getAttribute('data-id') }).then(function (d) { renderStatus(d.status); loadItems(); });
	});

	/* ---- boot ---- */
	state.categories = state.categories.map(function (r) {
		var src = state.sources.categories.filter(function (c) { return c.term_id === r.term_id; })[0];
		return Object.assign({}, r, { name: src ? src.name : undefined });
	});
	renderChips();
	renderStatus(state.status);
	loadItems();

	/* Small API for add-on scripts (e.g. Pro CSV import) loaded after this one. */
	window.PromoSchedEditor = {
		campaignId: campaignId,
		ajax: ajax,
		fmt: fmt,
		setSources: function (sources) { state.sources = sources; renderChips(); },
		renderStatus: renderStatus,
		loadItems: loadItems
	};
})();
