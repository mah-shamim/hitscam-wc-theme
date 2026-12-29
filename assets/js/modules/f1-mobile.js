/* f1 — মোবাইল: অটো-স্লাইড ([data-autoslide]), PDP বক্স রিভিল অ্যানিমেশন, ফ্লোটিং অ্যাকশন বারের বাটন */
(function ($) {
  'use strict';
  const mq = window.matchMedia('(max-width:767.98px)');
  const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  /* --- [data-autoslide]: মোবাইলে সোয়াইপ-স্লাইডার নিজে নিজে পরেরটায় যায়; স্পর্শ/ফোকাসে থামে --- */
  function autoslide(el) {
    let paused = false, resume = null, visible = true;
    const step = () => {
      if (!mq.matches || paused || !visible || document.hidden || reduce) return;
      const k = el.children; if (k.length < 2 || el.scrollWidth <= el.clientWidth + 4) return;
      const w = k[1].offsetLeft - k[0].offsetLeft || k[0].getBoundingClientRect().width;
      const max = el.scrollWidth - el.clientWidth; let next = el.scrollLeft + w;
      if (next > max - 6) { next = el.scrollLeft >= max - 6 ? 0 : max; }
      el.scrollTo({ left: next, behavior: 'smooth' });
    };
    const hold = () => { paused = true; clearTimeout(resume); };
    const free = () => { clearTimeout(resume); resume = setTimeout(() => { paused = false; }, 4500); };
    ['touchstart', 'pointerdown', 'mouseenter', 'focusin'].forEach(e => el.addEventListener(e, hold, { passive: true }));
    ['touchend', 'touchcancel', 'mouseleave', 'focusout'].forEach(e => el.addEventListener(e, free, { passive: true }));
    if ('IntersectionObserver' in window) { new IntersectionObserver(es => { visible = es[0].isIntersecting; }, { threshold: .3 }).observe(el); }
    setInterval(step, 2800);
  }
  $('[data-autoslide]').each(function () { autoslide(this); });

  /* --- PDP: দাম-কমলে/ডেলিভারি বক্স স্ক্রলে ঢুকলে রিভিল --- */
  const $below = $('.pg-below'); 
  if ($below.length && 'IntersectionObserver' in window && !reduce) {
    document.documentElement.classList.add('hc-anim');
    const io = new IntersectionObserver((es) => { es.forEach(e => { if (e.isIntersecting) { e.target.classList.add('hc-in'); io.unobserve(e.target); } }); }, { threshold: .15, rootMargin: '0px 0px -8% 0px' });
    $below.children().each(function () { io.observe(this); });
    setTimeout(() => $below.children().addClass('hc-in'), 6000); // ফলব্যাক
  }

  /* --- ফ্লোটিং বার: আসল বাটনে প্রক্সি (গ্রুপ/ভ্যারিয়েশন লজিক একই থাকে) --- */
  $(document).on('click', '#bbAdd', () => { const b = document.querySelector('.p-add'); if (b) b.click(); }); // নেটিভ ক্লিক: jQuery trigger নেটিভ হ্যান্ডলারসহ দুবার চালাত
  $(document).on('click', '#bbWa', () => { const b = document.querySelector('#pWa'); if (b) b.click(); });
})(jQuery);
