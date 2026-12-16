/* e16 — ফলো/সাবস্ক্রাইব: পপআপ উইন্ডো + মডাল (অটো-ক্লোজ টাইমার, উইন্ডো বন্ধ হলে মডাল নিজে বন্ধ) */
(function ($) {
  'use strict';
  const D = () => window.HC_FOLLOW || null;
  const key = 'hcFollowDone';
  const done = () => { let d = {}; try { d = JSON.parse(localStorage.getItem(key) || '{}'); } catch (e) {} ((D() || {}).done || []).forEach(k => { d[k] = 1; }); return d; };
  const mark = k => { if ((D() || {}).user && window.HCS && HCS.post) { HCS.post('hc_follow_mark', { net: k }); const x = D(); (x.done = x.done || []).push(k); } try { const d = done(); d[k] = Date.now(); localStorage.setItem(key, JSON.stringify(d)); } catch (e) {} };
  const net = k => ((D() || {}).nets || []).find(n => n.key === k);
  const esc = s => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  let win = null, poll = null, tick = null, modal = null;

  function btn(n) {
    const ok = done()[n.key];
    return '<button type="button" class="follow-btn" data-hc-follow="' + esc(n.key) + '" style="background:' + esc(n.color) + '"><i class="bi ' + esc(n.icon) + '"></i> ' + esc(n.btn) + (ok ? ' ✓' : '') + '</button>';
  }
  /* Instant order মডালের ওপরের স্ট্রিপ */
  function strip(where) {
    const d = D(); if (!d) return '';
    const l = d.nets.filter(n => n.where.indexOf(where) > -1); if (!l.length) return '';
    return '<div id="hcFollowStrip" class="follow-strip"><span class="small text-muted">আমাদের সাথে থাকুন:</span> ' + l.map(btn).join(' ') + '</div>';
  }
  window.HCFollow = { strip: strip, open: open };

  function stop() { clearInterval(poll); clearInterval(tick); poll = tick = null; }
  function closeAll() {
    stop();
    try { if (win && !win.closed) win.close(); } catch (e) {}
    win = null;
    if (modal) modal.hide();
  }
  function build() {
    if (document.getElementById('followModal')) return;
    $('body').append('<div class="modal fade" id="followModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><div class="modal-content">' +
      '<div class="modal-header"><h5 class="modal-title fw-bold" id="fmTitle"></h5><button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="বন্ধ"></button></div>' +
      '<div class="modal-body"><p id="fmMsg" class="mb-2"></p><div class="progress mb-2" id="fmBarWrap" style="height:6px"><div class="progress-bar bg-danger" id="fmBar" style="width:100%;transition:width 1s linear"></div></div>' +
      '<div class="small text-muted mb-3" id="fmTime"></div><div id="fmPosts" class="mb-2"></div>' +
      '<div class="d-flex gap-2 flex-wrap"><button type="button" class="btn btn-brand rounded-pill" id="fmReopen"><i class="bi bi-box-arrow-up-right"></i> আবার খুলুন</button><button type="button" class="btn btn-success rounded-pill" id="fmVerify" style="display:none"><i class="bi bi-google"></i> Google দিয়ে যাচাই করুন</button><button type="button" class="btn btn-outline-secondary rounded-pill" id="fmSkip">পরে করব</button></div></div></div></div></div>');
    document.getElementById('followModal').addEventListener('hidden.bs.modal', function () { stop(); try { if (win && !win.closed) win.close(); } catch (e) {} win = null; });
    $('#fmSkip').on('click', closeAll);
    $('#fmVerify').on('click', verify);
    $('#fmReopen').on('click', function () { const u = $(this).data('u'); if (u) launch(u, $(this).data('k')); });
  }
  function startTimer() {
    const sec = +(D() || {}).sec || 0; clearInterval(tick); tick = null;
    if (sec <= 0) { $('#fmBarWrap,#fmTime').hide(); return; }
    let left = sec; $('#fmBarWrap,#fmTime').show(); $('#fmBar').css({ transition: 'none', width: '100%' });
    setTimeout(() => $('#fmBar').css('transition', 'width 1s linear'), 30);
    const show = () => { $('#fmTime').text(left + ' সেকেন্ড পরে নিজে বন্ধ হবে'); $('#fmBar').css('width', (left / sec * 100) + '%'); };
    show();
    tick = setInterval(function () { left--; if (left <= 0) { closeAll(); } else { show(); } }, 1000);
  }
  function thanks(msg) { $('#fmVerify').hide(); $('#fmMsg').html('<i class="bi bi-check-circle-fill text-success"></i> ' + msg); $('#fmBarWrap,#fmTime').hide(); clearInterval(tick); setTimeout(closeAll, 1200); }
  function closed(k) {
    stop(); mark(k); refresh();
    const d = D();
    if (k === 'youtube' && d.ytv && (d.ver || []).indexOf(k) < 0) { // লগইন গ্রাহক: Google দিয়ে সত্যিই সাবস্ক্রাইব করেছে কিনা যাচাই
      $('#fmMsg').html('সাবস্ক্রাইব করেছেন? Google দিয়ে একবার যাচাই করে নিন।'); $('#fmVerify').show().prop('disabled', false); startTimer();
    } else { thanks('ধন্যবাদ!'); }
  }
  function launch(url, k) {
    const d = D(), w = d.w || 520, h = d.h || 680;
    const l = Math.max(0, (screen.width - w) / 2), t = Math.max(0, (screen.height - h) / 2);
    let p = null;
    $('#fmVerify').hide();
    try { p = window.open(url, 'hcfollow', 'popup=yes,width=' + w + ',height=' + h + ',left=' + l + ',top=' + t); } catch (e) {}
    win = p; stop();
    if (!p) { // পপআপ ব্লক: নতুন ট্যাবের লিংক দেখান, টাইমার চলবে
      $('#fmMsg').html('পপআপ ব্লক হয়েছে। <a href="' + esc(url) + '" target="_blank" rel="noopener" class="fw-bold">এখানে ক্লিক করে খুলুন</a>, কাজ শেষে এই বক্স বন্ধ করুন।');
    } else {
      $('#fmMsg').text('নতুন উইন্ডোতে ফলো / সাবস্ক্রাইব করুন। শেষ হলে ওই উইন্ডো বন্ধ করুন — এই বক্স নিজে বন্ধ হয়ে যাবে।');
      poll = setInterval(function () { let c = true; try { c = !win || win.closed; } catch (e) {} if (c) { closed(k); } }, 500);
    }
    startTimer();
  }
  function verify() {
    const d = D(), w = 520, h = 680; $('#fmVerify').prop('disabled', true);
    let v = null; try { v = window.open(d.ytv, 'hcyt', 'popup=yes,width=' + w + ',height=' + h + ',left=' + Math.max(0, (screen.width - w) / 2) + ',top=' + Math.max(0, (screen.height - h) / 2)); } catch (e) {}
    $('#fmMsg').text('Google উইন্ডোতে অনুমতি দিন…');
    if (!v) { $('#fmMsg').html('পপআপ ব্লক হয়েছে — ব্রাউজারে পপআপ অনুমতি দিয়ে আবার চাপুন।'); $('#fmVerify').prop('disabled', false); return; }
    const t = setInterval(function () { let c = false; try { c = v.closed; } catch (e) {} if (c) { clearInterval(t); $('#fmVerify').prop('disabled', false); } }, 600);
  }
  window.addEventListener('message', function (e) {
    if (e.origin !== location.origin || !e.data || !e.data.hcYt) return;
    const r = e.data.hcYt, d = D();
    if (r === 'ok') { (d.ver = d.ver || []).push('youtube'); (d.done = d.done || []).push('youtube'); refresh(); thanks('যাচাই সম্পন্ন — আপনি সাবস্ক্রাইবার! ধন্যবাদ।'); }
    else { $('#fmVerify').show().prop('disabled', false); $('#fmMsg').html('<i class="bi bi-exclamation-circle text-danger"></i> ' + esc(e.data.msg || 'যাচাই হয়নি')); }
  });
  function open(k, postUrl) {
    const n = net(k); if (!n) return;
    const url = postUrl || n.url;
    if (!window.bootstrap) { window.open(url, '_blank', 'noopener'); return; }
    build();
    $('#fmTitle').html('<i class="bi ' + esc(n.icon) + '" style="color:' + esc(n.color) + '"></i> ' + esc(n.label) + ' — ' + esc(n.btn));
    $('#fmReopen').data({ u: url, k: k });
    $('#fmPosts').html(n.posts.length ? '<div class="small text-muted mb-1">এই পণ্যের পোস্ট:</div>' + n.posts.map(p => '<a href="' + esc(p.url) + '" data-hc-follow-post="' + esc(p.url) + '" data-net="' + esc(k) + '" class="d-block small mb-1"><i class="bi ' + esc(n.icon) + '"></i> ' + esc(p.title || n.label + ' পোস্ট') + '</a>').join('') : '');
    modal = bootstrap.Modal.getOrCreateInstance(document.getElementById('followModal'));
    modal.show();
    launch(url, k); // ক্লিক ইভেন্টের ভেতরেই — পপআপ ব্লকার এড়াতে
  }
  function refresh() { $('#hcFollowStrip').replaceWith(strip('order')); }

  $(document).on('click', '[data-hc-follow]', function (e) { e.preventDefault(); open($(this).data('hc-follow')); });
  $(document).on('click', '[data-hc-follow-post]', function (e) { e.preventDefault(); open($(this).data('net'), $(this).attr('data-hc-follow-post')); });
})(jQuery);
