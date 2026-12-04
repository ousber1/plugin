/* Production : Kanban (glisser-déposer), lignes du formulaire, cases « terminé », temps machine. */
(function () {
  'use strict';

  /* ---------- Kanban ---------- */
  var board = document.getElementById('kanban');
  if (board && board.dataset.canMove === '1') {
    var dragged = null, origin = null;
    board.addEventListener('dragstart', function (e) {
      var card = e.target.closest('.hoc-kanban-card');
      if (!card) { return; }
      dragged = card; origin = card.parentElement;
      card.classList.add('is-dragging');
      e.dataTransfer.effectAllowed = 'move';
      e.dataTransfer.setData('text/plain', card.dataset.id);
    });
    board.addEventListener('dragend', function () {
      if (dragged) { dragged.classList.remove('is-dragging'); }
      board.querySelectorAll('.is-over').forEach(function (z) { z.classList.remove('is-over'); });
    });
    board.addEventListener('dragover', function (e) {
      var zone = e.target.closest('[data-drop]');
      if (!zone || !dragged) { return; }
      e.preventDefault();
      board.querySelectorAll('.is-over').forEach(function (z) { if (z !== zone) { z.classList.remove('is-over'); } });
      zone.classList.add('is-over');
    });
    board.addEventListener('drop', function (e) {
      var zone = e.target.closest('[data-drop]');
      if (!zone || !dragged) { return; }
      e.preventDefault();
      zone.classList.remove('is-over');
      if (zone === origin) { return; }
      move(dragged, zone);
    });
    // Alternative au glisser-déposer (écrans tactiles, clavier)
    board.addEventListener('change', function (e) {
      var sel = e.target.closest('[data-move]');
      if (!sel) { return; }
      var zone = board.querySelector('.hoc-kanban-col[data-status="' + sel.value + '"] [data-drop]');
      if (zone) { move(sel.closest('.hoc-kanban-card'), zone); }
    });
    function move(card, zone) {
      var from = card.parentElement, status = zone.closest('[data-status]').dataset.status;
      if (zone === from) { return; }
      var sel = card.querySelector('[data-move]'), prev = from.closest('[data-status]').dataset.status;
      zone.prepend(card);
      recount();
      var fd = new FormData(); fd.append('status', status);
      HOC.fetchJson(HOC.withId(board.dataset.statusUrl, card.dataset.id), { method: 'POST', body: fd })
        .then(function (r) {
          if (!r || !r.success) { throw new Error((r && r.message) || 'Erreur'); }
          if (sel) { syncSelect(sel, status); }
        })
        .catch(function (err) {
          from.prepend(card); recount(); if (sel) { syncSelect(sel, prev); }
          alert(err.message || 'Changement de statut impossible.');
        });
    }
    function syncSelect(sel, status) {
      Array.prototype.forEach.call(sel.options, function (o) {
        o.textContent = o.value === status ? 'Déplacer vers…' : (o.dataset.label || o.textContent);
      });
      sel.value = status;
    }
    function recount() {
      board.querySelectorAll('.hoc-kanban-col').forEach(function (col) {
        col.querySelector('[data-count]').textContent = col.querySelectorAll('.hoc-kanban-card').length;
      });
    }
  }

  /* ---------- Formulaire : lignes ---------- */
  var rows = document.getElementById('rows'), tpl = document.getElementById('rowTpl'), add = document.getElementById('addRow');
  if (rows && tpl && add) {
    var n = rows.querySelectorAll('[data-row]').length + 100;
    add.addEventListener('click', function () {
      var html = tpl.innerHTML.replace(/__i__/g, String(n++));
      var tb = document.createElement('tbody');
      tb.innerHTML = html;
      var tr = tb.firstElementChild;
      rows.appendChild(tr);
      if (HOC.initLookups) { HOC.initLookups(tr); }
      var d = tr.querySelector('[data-desc]'); if (d) { d.focus(); }
    });
    rows.addEventListener('click', function (e) {
      var b = e.target.closest('[data-remove]');
      if (!b) { return; }
      if (rows.querySelectorAll('[data-row]').length > 1) { b.closest('[data-row]').remove(); }
      else { b.closest('[data-row]').querySelectorAll('input:not([type=hidden]), textarea').forEach(function (i) { i.value = ''; }); }
    });
    // Produit choisi : description préremplie si vide
    rows.addEventListener('hoc:lookup', function (e) {
      var tr = e.target.closest('[data-row]'), d = tr && tr.querySelector('[data-desc]');
      if (d && !d.value.trim() && e.detail) { d.value = e.detail.name; }
    });
  }

  /* ---------- Fiche : lignes terminées ---------- */
  document.querySelectorAll('[data-toggle-item]').forEach(function (cb) {
    cb.addEventListener('change', function () {
      cb.disabled = true;
      HOC.fetchJson(cb.dataset.toggleItem, { method: 'POST', body: new FormData() }).then(function (r) {
        cb.disabled = false;
        if (!r || !r.success) { throw new Error(); }
        cb.checked = !!r.done;
        cb.closest('tr').classList.toggle('text-body-secondary', !!r.done);
        var p = document.getElementById('itemsProgress');
        if (p) { p.textContent = r.finished + '/' + r.total + ' terminée(s)'; }
      }).catch(function () { cb.disabled = false; cb.checked = !cb.checked; });
    });
  });

  /* ---------- Fiche : temps machine (l'URL dépend de la machine) ---------- */
  var uf = document.getElementById('usageForm');
  if (uf) {
    var sel = uf.querySelector('[data-usage-machine]');
    sel.addEventListener('change', function () { uf.action = HOC.withId(uf.dataset.base, sel.value); });
  }
})();
