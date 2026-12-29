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
