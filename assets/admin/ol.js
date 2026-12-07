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
			b.addEventListener('click', function (e) { e.preventDefault(); toggle(r, b); });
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
		var host = cell(r, 'origin') || cell(r, 'order_status'); if (!host) { return; }
		var el = host.querySelector('.hc-ol-log'); if (!el) { el = document.createElement('div'); el.className = 'hc-ol-log'; host.appendChild(el); }
		el.innerHTML = d.log.map(function (x) { return '<div><b>' + esc(x.u) + '</b> — ' + esc(x.w) + (x.d ? ': ' + esc(x.d) : '') + ' <span>(' + esc(x.t) + ')</span></div>'; }).join('');
	}
	function renderStatus(r, d) {
		var td = cell(r, 'order_status'); if (!td) { return; }
		var box = td.querySelector('.hc-ol-st'); if (box) { box.remove(); }
		var mk = td.querySelector('mark.order-status'); if (mk) { mk.style.display = 'none'; }
		box = document.createElement('div'); box.className = 'hc-ol-st';
		var cur = d.status, opts = C.st.map(function (s) { return '<option value="' + esc(s.s) + '"' + (s.s === cur ? ' selected' : '') + '>' + esc(s.l) + '</option>'; }).join('');
		box.innerHTML = '<select>' + opts + '</select><input type="text" placeholder="নোট (ঐচ্ছিক)"><label class="cn"><input type="checkbox"> গ্রাহককে নোট</label><button type="button" class="button button-small button-primary hc-save" style="display:none">সেভ</button>';
		td.insertBefore(box, td.firstChild);
		var sel = box.querySelector('select'), note = box.querySelector('input[type=text]'), cb = box.querySelector('input[type=checkbox]'), sv = box.querySelector('.hc-save');
		function dirty() { sv.style.display = (sel.value !== d.status || note.value.trim()) ? '' : 'none'; }
		sel.addEventListener('change', dirty); note.addEventListener('input', dirty);
		sv.addEventListener('click', function () {
			sv.disabled = true;
			post('hc_ol_save', { id: oid(r), field: 'status', status: sel.value, note: note.value, cust: cb.checked ? 1 : 0 }).then(function (j) {
				sv.disabled = false;
				if (!j.success) { msg(box, j.data || 'ব্যর্থ', false); return; }
				enhance(r, j.data); var b2 = cell(r, 'order_status').querySelector('.hc-ol-st'); if (b2) { msg(b2, 'সেভ হয়েছে', true); }
			}).catch(function () { sv.disabled = false; msg(box, 'নেটওয়ার্ক ত্রুটি', false); });
		});
	}
	function renderTotal(r, d) {
		var td = cell(r, 'order_total'); if (!td) { return; }
		if (!td.dataset.o) { td.dataset.o = td.innerHTML; }
		td.innerHTML = d.total_html + ' <button type="button" class="hc-ed" title="অ্যামাউন্ট বদলান">✎</button>';
		td.querySelector('.hc-ed').addEventListener('click', function () {
			td.innerHTML = '<div class="hc-ol-form"><input type="number" step="0.01" min="0" value="' + esc(d.total) + '"><div class="row"><button type="button" class="button button-small button-primary s">সেভ</button><button type="button" class="button button-small c">বাতিল</button></div></div>';
			td.querySelector('.c').addEventListener('click', function () { renderTotal(r, d); });
			td.querySelector('.s').addEventListener('click', function () {
				var v = td.querySelector('input').value;
				post('hc_ol_save', { id: oid(r), field: 'total', total: v }).then(function (j) {
					if (!j.success) { msg(td.querySelector('.hc-ol-form'), j.data || 'ব্যর্থ', false); return; }
					enhance(r, j.data);
				});
			});
		});
	}
	function renderShip(r, d) {
		var td = cell(r, 'shipping_address'); if (!td) { return; }
		td.innerHTML = d.ship_html + ' <button type="button" class="hc-ed" title="Ship to এডিট">✎</button>';
		td.querySelector('.hc-ed').addEventListener('click', function () {
			var s = d.ship;
			td.innerHTML = '<div class="hc-ol-form">' +
				'<div class="row"><input data-k="fn" placeholder="নাম" value="' + esc(s.fn) + '"><input data-k="ln" placeholder="নামের শেষাংশ" value="' + esc(s.ln) + '"></div>' +
				'<input data-k="ph" placeholder="ফোন" value="' + esc(s.ph) + '"><input data-k="a1" placeholder="ঠিকানা ১" value="' + esc(s.a1) + '"><input data-k="a2" placeholder="ঠিকানা ২" value="' + esc(s.a2) + '"><input data-k="ci" placeholder="শহর/জেলা" value="' + esc(s.ci) + '">' +
				'<div class="row"><button type="button" class="button button-small button-primary s">সেভ</button><button type="button" class="button button-small c">বাতিল</button></div></div>';
			td.querySelector('.c').addEventListener('click', function () { renderShip(r, d); });
			td.querySelector('.s').addEventListener('click', function () {
				var p = { id: oid(r), field: 'ship' };
				[].forEach.call(td.querySelectorAll('input[data-k]'), function (i) { p[i.dataset.k] = i.value; });
				post('hc_ol_save', p).then(function (j) {
					if (!j.success) { msg(td.querySelector('.hc-ol-form'), j.data || 'ব্যর্থ', false); return; }
					enhance(r, j.data);
				});
			});
		});
	}
	function enhance(r, d) {
		if (!d) { return; }
		renderStatus(r, d); renderTotal(r, d); var du = cell(r, 'hc_due'); if (du && d.due_html) { du.innerHTML = '<span class="hc-due">' + d.due_html + '</span>'; } renderShip(r, d); renderLog(r, d);
		var det = r.nextElementSibling; if (det && det.classList.contains('hc-ol-detail')) { det.remove(); var b = r.querySelector('.hc-tg'); if (b) { toggle(r, b); } }
	}

	document.addEventListener('click', function (e) {
		var b = e.target.closest ? e.target.closest('.hc-slip') : null; if (!b) { return; }
		e.preventDefault(); b.disabled = true;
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
	});
	collapse();
	if (!rows.length) { return; }
	post('hc_ol_load', { ids: rows.map(oid).join(',') }).then(function (j) {
		if (!j.success) { return; }
		rows.forEach(function (r) { enhance(r, j.data[oid(r)]); });
	});
})();
