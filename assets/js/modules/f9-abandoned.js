/* f9 — চেকআউটে ফোন/নাম/ঠিকানা দিলেই পরিত্যক্ত-লিড সেভ (ডিবাউন্স) */
(function () {
	if (!window.HC_AB) return;
	var t, last = '';
	function v(id) { var e = document.getElementById(id); return e ? e.value.trim() : ''; }
	function send() {
		var ph = v('billing_phone').replace(/\D/g, ''); if (ph.length < 10) return;
		var a = [v('billing_address_1'), v('billing_city')].filter(Boolean).join(', ');
		var key = ph + '|' + v('billing_first_name') + '|' + a; if (key === last) return; last = key;
		var f = new FormData(); f.append('action', 'hc_ab_save'); f.append('_n', HC_AB.n);
		f.append('phone', v('billing_phone')); f.append('name', v('billing_first_name')); f.append('address', a);
		fetch(HC_AB.ajax, { method: 'POST', body: f, credentials: 'same-origin' }).catch(function () {});
	}
	document.addEventListener('input', function (e) {
		if (e.target && /^billing_/.test(e.target.id || '')) { clearTimeout(t); t = setTimeout(send, 1200); }
	});
	document.addEventListener('change', function (e) { if (e.target && /^billing_/.test(e.target.id || '')) { clearTimeout(t); t = setTimeout(send, 400); } });
})();
