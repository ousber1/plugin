/* Transcript of marks (relevé de notes): A4 portrait renderer + calculations. Admin-only. */
(function () {
    'use strict';
    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
    function num(v) { if (v === '' || v == null) return null; var n = parseFloat(String(v).replace(',', '.')); return isNaN(n) ? null : n; }
    function avg(list) { var v = list.filter(function (x) { return x !== null; }); return v.length ? v.reduce(function (a, b) { return a + b; }, 0) / v.length : null; }

    function compute(s) {
        var d = s.data, cols = d.columns || [], rows = d.rows || [];
        var rowAvg = rows.map(function (r) { return avg(cols.map(function (_, i) { return num((r.grades || [])[i]); })); });
        var colAvg = cols.map(function (_, i) { return avg(rows.map(function (r) { return num((r.grades || [])[i]); })); });
        var overall = avg(colAvg);
        return { rowAvg: rowAvg, colAvg: colAvg, overall: overall };
    }
    function mention(ds, v) {
        if (v === null) return '';
        for (var i = 0; i < ds.mentions.length; i++) if (v >= ds.mentions[i][0]) return ds.mentions[i][1];
        return '';
    }
    function fmt(ds, v) {
        if (v === null) return '';
        var r = v.toFixed(Math.max(0, Math.min(3, ds.decimals)));
        return r;
    }

    function render(s) {
        var ds = s.design, d = s.data, L = ds.labels || {}, cols = d.columns || [], calc = compute(s);
        var head = '<tr><th class="tr-comp">' + esc(L.competence) + '</th>' + cols.map(function (c) { return '<th>' + esc(c) + '</th>'; }).join('')
            + (ds.showComments ? '<th>' + esc(L.comments) + '</th>' : '') + '</tr>';
        var body = (d.rows || []).map(function (r, ri) {
            return '<tr><td class="tr-comp">' + esc(r.label) + '</td>'
                + cols.map(function (_, i) { var v = num((r.grades || [])[i]); return '<td class="tr-num">' + (v === null ? '' : esc(fmt(ds, v))) + '</td>'; }).join('')
                + (ds.showComments ? '<td class="tr-com">' + esc(r.comment || mention(ds, calc.rowAvg[ri])) + '</td>' : '') + '</tr>';
        }).join('');
        var total = ds.showTotal ? '<tr class="tr-total"><td class="tr-comp">' + esc(L.total) + '</td>'
            + calc.colAvg.map(function (v) { return '<td class="tr-num">' + esc(fmt(ds, v)) + '</td>'; }).join('')
            + (ds.showComments ? '<td class="tr-com">' + esc(mention(ds, calc.overall)) + '</td>' : '') + '</tr>' : '';
        var result = calc.overall === null ? '' : (calc.overall >= ds.passMark ? ds.passLabel : ds.failLabel);
        var img = function (src, cls) { return src ? '<img class="' + cls + '" src="' + esc(src) + '" alt="">' : '<span class="' + cls + '"></span>'; };
        var sig = function (text, src, side) {
            return '<div class="tr-sig tr-sig--' + side + '"><strong>' + esc(text).replace(/\n/g, '<br>') + '</strong>' + (src ? '<img src="' + esc(src) + '" alt="">' : '') + '</div>';
        };
        return '<div class="a4 cert transcript o-port' + (ds.font === 'serif' ? ' f-serif' : '') + '" lang="fr" dir="ltr" style="--ac:' + esc(ds.color) + ';--ac2:' + esc(ds.color2) + '">'
            + (ds.watermark && +ds.wm > 0 ? '<img class="tr-wm" src="' + esc(ds.watermark) + '" alt="" style="opacity:' + (+ds.wm / 100) + '">' : '')
            + '<div class="tr-in">'
            + '<header class="tr-head">' + img(ds.logoLeft, 'tr-logo') + (ds.banner ? '<div class="tr-banner"><img src="' + esc(ds.banner) + '" alt=""></div>' : '<div class="tr-banner tr-banner--logo">' + (ds.emblem ? '<img src="' + esc(ds.emblem) + '" alt="">' : '') + '</div>') + img(ds.logoRight, 'tr-logo') + '</header>'
            + '<div class="tr-ident"><div class="tr-title">' + esc(ds.title) + '</div><div class="tr-who">'
            + '<div><span>' + esc(L.nom) + '</span> <b dir="auto">' + esc(d.nom) + '</b></div>'
            + '<div><span>' + esc(L.prenom) + '</span> <b dir="auto">' + esc(d.prenom) + '</b></div>'
            + '<div dir="rtl"><span>' + esc(L.spec) + '</span> <b dir="auto">' + esc(d.spec) + '</b></div></div></div>'
            + (ds.heading ? '<div class="tr-box">' + esc(ds.heading) + '</div>' : '')
            + '<table class="tr-table"><thead>' + head + '</thead><tbody>' + body + total + '</tbody></table>'
            + '<table class="tr-global"><tr><td>' + esc(L.global) + '</td><td class="tr-num">' + esc(fmt(ds, calc.overall)) + '</td><td>' + esc(d.globalComment || result) + '</td></tr></table>'
            + '<footer class="tr-foot">' + sig(ds.sigLeft, ds.sigLeftImg, 'start') + (ds.stamp ? '<img class="tr-stamp" src="' + esc(ds.stamp) + '" alt="">' : '<span></span>') + sig(ds.sigRight, ds.sigRightImg, 'end') + '</footer>'
            + (ds.showCode && d.code ? '<div class="tr-code">Réf. ' + esc(d.code) + '</div>' : '')
            + '</div></div>';
    }

    window.Transcript = { render: render, compute: compute, mention: mention };
})();
