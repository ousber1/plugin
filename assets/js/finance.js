/* HO CREATIVE — graphiques des modules Finances / Rapports (Chart.js).
   Chaque graphique est décrit par un bloc JSON :
   <script type="application/json" data-chart="idDuCanvas">{"type":"bar","labels":[…],"datasets":[{"label":"…","data":[…],"color":"#hex"|"series-1","kind":"line"}],"stacked":true,"horizontal":false,"integer":false}</script> */
(function () {
  'use strict';
  if (typeof Chart === 'undefined') { return; }
  var blocks = Array.prototype.slice.call(document.querySelectorAll('script[data-chart]'));
  if (!blocks.length) { return; }
  var charts = [];
  function css(n) { return getComputedStyle(document.documentElement).getPropertyValue(n).trim(); }
  function fmt(v) { return new Intl.NumberFormat('fr-FR', { maximumFractionDigits: 0 }).format(v).replace(/ /g, ' ') + ' DH'; }
  function fmtShort(v) {
    var a = Math.abs(v);
    if (a >= 1e6) { return (v / 1e6).toFixed(1).replace('.', ',') + ' M'; }
    if (a >= 1e4) { return Math.round(v / 1e3) + ' k'; }
    if (a >= 1e3) { return (v / 1e3).toFixed(1).replace('.0', '').replace('.', ',') + ' k'; }
    return String(Math.round(v));
  }
  function color(c, i) {
    if (c && c.charAt(0) === '#') { return c; }
    return css('--' + (c || 'series-' + ((i % 6) + 1))) || '#6c757d';
  }
  function build() {
    charts.forEach(function (c) { c.destroy(); });
    charts = [];
    var text = css('--bs-secondary-color') || '#666', grid = css('--hoc-border') || '#e4e4e7', surface = css('--hoc-surface') || '#fff';
    Chart.defaults.font.family = 'Inter, system-ui, sans-serif';
    blocks.forEach(function (b) {
      var canvas = document.getElementById(b.getAttribute('data-chart'));
      if (!canvas) { return; }
      var cfg = JSON.parse(b.textContent), h = !!cfg.horizontal;
      var valueAxis = { beginAtZero: true, stacked: !!cfg.stacked, border: { display: false }, grid: { color: grid, drawTicks: false }, ticks: { color: text, padding: 6, callback: fmtShort } };
      if (cfg.integer) { valueAxis.ticks.precision = 0; valueAxis.ticks.callback = function (v) { return Number.isInteger(v) ? String(v) : ''; }; }
      var catAxis = { stacked: !!cfg.stacked, grid: { display: false }, border: { color: grid }, ticks: { color: text, autoSkip: true, maxRotation: 0 } };
      var datasets = cfg.datasets.map(function (d, i) {
        var c = color(d.color, i);
        if (d.kind === 'line') {
          return { type: 'line', label: d.label, data: d.data, borderColor: c, backgroundColor: c, borderWidth: 2, pointRadius: 3, pointBorderColor: surface, pointBorderWidth: 2, tension: 0.25, order: 0 };
        }
        return { type: 'bar', label: d.label, data: d.data, backgroundColor: c, borderRadius: cfg.stacked ? 0 : 4, borderWidth: 0, maxBarThickness: h ? 22 : 28, order: 1 };
      });
      charts.push(new Chart(canvas, {
        data: { labels: cfg.labels, datasets: datasets },
        options: {
          responsive: true, maintainAspectRatio: false, indexAxis: h ? 'y' : 'x',
          interaction: { mode: h ? 'nearest' : 'index', intersect: false },
          plugins: {
            legend: { display: datasets.length > 1, position: 'top', align: 'end', labels: { color: text, usePointStyle: true, pointStyle: 'rectRounded', boxWidth: 10, boxHeight: 10 } },
            tooltip: { callbacks: { label: function (c) { var v = c.parsed[h ? 'x' : 'y']; return (c.dataset.label ? c.dataset.label + ' : ' : '') + (cfg.integer ? v : fmt(v)); } } }
          },
          scales: h ? { x: valueAxis, y: catAxis } : { x: catAxis, y: valueAxis }
        }
      }));
    });
  }
  build();
  new MutationObserver(build).observe(document.documentElement, { attributes: true, attributeFilter: ['data-bs-theme'] });
})();
