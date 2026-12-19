/* f5 — চেকআউট: ইমেইল ঘরের পাশে "Gmail" বাটন; ক্লিকে Google উইন্ডো → ইমেইল নিজে বসে (Instant order iframe-এও চলে) */
(function ($) {
  'use strict';
  const T = s => { const d = (window.HC_LANG && window.HC_LANG.dict) || {}; return d[s] != null ? d[s] : s; };
  function add() {
    if (!window.HC_GM || $('#hcGmBtn').length) return;
    const $in = $('#billing_email'); if (!$in.length) return;
    const $b = $('<button type="button" id="hcGmBtn" class="btn btn-outline-secondary btn-sm rounded-pill mt-2 hc-gm"><i class="bi bi-google"></i> Gmail থেকে ইমেইল নিন</button><span class="small text-muted ms-2" id="hcGmMsg"></span>');
    $in.closest('.form-row,.form-group,p,div').first().append($b);
    $('#hcGmBtn').on('click', function () {
      const w = 500, h = 640; let v = null;
      try { v = window.open(HC_GM.url, 'hcgm', 'popup=yes,width=' + w + ',height=' + h + ',left=' + Math.max(0, (screen.width - w) / 2) + ',top=' + Math.max(0, (screen.height - h) / 2)); } catch (e) {}
      $('#hcGmMsg').text(v ? 'Google উইন্ডোতে অ্যাকাউন্ট বেছে নিন…' : 'পপআপ ব্লক — অনুমতি দিয়ে আবার চাপুন।');
    });
  }
  window.addEventListener('message', function (e) {
    if (e.origin !== location.origin || !e.data || !e.data.hcGm) return;
    if (e.data.hcGm === 'ok' && e.data.email) {
      const el = document.getElementById('billing_email'); if (!el) return;
      el.value = e.data.email; ['input', 'change', 'blur'].forEach(t => el.dispatchEvent(new Event(t, { bubbles: true })));
      $('#hcGmMsg').html('<span class="text-success">✓ বসেছে</span>');
    } else { $('#hcGmMsg').html('<span class="text-danger">' + $('<s>').text(e.data.msg || 'ইমেইল পাওয়া যায়নি').html() + '</span>'); }
  });
  $(add); $(document.body).on('updated_checkout', add);
})(jQuery);
