/* f6 — স্টিকি হেডারের আসল নিচের প্রান্ত (অ্যাডমিন বারসহ) --hdr-h এ বসায়, যাতে স্টিকি ফ্রি-ডেলিভারি বার মেনুর নিচে না ঢোকে */
(function () {
  'use strict';
  function fix() {
    const h = document.querySelector('.site-header'); if (!h) return;
    const ab = document.getElementById('wpadminbar'); const abH = ab && getComputedStyle(ab).position === 'fixed' ? ab.offsetHeight : 0;
    const top = Math.max(parseFloat(getComputedStyle(h).top) || 0, abH);
    document.documentElement.style.setProperty('--hdr-h', (h.offsetHeight + top) + 'px');
  }
  fix(); window.addEventListener('load', fix); window.addEventListener('resize', fix);
  if (document.fonts && document.fonts.ready) document.fonts.ready.then(fix);
  if (window.ResizeObserver) { const h = document.querySelector('.site-header'); if (h) new ResizeObserver(fix).observe(h); }
  setTimeout(fix, 600);
})();
