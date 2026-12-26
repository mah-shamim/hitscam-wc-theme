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
		var ths = [].slice.call(tbl.querySelectorAll('thead tr th')).filter(function (th) { return !th.classList.contains('check-column') && !th.classList.contains('hidden') && th.offsetParent !== null; });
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
		b.addEventListener('click', function (e) { e.preventDefault(); showLog(r); });
	}
	function showLog(r) {
		post('hc_ol_log', { id: oid(r) }).then(function (j) {
			modal('অর্ডার #' + oid(r) + ' — লগ', j.success ? logHtml(j.data) : '<p>' + esc(j.data || 'লোড করা যায়নি') + '</p>');
		});
	}
	function logHtml(x) {
		var h = '<h4>কে কী বদলেছে</h4>' + (x.log.length ? '<ul class="hc-lg">' + x.log.map(function (l) { return '<li><b>' + esc(l.u) + '</b> — ' + esc(l.w) + (l.d ? ': ' + esc(l.d) : '') + '<small>' + esc(l.t) + '</small></li>'; }).join('') + '</ul>' : '<p><small>এখনো কিছু নেই</small></p>');
		h += '<h4>অর্ডার লগ (স্ট্যাটাস, ইমেইল, নোট)</h4>' + (x.notes.length ? '<ul class="hc-lg">' + x.notes.map(function (n) { return '<li>' + (n.cu ? '👤 ' : '') + esc(n.c) + '<small>' + esc(n.by || 'system') + ' · ' + esc(n.t) + '</small></li>'; }).join('') + '</ul>' : '<p><small>কোনো নোট নেই</small></p>');
		return h;
	}
	/* সব কন্ট্রোলে ক্লিক রো-র "এডিট পেজে যাও" হ্যান্ডলারে যাবে না */
	function guard(el) { ['click', 'mousedown', 'mouseup', 'pointerdown', 'touchstart'].forEach(function (ev) { el.addEventListener(ev, function (e) { e.stopPropagation(); }); }); return el; }
	function TT(s) { var d = (window.HC_LANG && window.HC_LANG.dict) || {}; return d[s] != null ? d[s] : s; }
	function modal(title, html) {
		title = String(title).replace(/^অর্ডার #(\d+)/, function (_, n) { return TT('অর্ডার') + ' #' + n; }).split(' — ').map(function (x, i) { return i ? TT(x) : x; }).join(' — ');
		var m = document.createElement('div'); m.className = 'hc-modal';
		m.innerHTML = '<div class="hc-modal-box hc-mf"><button type="button" class="hc-modal-x" aria-label="বন্ধ">×</button><div class="hc-modal-h">' + esc(title) + '</div>' + html + '<div class="hc-ol-msg"></div></div>';
		function close() { m.remove(); document.removeEventListener('keydown', k); }
		function k(ev) { if (ev.key === 'Escape') { close(); } }
		m.addEventListener('click', function (ev) { ev.stopPropagation(); if (ev.target === m || ev.target.classList.contains('hc-modal-x')) { close(); } });
		document.addEventListener('keydown', k); document.body.appendChild(m); m.close = close; return m;
	}
	function mmsg(m, t, ok) { var e = m.querySelector('.hc-ol-msg'); e.className = 'hc-ol-msg ' + (ok ? 'ok' : 'err'); e.textContent = t; }
	function ed(td, title) { var b = document.createElement('button'); b.type = 'button'; b.className = 'hc-ed'; b.title = title; b.textContent = '✎'; guard(b); td.appendChild(document.createTextNode(' ')); td.appendChild(b); return b; }

	function statusLabel(sl) { var x = C.st.filter(function (s) { return s.s === sl; })[0]; return x ? x.l : sl; }
	function openStatusModal(r, d) {
		var opts = C.st.map(function (s) { return '<option value="' + esc(s.s) + '"' + (s.s === d.status ? ' selected' : '') + '>' + esc(s.l) + '</option>'; }).join('');
		var m = modal('অর্ডার #' + oid(r) + ' — স্ট্যাটাস ও নোট',
			'<label>স্ট্যাটাস<select class="st">' + opts + '</select></label>' +
			'<label>নোট (ঐচ্ছিক)<textarea class="nt" rows="3" placeholder="নোট লিখুন…"></textarea></label>' +
			'<label class="cn"><input type="checkbox" class="cu"> গ্রাহককে নোটটা পাঠান (ইমেইল)</label>' +
			'<div class="hc-mf-row"><button type="button" class="button button-primary s">সেভ</button><button type="button" class="button c">বাতিল</button></div>');
		m.querySelector('.c').addEventListener('click', m.close);
		m.querySelector('.s').addEventListener('click', function () {
			var st = m.querySelector('.st').value, nt = m.querySelector('.nt').value.trim();
			if (st === d.status && !nt) { mmsg(m, 'স্ট্যাটাস বদলান বা নোট লিখুন', false); return; }
			var btn = this; btn.disabled = true;
			post('hc_ol_save', { id: oid(r), field: 'status', status: st, note: nt, cust: m.querySelector('.cu').checked ? 1 : 0 }).then(function (j) {
				btn.disabled = false;
				if (!j.success) { mmsg(m, j.data || 'ব্যর্থ', false); return; }
				enhance(r, j.data); m.close(); afterSave(r);
			}).catch(function () { btn.disabled = false; mmsg(m, 'নেটওয়ার্ক ত্রুটি', false); });
		});
	}
	function renderStatus(r, d) {
		var td = cell(r, 'order_status'); if (!td) { return; }
		var mk = td.querySelector('mark.order-status');
		if (mk) { mk.className = 'order-status status-' + d.status + ' hc-clk'; var sp = mk.querySelector('span'); if (sp) { sp.textContent = statusLabel(d.status); } guard(mk); mk.onclick = function (e) { e.preventDefault(); openStatusModal(r, d); }; }
		td.querySelectorAll('.hc-ed,.hc-ol-st').forEach(function (x) { x.remove(); });
		var b = ed(td, 'স্ট্যাটাস বদলান / নোট লিখুন'); b.addEventListener('click', function (e) { e.preventDefault(); openStatusModal(r, d); });
	}
	function renderNote(r, d) {
		var td = cell(r, 'hc_note'); if (!td) { return; }
		td.innerHTML = d.note ? '<div class="hc-lastnote" title="' + esc(d.note.t) + '">' + (d.note.c ? '👤 ' : '') + esc(d.note.t) + (d.note.by ? ' <small>— ' + esc(d.note.by) + '</small>' : '') + '</div>' : '<div class="hc-lastnote"><small>নোট নেই</small></div>';
		var b = ed(td, 'নোট লিখুন / স্ট্যাটাস বদলান'); b.addEventListener('click', function (e) { e.preventDefault(); openStatusModal(r, d); });
	}
	var DATA = {};
	function afterSave(r) { /* প্রিভিউ মডাল খোলা থাকলে নতুন ডেটাসহ আবার খোলো */
		var pv = document.querySelector('.wc-backbone-modal.wc-order-preview'); if (!pv) { return; }
		syncMark(pv, oid(r));
		var cl = pv.querySelector('.modal-close'); if (cl) { cl.click(); }
		setTimeout(function () { var a = r.querySelector('a.order-preview'); if (a) { a.click(); } }, 300);
	}
	function openTotalModal(r, d) {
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
				enhance(r, j.data); m.close(); afterSave(r);
			}).catch(function () { mmsg(m, 'নেটওয়ার্ক ত্রুটি', false); });
		});
	}
	function renderTotal(r, d) {
		var td = cell(r, 'order_total'); if (!td) { return; }
		if (!td.dataset.o) { td.dataset.o = td.innerHTML; }
		td.innerHTML = d.total_html; var b = ed(td, 'টোটাল/অগ্রিম বদলান');
		b.addEventListener('click', function (e) { e.preventDefault(); openTotalModal(r, DATA[oid(r)] || d); });
	}
	function openShipModal(r, d) {
		var s = d.ship;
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
				enhance(r, j.data); m.close(); afterSave(r);
			}).catch(function () { mmsg(m, 'নেটওয়ার্ক ত্রুটি', false); });
		});
	}
	function renderShip(r, d) {
		var td = cell(r, 'shipping_address'); if (!td) { return; }
		td.innerHTML = d.ship_html; var b = ed(td, 'Ship to এডিট');
		b.addEventListener('click', function (e) { e.preventDefault(); openShipModal(r, DATA[oid(r)] || d); });
	}
	/* ---- অর্ডার প্রিভিউ (চোখ আইকন) মডালে এডিট আইকন ---- */
	var pvId = 0;
	function rowById(id) { return document.getElementById('order-' + id) || document.getElementById('post-' + id); }
	document.addEventListener('click', function (e) { var a = e.target.closest ? e.target.closest('a.order-preview') : null; if (a) { pvId = +a.getAttribute('data-order-id') || 0; } }, true);
	function pvBtn(txt, title, fn) { var b = document.createElement('button'); b.type = 'button'; b.className = 'hc-pv-b'; b.title = title; b.innerHTML = txt; guard(b); b.addEventListener('click', function (e) { e.preventDefault(); fn(); }); return b; }
	/* প্রিভিউ মডালের স্ট্যাটাস মার্ক বর্তমান ডেটার সাথে মেলাও */
	function syncMark(pv, id) {
		var d = DATA[id], mk = pv && pv.querySelector('mark.order-status'); if (!d || !mk) { return; }
		mk.className = 'order-status status-' + d.status; var sp = mk.querySelector('span'); if (sp) { sp.textContent = statusLabel(d.status); } else { mk.textContent = statusLabel(d.status); }
	}
	/* ফোন নাম্বারে WhatsApp / Telegram / Viber / IMO বাটন */
	function bdNum(t) { var n = String(t || '').replace(/[^\d]/g, ''); if (/^880/.test(n)) { return n; } if (/^0/.test(n)) { return '88' + n; } return n.length === 10 ? '880' + n : n; }
	(function () { var st = document.createElement('style'); st.textContent = '.hc-ct{display:inline-flex;gap:4px;margin-left:6px;vertical-align:middle}.hc-ct a,.hc-ct button{display:inline-block;padding:1px 6px;font-size:11px;line-height:18px;border-radius:3px;color:#fff!important;text-decoration:none!important;border:0;cursor:pointer}'; document.head.appendChild(st); })();
	function addContacts(pv) {
		var K = C.ct || { mode: 'text', items: [{ k: 'wa', l: 'WhatsApp', c: '#25d366', u: 'https://wa.me/{num}', i: '' }, { k: 'tg', l: 'Telegram', c: '#229ed9', u: 'https://t.me/{plus}', i: '' }, { k: 'vb', l: 'Viber', c: '#7360f2', u: 'viber://chat?number=%2B{num}', i: '' }, { k: 'imo', l: 'IMO', c: '#1a8cff', u: 'copy>https://imo.im/', i: '' }] };
		[].forEach.call(pv.querySelectorAll('a[href^="tel:"]'), function (a) {
			if (a.nextElementSibling && (a.nextElementSibling.classList.contains('hc-ct') || a.nextElementSibling.classList.contains('hc-cis'))) { return; }
			var n = bdNum(a.textContent); if (!n) { return; }
			var w = document.createElement('span'); w.className = 'hc-cis';
			K.items.forEach(function (x) {
				var u = x.u, cp = u.indexOf('copy>') === 0; if (cp) { u = u.slice(5); }
				u = u.replace(/\{num\}/g, n).replace(/\{plus\}/g, '+' + n).replace(/\{local\}/g, '0' + n.slice(3));
				var l = document.createElement('a'); l.className = 'hc-ci'; l.href = u; l.target = '_blank'; l.rel = 'noopener'; l.style.background = x.c; l.title = x.l + ' +' + n;
				l.innerHTML = (K.mode === 'text' ? '' : x.i) + (K.mode === 'icon' ? '' : '<span>' + esc(x.l) + '</span>');
				if (cp) { l.addEventListener('click', function () { try { navigator.clipboard.writeText('+' + n); } catch (e) {} l.title = 'নাম্বার কপি হয়েছে — অ্যাপে সার্চ করুন'; }); }
				w.appendChild(l);
			});
			a.parentNode.insertBefore(w, a.nextSibling);
		});
	}

	/* ---- আইটেম এডিট মডাল: পণ্য যোগ/বাদ, পরিমাণ ও অ্যামাউন্ট ---- */
	function openItemsModal(r, d) {
		var rows2 = (d.items || []).map(function (x) { var q = +x.qty || 1; return { id: x.id, pid: x.pid, name: x.name, sku: x.sku, qty: q, total: +x.total || 0, unit: (+x.total || 0) / q, del: false }; });
		var m = modal('অর্ডার #' + oid(r) + ' — আইটেম', '<div class="hc-it"></div><label>পণ্য যোগ করুন<input class="q" placeholder="নাম বা SKU লিখুন…" autocomplete="off"></label><div class="hc-sr"></div><div class="hc-mf-row"><button type="button" class="button button-primary s">সেভ</button><button type="button" class="button c">বাতিল</button></div>');
		m.querySelector('.hc-mf').style.maxWidth = '640px';
		var box = m.querySelector('.hc-it');
		function f2(n) { return String(Math.round(n * 100) / 100); }
		function draw() {
			box.innerHTML = '<table class="widefat striped hc-ittb"><thead><tr><th>পণ্য</th><th style="width:70px">পরিমাণ</th><th style="width:100px">টোটাল ৳</th><th style="width:30px"></th></tr></thead><tbody>' + rows2.map(function (x, i) {
				return '<tr' + (x.del ? ' style="opacity:.4;text-decoration:line-through"' : '') + '><td>' + esc(x.name) + (x.sku ? '<br><small>' + esc(x.sku) + '</small>' : '') + '</td><td><input type="number" min="1" step="1" data-i="' + i + '" class="iq" value="' + esc(x.qty) + '"></td><td><input type="number" min="0" step="0.01" data-i="' + i + '" class="it" value="' + esc(f2(x.total)) + '"></td><td><button type="button" class="button-link hc-rm" data-i="' + i + '" title="বাদ দিন / ফিরিয়ে আনুন">' + (x.del ? '↺' : '✕') + '</button></td></tr>';
			}).join('') + '</tbody></table>';
		}
		draw();
		box.addEventListener('input', function (e) {
			var i = e.target.getAttribute('data-i'); if (i === null) { return; } var x = rows2[+i];
			if (e.target.classList.contains('iq')) { x.qty = Math.max(1, +e.target.value || 1); x.total = x.unit * x.qty; var t = box.querySelector('.it[data-i="' + i + '"]'); if (t) { t.value = f2(x.total); } }
			else if (e.target.classList.contains('it')) { x.total = +e.target.value || 0; x.unit = x.total / (x.qty || 1); }
		});
		box.addEventListener('click', function (e) { var b = e.target.closest ? e.target.closest('.hc-rm') : null; if (!b) { return; } var x = rows2[+b.getAttribute('data-i')]; x.del = !x.del; draw(); });
		var q = m.querySelector('.q'), sr = m.querySelector('.hc-sr'), tm;
		q.addEventListener('input', function () {
			clearTimeout(tm); var v = q.value.trim(); if (v.length < 2) { sr.innerHTML = ''; return; }
			tm = setTimeout(function () { post('hc_ol_psearch', { q: v }).then(function (j) {
				sr.innerHTML = j.success && j.data.length ? j.data.map(function (p, i) { return '<div class="hc-srr" data-i="' + i + '" style="padding:5px 8px;border:1px solid #dcdcde;margin-top:3px;cursor:pointer">' + esc(p.name) + ' <small>' + esc(p.sku) + ' · ৳' + esc(p.price) + '</small></div>'; }).join('') : '<small>পাওয়া যায়নি</small>';
				sr._d = j.data || [];
			}); }, 300);
		});
		sr.addEventListener('click', function (e) {
			var el = e.target.closest ? e.target.closest('.hc-srr') : null; if (!el) { return; }
			var p = sr._d[+el.getAttribute('data-i')]; rows2.push({ id: 0, pid: p.id, name: p.name, sku: p.sku, qty: 1, total: +p.price || 0, unit: +p.price || 0, del: false });
			sr.innerHTML = ''; q.value = ''; draw();
		});
		m.querySelector('.c').addEventListener('click', m.close);
		m.querySelector('.s').addEventListener('click', function () {
			var live = rows2.filter(function (x) { return !x.del; }).length + 0; if (!live) { mmsg(m, 'অন্তত একটি আইটেম রাখুন', false); return; }
			var arr = rows2.filter(function (x) { return !(x.del && !x.id); }).map(function (x) { return x.id ? { id: x.id, qty: x.del ? 0 : x.qty, total: f2(x.total) } : { pid: x.pid, qty: x.qty, total: f2(x.total) }; });
			var btn = this; btn.disabled = true;
			post('hc_ol_save', { id: oid(r), field: 'items', items: JSON.stringify(arr) }).then(function (j) {
				btn.disabled = false; if (!j.success) { mmsg(m, j.data || 'ব্যর্থ', false); return; }
				enhance(r, j.data); m.close(); afterSave(r);
			}).catch(function () { btn.disabled = false; mmsg(m, 'নেটওয়ার্ক ত্রুটি', false); });
		});
	}
	function openShippingModal(r, d) {
		var sm = d.sm || { t: '', c: '0' };
		var m = modal('অর্ডার #' + oid(r) + ' — শিপিং মেথড ও চার্জ', '<label>শিপিং মেথড (নাম)<input class="mt" value="' + esc(sm.t) + '" placeholder="যেমন Free shipping, ঢাকা সিটি, কুরিয়ার"></label><label>শিপিং চার্জ ৳<input type="number" min="0" step="0.01" class="mc" value="' + esc(sm.c || '0') + '"></label><div class="hc-mf-row"><button type="button" class="button button-primary s">সেভ</button><button type="button" class="button c">বাতিল</button></div>');
		m.querySelector('.c').addEventListener('click', m.close);
		m.querySelector('.s').addEventListener('click', function () {
			var btn = this; btn.disabled = true;
			post('hc_ol_save', { id: oid(r), field: 'shipping', mt: m.querySelector('.mt').value, mc: m.querySelector('.mc').value }).then(function (j) {
				btn.disabled = false; if (!j.success) { mmsg(m, j.data || 'ব্যর্থ', false); return; }
				enhance(r, j.data); m.close(); afterSave(r);
			}).catch(function () { btn.disabled = false; mmsg(m, 'নেটওয়ার্ক ত্রুটি', false); });
		});
	}
	function pvExtras(pv, id, r) {
		var D = function () { return DATA[id]; };
		/* স্লিপ বাটন */
		var pay = [].filter.call(pv.querySelectorAll('strong'), function (x) { return /payment via/i.test(x.textContent); })[0];
		if (pay && r.querySelector('.hc-slip')) { var sb = document.createElement('button'); sb.type = 'button'; sb.className = 'button button-small hc-slip'; sb.setAttribute('data-id', id); sb.style.marginTop = '4px'; sb.textContent = '🖼 স্লিপ দেখুন'; pay.parentNode.appendChild(document.createElement('br')); pay.parentNode.appendChild(sb); }
		/* শিপিং মেথড এডিট */
		var sm = [].filter.call(pv.querySelectorAll('strong'), function (x) { return /shipping method/i.test(x.textContent); })[0];
		if (sm) { sm.appendChild(pvBtn('✎', 'শিপিং মেথড/চার্জ এডিট', function () { if (D()) { openShippingModal(r, D()); } })); }
		/* আইটেম এডিট */
		var th = pv.querySelector('thead th'); if (th) { th.appendChild(pvBtn('✎ আইটেম', 'পণ্য যোগ/বাদ ও অ্যামাউন্ট', function () { if (D()) { openItemsModal(r, D()); } })); }
		/* নোট */
		var ad = pv.querySelector('.wc-order-preview-addresses');
		if (ad && !pv.querySelector('.hc-pv-notes')) {
			var nb = document.createElement('div'); nb.className = 'hc-pv-notes'; nb.style.cssText = 'padding:0 0 10px;font-size:13px'; nb.innerHTML = '<h2 style="margin:12px 0 4px">অর্ডার নোট</h2><div class="nl"><small>…</small></div>';
			ad.parentNode.insertBefore(nb, ad.nextSibling);
			post('hc_ol_log', { id: id }).then(function (j) {
				var el = nb.querySelector('.nl'); if (!j.success || !j.data.notes.length) { el.innerHTML = '<small>কোনো নোট নেই</small>'; return; }
				el.innerHTML = '<ul style="margin:0;padding-left:16px;list-style:disc">' + j.data.notes.slice(0, 6).map(function (n) { return '<li>' + (n.cu ? '👤 ' : '') + esc(n.c) + ' <small style="color:#646970">— ' + esc(n.by || 'system') + ' · ' + esc(n.t) + '</small></li>'; }).join('') + '</ul>';
			});
		}
	}
	function injectPreview(pv) {
		addContacts(pv);
		if (pv.querySelector('.hc-pv-bar')) { return; }
		var id = pvId; if (!id) { var h = pv.querySelector('h1'); var mm = h && h.textContent.match(/(\d+)/); id = mm ? +mm[1] : 0; }
		var r = id ? rowById(id) : null; if (!r) { return; }
		syncMark(pv, id); pvExtras(pv, id, r);
		var D = function () { return DATA[id]; };
		var bar = document.createElement('div'); bar.className = 'hc-pv-bar';
		bar.appendChild(pvBtn('✎ স্ট্যাটাস/নোট', 'স্ট্যাটাস বদলান / নোট লিখুন', function () { if (D()) { openStatusModal(r, D()); } }));
		bar.appendChild(pvBtn('✎ টোটাল/অগ্রিম', 'অ্যামাউন্ট বদলান', function () { if (D()) { openTotalModal(r, D()); } }));
		bar.appendChild(pvBtn('✎ Ship to', 'ঠিকানা এডিট', function () { if (D()) { openShipModal(r, D()); } }));
		bar.appendChild(pvBtn('🕘 লগ', 'লগ ও নোট', function () { showLog(r); }));
		var hd = pv.querySelector('.wc-backbone-modal-header') || pv.querySelector('header'); if (hd) { hd.appendChild(bar); } else { pv.insertBefore(bar, pv.firstChild); }
		/* কনটেক্সট আইকন: স্ট্যাটাস, শিপিং শিরোনাম, টোটাল */
		var mk = pv.querySelector('mark.order-status'); if (mk) { mk.parentNode.insertBefore(pvBtn('✎', 'স্ট্যাটাস/নোট', function () { if (D()) { openStatusModal(r, D()); } }), mk.nextSibling); }
		[].forEach.call(pv.querySelectorAll('h2'), function (h2) { if (/ship/i.test(h2.textContent)) { h2.appendChild(pvBtn('✎', 'Ship to এডিট', function () { if (D()) { openShipModal(r, D()); } })); } });
		var tf = pv.querySelectorAll('tfoot tr'); if (tf.length) { var last = tf[tf.length - 1].querySelector('td:last-child, th:last-child'); if (last) { last.appendChild(pvBtn('✎', 'টোটাল/অগ্রিম', function () { if (D()) { openTotalModal(r, D()); } })); } }
	}
	new MutationObserver(function (ms) {
		ms.forEach(function (m) { [].forEach.call(m.addedNodes, function (n) {
			if (n.nodeType !== 1) { return; }
			var pv = n.matches && n.matches('.wc-order-preview') ? n : (n.querySelector ? n.querySelector('.wc-order-preview') : null);
			if (!pv && n.closest) { pv = n.closest('.wc-order-preview'); }
			if (pv) { setTimeout(function () { injectPreview(pv); }, 0); }
		}); });
	}).observe(document.body, { childList: true, subtree: true });
	function enhance(r, d) {
		if (!d) { return; }
		DATA[oid(r)] = d;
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
