/* f7 — PDP (মোবাইল/ট্যাবলেট): কোনো CSS/প্লাগইন তথ্য-কলামের উচ্চতা আটকে দিলে (কনটেন্ট বাইরে উপচে নিচের সেকশনের ওপর চড়ে) নিজে থেকে ছেড়ে দেয়।
   .pi-scroll থেকে main পর্যন্ত প্রতিটি অভিভাবক পরীক্ষা: scrollHeight > clientHeight হলে height/max-height খুলে দেয়। */
(function () {
  'use strict';
  var root = document.querySelector('main[data-pdp]'); var col = document.querySelector('.pi-scroll');
  if (!root || !col) return;
  var logged = {};
  function unclamp() {
    if (window.innerWidth >= 992) return;
    var el = col;
    while (el && el !== root.parentNode) {
      if (el.scrollHeight > el.clientHeight + 3) {
        var cs = getComputedStyle(el);
        if (cs.display !== 'inline' && (cs.height !== 'auto' || cs.maxHeight !== 'none' || cs.overflowY !== 'visible')) {
          el.style.setProperty('height', 'auto', 'important');
          el.style.setProperty('max-height', 'none', 'important');
          el.style.setProperty('overflow', 'visible', 'important');
          var k = (el.className || el.tagName) + ''; if (!logged[k]) { logged[k] = 1; try { console.info('[HitsCam] PDP উচ্চতা ছাড়া হলো:', el); } catch (e) {} }
        }
      }
      el = el.parentElement;
    }
  }
  var t; function soon() { clearTimeout(t); t = setTimeout(unclamp, 80); }
  ['load', 'resize', 'orientationchange', 'scroll'].forEach(function (e) { window.addEventListener(e, soon, { passive: true }); });
  document.addEventListener('DOMContentLoaded', soon);
  if ('MutationObserver' in window) new MutationObserver(soon).observe(root, { childList: true, subtree: true, attributes: true, attributeFilter: ['hidden', 'style', 'class'] });
  [300, 1000, 2500].forEach(function (ms) { setTimeout(unclamp, ms); });
  unclamp();
})();

/* ডায়াগনস্টিক: পণ্য-URL-এ ?hcdebug=1 যোগ করলে নিচে একটা প্যানেল আসে — কোন এলিমেন্টের মাপ/CSS কত (স্ক্রিনশট পাঠালে সমস্যা ধরা যায়) */
(function () {
  if (!/[?&]hcdebug=1/.test(location.search)) return;
  function run() {
    var sels = ['main[data-pdp]', '.pg-col', '.pg-sticky', '#zoomBox', '#thumbs', '.pg-below-wrap', '.pi-col', '.pi-scroll', '#pBuy', '.trust-row', '.tab-col', '#alsoViewed', '#alsoViewed > div', '#alsoViewed .product-card', '#alsoViewed .pc-body', '#alsoViewed .pc-actions', '#alsoViewed .pc-info'];
    var rows = sels.map(function (s) {
      var e = document.querySelector(s); if (!e) return s + ': —';
      var r = e.getBoundingClientRect(), c = getComputedStyle(e);
      return s + ' | y' + Math.round(r.top + scrollY) + ' h' + Math.round(r.height) + ' sH' + e.scrollHeight + ' | ' + ['position', 'height', 'maxHeight', 'overflowY', 'transform', 'contain', 'contentVisibility', 'order', 'display'].map(function (k) { return k + ':' + c[k]; }).join(' ');
    });
    rows.unshift('viewport ' + innerWidth + 'x' + innerHeight + ' | body.class=' + document.body.className.replace(/\s+/g, ' ').slice(0, 120));
    var p = document.createElement('pre');
    p.style.cssText = 'position:relative;z-index:99999;background:#111;color:#9f9;font:10px/1.35 monospace;padding:8px;margin:0;white-space:pre-wrap;word-break:break-all';
    p.textContent = rows.join('\n'); document.body.appendChild(p);
  }
  window.addEventListener('load', function () { setTimeout(run, 1500); });
})();
