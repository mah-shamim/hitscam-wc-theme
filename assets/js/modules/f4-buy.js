/* f4 — PDP: "Frequently bought together" টিক ব্রাউজার ধরে রাখলে অন্য পণ্য কার্টে যেত; লোডে/ব্যাক-এ আনচেক, কার্টে যোগের পর আনচেক */
(function ($) {
  'use strict';
  const reset = () => $('.up-chk').prop('checked', false);
  reset();
  window.addEventListener('pageshow', reset);
  $(document.body).on('added_to_cart', reset);
})(jQuery);
