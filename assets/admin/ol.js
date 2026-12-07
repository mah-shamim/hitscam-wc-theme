(function () {
	'use strict';
	var C = window.HC_OL; if (!C) { return; }
	var tbl = document.querySelector('table.wp-list-table'); if (!tbl) { return; }
	var rows = [].slice.call(tbl.querySelectorAll('tbody tr')).filter(function (r) { return /^(order|post)-\d+$/.test(r.id); });
	function oid(r) { return +r.id.replace(/\D/g, ''); }
	function esc(s) { var d = document.createElement('div'); d.textContent = s == null ? '' : s; return d.innerHTML; }
	function post(act, data) {
		var f = new FormData(); f.append('action', act); f.append('_n', C.nonce);
		Object.keys(data).forEach(function (k) { f.append(k, data[k]); });
		return fetch(C.ajax, { method: 'POST', credentials: 'same-origin', body: f }).then(function (r) { return r.json(); });
	}
	function cell(r, key) { return r.querySelector('td.column-' + key); }
	function msg(el, t, ok) { var m = el.querySelector('.hc-ol-msg'); if (!m) { m = document.createElement('span'); m.className = 'hc-ol-msg'; el.appendChild(m); } m.className = 'hc-ol-msg ' + (ok ? 'ok' : 'err'); m.textContent = t; if (ok) { setTimeout(function () { m.textContent = ''; }, 2500); } }

	/* ---- কলাম কলাপ্স (প্রথম N কলামের পরেরগুলো রো-ভিত্তিক) ---- */
	var extra = [];
	function collapse() {
		var ths = [].slice.call(tbl.querySelectorAll('thead tr th')).filter(function (th) { return !th.classList.contains('check-column') && !th.classList.contains('hidden') && th.offsetParent !== null && !/column-hc_/.test(th.className); });
		ths.forEach(function (th, i) {
			if (i < C.n) { return; }
			var key = [].slice.call(th.classList).filter(function (c) { return c.indexOf('column-') === 0; })[0]; if (!key) { return; }
			extra.push({ key: key, label: (th.textContent || '').trim() || key.replace('column-', '') });
			[].forEach.call(tbl.querySelectorAll('.' + key), function (n) { n.classList.add('hc-x'); });
		});
		if (!extra.length) { return; }
		rows.forEach(function (r) {
			var host = cell(r, 'order_number') || r.querySelector('td:not(.check-column)'); if (!host) { return; }
			var b = document.createElement('button'); b.type = 'button'; b.className = 'hc-tg'; b.textContent = '▾'; b.title = 'আরও কলাম';
			guard(b); b.addEventListener('click', function (e) { e.preventDefault(); toggle(r, b); });
			host.insertBefore(b, host.firstChild);
		});
		var h = tbl.querySelector('thead th.column-order_number'); if (h) {
			var a = document.createElement('button'); a.type = 'button'; a.className = 'hc-tg'; a.textContent = '⇵'; a.title = 'সব রো খুলুন/বন্ধ করুন';
			a.addEventListener('click', function (e) { e.preventDefault(); e.stopPropagation(); var open = !a._o; a._o = open; rows.forEach(function (r) { var d = r.nextElementSibling, isO = d && d.classList.contains('hc-ol-detail'); if (open !== isO) { toggle(r, r.querySelector('.hc-tg')); } }); });
			h.insertBefore(a, h.firstChild);
		}
	}
	function toggle(r, b) {
		var d = r.nextElementSibling;
		if (d && d.classList.contains('hc-ol-detail')) { d.remove(); if (b) { b.textContent = '▾'; } return; }
		var html = '<div class="hc-ol-grid">';
		extra.forEach(function (x) { var td = r.querySelector('td.' + x.key); if (td) { html += '<div><span class="lb">' + esc(x.label) + '</span>' + td.innerHTML + '</div>'; } });
		html += '</div>';
		var tr = document.createElement('tr'); tr.className = 'hc-ol-detail';
		var n = r.children.length; tr.innerHTML = '<td colspan="' + n + '">' + html + '</td>';
		r.parentNode.insertBefore(tr, r.nextSibling); if (b) { b.textContent = '▴'; }
	}

	/* ---- ইনলাইন এডিট ---- */
	function renderLog(r, d) {
		var host = cell(r, 'origin'); if (!host || host.classList.contains('hc-x')) { host = cell(r, 'order_status'); } if (!host) { return; }
		r.querySelectorAll('.hc-ol-logbtn').forEach(function (x) { x.remove(); });
		var old = host.querySelector('.hc-ol-logbtn'); if (old) { old.remove(); }
		var b = document.createElement('button'); b.type = 'button'; b.className = 'hc-ol-logbtn'; b.title = 'পরিবর্তনের লগ ও নোট দেখুন';
		b.innerHTML = '<span class="dashicons dashicons-backup"></span>' + (d.nlog ? '<i>' + d.nlog + '</i>' : '');
		guard(b); host.appendChild(b);
		b.addEventListener('click', function (e) {
			e.preventDefault();
			post('hc_ol_log', { id: oid(r) }).then(function (j) {
				var m = modal('অর্ডার #' + oid(r) + ' — লগ', j.success ? logHtml(j.data) : '<p>' + esc(j.data || 'লোড করা যায়নি') + '</p>');
			});
		});
	}
	function logHtml(x) {
		var h = '<h4>কে কী বদলেছে</h4>' + (x.log.length ? '<ul class="hc-lg">' + x.log.map(function (l) { return '<li><b>' + esc(l.u) + '</b> — ' + esc(l.w) + (l.d ? ': ' + esc(l.d) : '') + '<small>' + esc(l.t) + '</small></li>'; }).join('') + '</ul>' : '<p><small>এখনো কিছু নেই</small></p>');
		h += '<h4>অর্ডার নোট</h4>' + (x.notes.length ? '<ul class="hc-lg">' + x.notes.map(function (n) { return '<li>' + (n.cu ? '👤 ' : '') + esc(n.c) + '<small>' + esc(n.by || 'system') + ' · ' + esc(n.t) + '</small></li>'; }).join('') + '</ul>' : '<p><small>কোনো নোট নেই</small></p>');
		return h;
	}
	/* সব কন্ট্রোলে ক্লিক রো-র "এডিট পেজে যাও" হ্যান্ডলারে যাবে না */
	function guard(el) { ['click', 'mousedown', 'mouseup', 'pointerdown', 'touchstart'].forEach(function (ev) { el.addEventListener(ev, function (e) { e.stopPropagation(); }); }); return el; }
	function modal(title, html) {
		var m = document.createElement('div'); m.className = 'hc-modal';
		m.innerHTML = '<div class="hc-modal-box hc-mf"><button type="button" class="hc-modal-x" aria-label="বন্ধ">×</button><div class="hc-modal-h">' + esc(title) + '</div>' + html + '<div class="hc-ol-msg"></div></div>';
		function close() { m.remove(); document.removeEventListener('keydown', k); }
		function k(ev) { if (ev.key === 'Escape') { close(); } }
		m.addEventListener('click', function (ev) { ev.stopPropagation(); if (ev.target === m || ev.target.classList.contains('hc-modal-x')) { close(); } });
		document.addEventListener('keydown', k); document.body.appendChild(m); m.close = close; return m;
	}
	function mmsg(m, t, ok) { var e = m.querySelector('.hc-ol-msg'); e.className = 'hc-ol-msg ' + (ok ? 'ok' : 'err'); e.textContent = t; }
	function ed(td, title) { var b = document.createElement('button'); b.type = 'button'; b.className = 'hc-ed'; b.title = title; b.textContent = '✎'; guard(b); td.appendChild(document.createTextNode(' ')); td.appendChild(b); return b; }

	function renderStatus(r, d) {
		var td = cell(r, 'order_status'); if (!td) { return; }
		var box = td.querySelector('.hc-ol-st'); if (box) { box.remove(); }
		var mk = td.querySelector('mark.order-status'); if (mk) { mk.style.display = 'none'; }
		box = guard(document.createElement('div')); box.className = 'hc-ol-st';
		var opts = C.st.map(function (s) { return '<option value="' + esc(s.s) + '"' + (s.s === d.status ? ' selected' : '') + '>' + esc(s.l) + '</option>'; }).join('');
		box.innerHTML = '<select>' + opts + '</select><button type="button" class="button button-small button-primary hc-save" style="display:none">সেভ</button>';
		td.insertBefore(box, td.firstChild);
		var sel = box.querySelector('select'), sv = box.querySelector('.hc-save');
		sel.addEventListener('change', function () { sv.style.display = sel.value !== d.status ? '' : 'none'; });
		sv.addEventListener('click', function () {
			sv.disabled = true;
			post('hc_ol_save', { id: oid(r), field: 'status', status: sel.value }).then(function (j) {
				sv.disabled = false;
				if (!j.success) { msg(box, j.data || 'ব্যর্থ', false); return; }
				enhance(r, j.data); var b2 = cell(r, 'order_status').querySelector('.hc-ol-st'); if (b2) { msg(b2, 'সেভ হয়েছে', true); }
			}).catch(function () { sv.disabled = false; msg(box, 'নেটওয়ার্ক ত্রুটি', false); });
		});
	}
	function renderNote(r, d) {
		var td = cell(r, 'hc_note'); if (!td) { return; }
		var last = d.note ? '<div class="hc-lastnote" title="' + esc(d.note.t) + '">' + (d.note.c ? '👤 ' : '') + esc(d.note.t) + (d.note.by ? ' <small>— ' + esc(d.note.by) + '</small>' : '') + '</div>' : '<div class="hc-lastnote"><small>নোট নেই</small></div>';
		td.innerHTML = last + '<div class="hc-ol-st"><input type="text" placeholder="নতুন নোট…"><label class="cn"><input type="checkbox"> গ্রাহককে</label><button type="button" class="button button-small button-primary hc-save" style="display:none">নোট সেভ</button></div>';
		var box = guard(td.querySelector('.hc-ol-st')), inp = box.querySelector('input[type=text]'), cb = box.querySelector('input[type=checkbox]'), sv = box.querySelector('.hc-save');
		inp.addEventListener('input', function () { sv.style.display = inp.value.trim() ? '' : 'none'; });
		sv.addEventListener('click', function () {
			sv.disabled = true;
			post('hc_ol_save', { id: oid(r), field: 'note', note: inp.value, cust: cb.checked ? 1 : 0 }).then(function (j) {
				sv.disabled = false;
				if (!j.success) { msg(box, j.data || 'ব্যর্থ', false); return; }
				enhance(r, j.data); var n2 = cell(r, 'hc_note'); if (n2) { msg(n2.querySelector('.hc-ol-st'), 'সেভ হয়েছে', true); }
			}).catch(function () { sv.disabled = false; msg(box, 'নেটওয়ার্ক ত্রুটি', false); });
		});
	}
	function renderTotal(r, d) {
		var td = cell(r, 'order_total'); if (!td) { return; }
		if (!td.dataset.o) { td.dataset.o = td.innerHTML; }
		td.innerHTML = d.total_html; var b = ed(td, 'টোটাল/অগ্রিম বদলান');
		b.addEventListener('click', function (e) {
			e.preventDefault();
			var m = modal('অর্ডার #' + oid(r) + ' — অ্যামাউন্ট',
				'<label>টোটাল<input type="number" step="0.01" min="0" class="t" value="' + esc(d.total) + '"></label>' +
				'<label>অগ্রিম<input type="number" step="0.01" min="0" class="a" value="' + esc(d.adv || '0') + '"></label>' +
				'<label>বাকি (ডেলিভারিতে)<input type="number" step="0.01" min="0" class="u"></label>' +
				'<div class="hc-mf-row"><button type="button" class="button button-primary s">সেভ</button><button type="button" class="button c">বাতিল</button></div>');
			var T = m.querySelector('.t'), A = m.querySelector('.a'), U = m.querySelector('.u');
			function f(n) { return String(Math.round(n * 100) / 100); }
			function fromTA() { U.value = f(Math.max(0, (+T.value || 0) - (+A.value || 0))); }
			fromTA();
			T.addEventListener('input', fromTA); A.addEventListener('input', fromTA);
			U.addEventListener('input', function () { A.value = f(Math.max(0, (+T.value || 0) - (+U.value || 0))); });
			m.querySelector('.c').addEventListener('click', m.close);
			m.querySelector('.s').addEventListener('click', function () {
				post('hc_ol_save', { id: oid(r), field: 'total', total: T.value, adv: A.value }).then(function (j) {
					if (!j.success) { mmsg(m, j.data || 'ব্যর্থ', false); return; }
					enhance(r, j.data); m.close();
				}).catch(function () { mmsg(m, 'নেটওয়ার্ক ত্রুটি', false); });
			});
		});
	}
	function renderShip(r, d) {
		var td = cell(r, 'shipping_address'); if (!td) { return; }
		td.innerHTML = d.ship_html; var b = ed(td, 'Ship to এডিট');
		b.addEventListener('click', function (e) {
			e.preventDefault(); var s = d.ship;
			var m = modal('অর্ডার #' + oid(r) + ' — Ship to / ঠিকানা',
				'<div class="hc-mf-row"><label>নাম<input data-k="fn" value="' + esc(s.fn) + '"></label><label>নামের শেষাংশ<input data-k="ln" value="' + esc(s.ln) + '"></label></div>' +
				'<label>ফোন<input data-k="ph" value="' + esc(s.ph) + '"></label><label>ঠিকানা ১<input data-k="a1" value="' + esc(s.a1) + '"></label><label>ঠিকানা ২<input data-k="a2" value="' + esc(s.a2) + '"></label><label>শহর/জেলা<input data-k="ci" value="' + esc(s.ci) + '"></label>' +
				'<div class="hc-mf-row"><button type="button" class="button button-primary s">সেভ</button><button type="button" class="button c">বাতিল</button></div>');
			m.querySelector('.c').addEventListener('click', m.close);
			m.querySelector('.s').addEventListener('click', function () {
				var p = { id: oid(r), field: 'ship' };
				[].forEach.call(m.querySelectorAll('input[data-k]'), function (i) { p[i.dataset.k] = i.value; });
				post('hc_ol_save', p).then(function (j) {
					if (!j.success) { mmsg(m, j.data || 'ব্যর্থ', false); return; }
					enhance(r, j.data); m.close();
				}).catch(function () { mmsg(m, 'নেটওয়ার্ক ত্রুটি', false); });
			});
		});
	}
	function enhance(r, d) {
		if (!d) { return; }
		renderStatus(r, d); renderNote(r, d); renderTotal(r, d); var ad = cell(r, 'hc_adv'); if (ad && d.adv_html) { ad.innerHTML = d.adv_html; } var du = cell(r, 'hc_due'); if (du && d.due_html) { du.innerHTML = '<span class="hc-due">' + d.due_html + '</span>'; } renderShip(r, d); renderLog(r, d);
		var det = r.nextElementSibling; if (det && det.classList.contains('hc-ol-detail')) { det.remove(); var b = r.querySelector('.hc-tg'); if (b) { toggle(r, b); } }
	}

	document.addEventListener('click', function (e) {
		var b = e.target.closest ? e.target.closest('.hc-slip') : null; if (!b) { return; }
		e.preventDefault(); e.stopPropagation(); b.disabled = true;
		post('hc_ol_slip', { id: b.dataset.id }).then(function (j) {
			b.disabled = false;
			var m = document.createElement('div'); m.className = 'hc-modal';
			var body = !j.success ? '<p>' + esc(j.data || 'স্লিপ পাওয়া যায়নি') + '</p>' : (j.data.pdf ? '<iframe src="' + esc(j.data.url) + '"></iframe>' : '<img src="' + esc(j.data.url) + '" alt="slip">');
			m.innerHTML = '<div class="hc-modal-box"><button type="button" class="hc-modal-x" aria-label="বন্ধ">×</button>' + (j.success ? '<div class="hc-modal-h">অর্ডার #' + esc(j.data.no) + (j.data.trx ? ' · TrxID: ' + esc(j.data.trx) : '') + '</div>' : '') + body + (j.success ? '<div><a class="button" target="_blank" rel="noopener" href="' + esc(j.data.url) + '">নতুন ট্যাবে খুলুন</a></div>' : '') + '</div>';
			function close() { m.remove(); document.removeEventListener('keydown', esc2); }
			function esc2(ev) { if (ev.key === 'Escape') { close(); } }
			m.addEventListener('click', function (ev) { if (ev.target === m || ev.target.classList.contains('hc-modal-x')) { close(); } });
			document.addEventListener('keydown', esc2); document.body.appendChild(m);
		}).catch(function () { b.disabled = false; });
	}, true);
	collapse();
	if (!rows.length) { return; }
	post('hc_ol_load', { ids: rows.map(oid).join(',') }).then(function (j) {
		if (!j.success) { return; }
		rows.forEach(function (r) { enhance(r, j.data[oid(r)]); });
	});
})();
