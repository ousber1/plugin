/* Admin → Customer portal: add, remove and reorder repeater rows. */
(function () {
  'use strict';
  var n = Date.now();
  document.querySelectorAll('[data-rp]').forEach(function (rp) {
    var tpl = rp.querySelector('[data-rp-tpl]');
    rp.addEventListener('click', function (e) {
      var b = e.target.closest('button'); if (!b || !rp.contains(b)) return;
      var row = b.closest('[data-rp-row]');
      if (b.hasAttribute('data-rp-add')) {
        var html = tpl.innerHTML.replace(/__i__/g, 'n' + (n++));
        var box = document.createElement('div'); box.innerHTML = html;
        var el = box.firstElementChild; rp.insertBefore(el, tpl);
        var f = el.querySelector('input,textarea,select'); if (f) f.focus();
      } else if (b.hasAttribute('data-rp-del') && row) {
        row.remove();
      } else if (b.hasAttribute('data-rp-up') && row && row.previousElementSibling && row.previousElementSibling.hasAttribute('data-rp-row')) {
        rp.insertBefore(row, row.previousElementSibling);
      } else if (b.hasAttribute('data-rp-down') && row && row.nextElementSibling && row.nextElementSibling.hasAttribute('data-rp-row')) {
        rp.insertBefore(row.nextElementSibling, row);
      }
    });
  });
})();
