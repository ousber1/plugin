/* Page builder preview (inside the editor's frame only): click a block to edit it; links and forms do not
 * navigate away. Messages are exchanged with the editor of the same origin only. */
(function () {
    'use strict';
    if (window.parent === window) return;
    var origin = window.location.origin;
    document.addEventListener('click', function (e) {
        var block = e.target.closest('[data-pb-id]');
        var link = e.target.closest('a, button[type="submit"], form');
        if (link) e.preventDefault();
        if (block) {
            e.preventDefault();
            window.parent.postMessage({ pb: 'select', id: block.getAttribute('data-pb-id') }, origin);
        }
    }, true);
    document.addEventListener('submit', function (e) { e.preventDefault(); }, true);
    window.addEventListener('message', function (ev) {
        if (ev.origin !== origin || !ev.data || ev.data.pb !== 'highlight') return;
        document.querySelectorAll('.pb-selected').forEach(function (n) { n.classList.remove('pb-selected'); });
        if (!ev.data.id) return;
        var target = document.querySelector('[data-pb-id="' + String(ev.data.id).replace(/[^a-z0-9]/gi, '') + '"]');
        if (!target) return;
        target.classList.add('pb-selected');
        if (ev.data.scroll) target.scrollIntoView({ behavior: 'smooth', block: 'center' });
    });
})();
