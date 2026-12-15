/* ভাষা বদল (বাংলা ⇄ English) ও বাংলা/ইংরেজি অঙ্ক।
   কৌশল (v3.3.0): সোর্স বাংলা; ভাষা/অভিধান সার্ভার থেকে আসে (window.HC_LANG, ডিফল্ট English)। English বাছলে পেজের টেক্সট নোড/প্লেসহোল্ডার একটি অভিধান (EN) ও কিছু প্যাটার্ন দিয়ে অনুবাদ হয়,
   MutationObserver দিয়ে পরে যোগ হওয়া অংশও (কার্ড, কার্ট) অনুবাদ হয়। বাংলায় ফিরতে পেজ রিলোড হয়।
   অভিধানে না থাকা লেখা বাংলাতেই থাকে — নতুন লেখা পেলে নিচের EN তে যোগ করুন। */
(function ($) {
  'use strict';
  const S = { get(k) { try { return localStorage.getItem(k); } catch (e) { return null; } }, set(k, v) { try { localStorage.setItem(k, v); } catch (e) {} } };
  const C = window.HC_LANG || { cur: 'bn', src: 'bn', list: [], dict: {} };
  const SRC = C.src || 'bn', lang = C.cur || SRC, dig = S.get('hc_dig') === 'bn' ? 'bn' : 'en';
  const EN = C.dict || {};
  const RULES = [
    [/^\(([\d০-৯]+) রিভিউ\)$/, '($1 reviews)'],
    [/^(\d+)টি পণ্য পাওয়া গেছে$/, '$1 products found'], [/^(\d+)টি পণ্য$/, '$1 products'], [/^মাত্র (\d+)টি বাকি!?$/, 'Only $1 left!'], [/^আজ (\d+) জন দেখেছেন · সর্বশেষ অর্ডার (.*)$/, '$1 people viewed today'],
    [/^এই পণ্য কার্টে আছে \((\d+)টি\)$/, 'In your cart ($1)'], [/^(\d+) রিভিউ$/, '$1 reviews'], [/^আরও ৳([\d,]+) এর পণ্য কার্টে যোগ করুন এবং পান ফ্রি শিপিং!$/, 'Add ৳$1 more to get free shipping!']
  ];
  const ATTR = ['placeholder', 'title', 'aria-label', 'alt'];
  const BN2EN = d => '০১২৩৪৫৬৭৮৯'.indexOf(d);
  const EN2BN = d => '০১২৩৪৫৬৭৮৯'[d];
  const skip = n => { const p = n.parentNode; if (!p) return true; const t = p.nodeName; return t === 'SCRIPT' || t === 'STYLE' || t === 'TEXTAREA' || t === 'CODE' || t === 'NOSCRIPT' || (p.closest && p.closest('[data-nolang],.lang-sw,#pSku')); };
  function tr(str) {
    const m = str.match(/^(\s*)([\s\S]*?)(\s*)$/), core = m[2];
    if (!core) return str;
    let out = EN[core];
    if (out == null && lang === 'en') for (const r of RULES) if (r[0].test(core)) { out = core.replace(r[0], r[1]); break; }
    return out == null ? str : m[1] + out + m[3];
  }
  function fixNode(n) {
    if (n.nodeType === 3) {
      if (skip(n)) return; let v = n.nodeValue, o = v;
      if (lang !== SRC) v = tr(v);
      if (dig === 'bn') v = v.replace(/[0-9]/g, d => EN2BN(+d));
      if (v !== o) n.nodeValue = v;
    } else if (n.nodeType === 1 && !/^(SCRIPT|STYLE)$/.test(n.nodeName)) {
      if (lang !== SRC) ATTR.forEach(a => { const v = n.getAttribute && n.getAttribute(a); if (v) { const t = tr(v); if (t !== v) n.setAttribute(a, t); } });
      for (let c = n.firstChild; c; c = c.nextSibling) fixNode(c);
    }
  }
  $(document).on('click', '.lang-sw button', function () {
    const l = $(this).data('l'), d = $(this).data('d');
    if (l) { S.set('hc_lang', l); try { document.cookie = 'hc_lang=' + encodeURIComponent(l) + ';path=/;max-age=31536000;SameSite=Lax'; } catch (e) {} }
    if (d) S.set('hc_dig', dig === 'bn' ? 'en' : 'bn');
    location.reload();
  });
  if (lang === SRC && dig === 'en') { $(function () { addSwitch(); }); return; }
  let busy = false;
  function run(root) { if (busy) return; busy = true; try { fixNode(root); } finally { busy = false; } }
  function addSwitch() {
    const $t = $('.topbar .container').first(); if (!$t.length || $('.lang-sw').length) return;
    const btn = (C.list || []).map(x => `<button type="button" data-l="${x.c}" class="${lang === x.c ? 'on' : ''}" aria-pressed="${lang === x.c}" title="${x.l}">${x.s}</button>`).join('');
    $t.append(`<span class="lang-sw" data-nolang role="group" aria-label="Language">${btn}<button type="button" data-d="1" class="${dig === 'bn' ? 'on' : ''}" aria-pressed="${dig === 'bn'}" title="Digits / অঙ্ক">০১২</button></span>`);
  }

  $(function () {
    addSwitch();
    document.documentElement.lang = lang;
    run(document.body);
    new MutationObserver(ms => { if (busy) return; ms.forEach(m => { m.addedNodes.forEach(n => run(n)); if (m.type === 'characterData') run(m.target); }); }).observe(document.body, { childList: true, subtree: true, characterData: true });
  });
})(jQuery);
