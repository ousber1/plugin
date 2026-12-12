/* =====================================================================
   HO CREATIVE — Moteur de Smart imposition (feuilles)

   Toutes les mesures sont en millimètres, origine en haut à gauche de la feuille.
   - Encombrement d'une pose = format fini + 2 × max(fond perdu, décalage de découpe)
     + 2 × dégagement propre au visuel ; la gouttière sépare deux encombrements.
   - Capacité d'une feuille : meilleure des grilles (portrait, paysage, mixtes
     colonnes / rangées) et du MaxRects (HocNesting) ; la grille gagne à égalité
     (coupes alignées au massicot).
   - Plusieurs feuilles : « gang » proportionnel (un montage répété R fois, R minimal
     trouvé par dichotomie) comparé au remplissage séquentiel (montages répétés tant
     que les quantités restantes le permettent) ; le moins de feuilles l'emporte.
   - Repères : traits de coupe et de fond perdu raccourcis pour ne jamais toucher un
     visuel, cibles de repérage, gamme de contrôle, identification de feuille,
     guides de coupe dans les marges.
   - Recto / verso : retournement bord long (miroir horizontal), bord court (miroir
     vertical + 180°) ou sans miroir ; calage verso ; contrôle d'alignement.
   Module UMD : navigateur (window.HocImpose), Node (tests).
   ===================================================================== */
(function (root, factory) {
  'use strict';
  if (typeof module === 'object' && module.exports) { module.exports = factory(require('../nesting/engine.js')); }
  else { root.HocImpose = factory(root.HocNesting); }
})(typeof self !== 'undefined' ? self : this, function (Engine) {
  'use strict';

  var EPS = 0.01;
  /* Messages (français par défaut ; l'éditeur fournit la langue de l'utilisateur via setMessages). */
  var MSG = {
    too_big: '« {name} » ({w} × {h} mm avec fond perdu) ne tient pas dans la zone imprimable.',
    unknown: 'Feuille {n} : visuel inconnu.',
    outside: 'Feuille {n} : « {name} » sort de la zone imprimable.',
    rotation: 'Feuille {n} : rotation non autorisée pour « {name} ».',
    per_sheet: 'Feuille {n} : trop de poses de « {name} ».',
    overlap: 'Feuille {n} : deux poses se chevauchent.',
    close: 'Feuille {n} : {count} pose(s) plus proches que la gouttière.',
    no_regs: 'Marges trop étroites pour les cibles de repérage (8 mm minimum).',
    no_bar: 'Pas de place pour la gamme de contrôle (marge de 5 mm minimum).',
    no_slug: 'Pas de place pour l\'identification de feuille (marge de 5 mm minimum).',
    margins: 'Marges plus grandes que la feuille.'
  };
  function msg(k, r) {
    var s = MSG[k] || k;
    if (r) { Object.keys(r).forEach(function (x) { s = s.split('{' + x + '}').join(String(r[x])); }); }
    return s;
  }
  function setMessages(m) { Object.keys(m || {}).forEach(function (k) { if (MSG[k] !== undefined && m[k]) { MSG[k] = m[k]; } }); }
  var r3 = function (v) { return Math.round(v * 1000) / 1000; };
  var num = function (v, d) { v = Number(v); return isFinite(v) ? v : (d || 0); };

  /* ------------------------------------------------------------------
     Géométrie d'une pose
     ------------------------------------------------------------------ */
  function cutOn(P) { return P.cut_mode && P.cut_mode !== 'none'; }

  /** Décalages internes d'un visuel : pad (fond perdu / découpe), dégagement, encombrement. */
  function geom(it, P) {
    var w = num(it.width_mm), h = num(it.height_mm), b = Math.max(0, num(it.bleed_mm));
    var pad = Math.max(b, cutOn(P) ? Math.max(0, num(P.cut_offset_mm)) : 0);
    var c = it.spacing_mm !== null && it.spacing_mm !== undefined && it.spacing_mm !== '' ? Math.max(0, num(it.spacing_mm) - num(P.gutter_mm)) : 0;
    var off = pad + c;
    return { w: w, h: h, bleed: b, pad: pad, clear: c, off: off, fw: w + 2 * off, fh: h + 2 * off };
  }

  function area(P) {
    return { x0: num(P.margin_left_mm), y0: num(P.margin_top_mm),
      x1: num(P.sheet_w_mm) - num(P.margin_right_mm), y1: num(P.sheet_h_mm) - num(P.margin_bottom_mm) };
  }

  /** Rectangle occupé (encombrement tourné) d'une pose. */
  function footRect(pos, g) {
    var q = ((pos.r || 0) % 180) !== 0;
    return { x: pos.x, y: pos.y, w: q ? g.fh : g.fw, h: q ? g.fw : g.fh };
  }

  /** Point (u, v) du repère du visuel non tourné (origine = coin de l'encombrement) → feuille. */
  function toSheet(pos, g, u, v) {
    switch (((pos.r || 0) % 360 + 360) % 360) {
      case 90: return [pos.x + g.fh - v, pos.y + u];
      case 180: return [pos.x + g.fw - u, pos.y + g.fh - v];
      case 270: return [pos.x + v, pos.y + g.fw - u];
      default: return [pos.x + u, pos.y + v];
    }
  }

  /** Rectangle du repère visuel → rectangle feuille (toutes les rotations sont des multiples de 90°). */
  function rectToSheet(pos, g, u, v, w, h) {
    var a = toSheet(pos, g, u, v), b = toSheet(pos, g, u + w, v + h);
    return { x: Math.min(a[0], b[0]), y: Math.min(a[1], b[1]), w: Math.abs(b[0] - a[0]), h: Math.abs(b[1] - a[1]) };
  }

  function trimRect(pos, g) { return rectToSheet(pos, g, g.off, g.off, g.w, g.h); }
  function bleedRect(pos, g) { return rectToSheet(pos, g, g.off - g.bleed, g.off - g.bleed, g.w + 2 * g.bleed, g.h + 2 * g.bleed); }

  /**
   * Repère de l'image : coins haut-gauche (p0), haut-droit (p1), bas-gauche (p3) sur la feuille.
   * cover 'bleed' : l'image couvre le fond perdu ; 'trim' : le format fini.
   */
  function imageFrame(pos, g, cover) {
    var e = cover === 'bleed' ? g.bleed : 0, u = g.off - e, w = g.w + 2 * e, h = g.h + 2 * e;
    return { p0: toSheet(pos, g, u, u), p1: toSheet(pos, g, u + w, u), p3: toSheet(pos, g, u, u + h) };
  }

  /* ------------------------------------------------------------------
     Capacité d'une feuille pour un seul visuel
     ------------------------------------------------------------------ */
  function fitCount(a, L, gut) { return a <= L + EPS ? Math.floor((L + gut + EPS) / (a + gut)) : 0; }

  function gridLayouts(g, A, gut, rot) {
    var W = A.x1 - A.x0, H = A.y1 - A.y0, out = [];
    var block = function (x, y, cols, rows, w, h, r) {
      var ps = [];
      for (var j = 0; j < rows; j++) { for (var i = 0; i < cols; i++) { ps.push({ x: r3(x + i * (w + gut)), y: r3(y + j * (h + gut)), r: r }); } }
      return ps;
    };
    var orient = [[g.fw, g.fh, 0]];
    if (rot && Math.abs(g.fw - g.fh) > EPS) { orient.push([g.fh, g.fw, 90]); }
    orient.forEach(function (o, k) {
      var w = o[0], h = o[1], cols = fitCount(w, W, gut), rows = fitCount(h, H, gut);
      if (cols && rows) { out.push({ name: k ? 'paysage' : 'portrait', ps: block(A.x0, A.y0, cols, rows, w, h, o[2]) }); }
      if (orient.length < 2) { return; }
      var alt = orient[1 - k], aw = alt[0], ah = alt[1];
      // Colonnes de l'orientation principale puis bande de droite dans l'autre orientation
      for (var c = 1; c < cols; c++) {
        var used = c * (w + gut), rest = W - used, ps = block(A.x0, A.y0, c, rows, w, h, o[2]);
        var c2 = fitCount(aw, rest, gut), r2 = fitCount(ah, H, gut);
        if (c2 && r2) { out.push({ name: 'mixte colonnes', ps: ps.concat(block(A.x0 + used, A.y0, c2, r2, aw, ah, alt[2])) }); }
      }
      // Rangées de l'orientation principale puis bande du bas dans l'autre orientation
      for (var rr = 1; rr < rows; rr++) {
        var usedH = rr * (h + gut), restH = H - usedH, ps2 = block(A.x0, A.y0, cols, rr, w, h, o[2]);
        var cc = fitCount(aw, W, gut), rw = fitCount(ah, restH, gut);
        if (cc && rw) { out.push({ name: 'mixte rangées', ps: ps2.concat(block(A.x0, A.y0 + usedH, cc, rw, aw, ah, alt[2])) }); }
      }
    });
    return out;
  }

  /** Meilleure disposition d'un visuel seul sur une feuille : {count, ps, method}. */
  function capacity(it, P) {
    var g = geom(it, P), A = area(P), gut = Math.max(0, num(P.gutter_mm)), rot = rotAllowed(it, P);
    var best = { count: 0, ps: [], method: '' };
    gridLayouts(g, A, gut, rot).forEach(function (l) { if (l.ps.length > best.count) { best = { count: l.ps.length, ps: l.ps, method: 'grille ' + l.name }; } });
    var W = A.x1 - A.x0, H = A.y1 - A.y0;
    if (W > 0 && H > 0 && Engine) {
      var upper = Math.floor((W + gut) * (H + gut) / ((g.fw + gut) * (g.fh + gut))) + 1;
      var res = Engine.pack([{ id: it.id, w: g.fw, h: g.fh, qty: Math.min(upper, 4000), rotate: rot }],
        { width: W, spacing: gut, maxLength: H, marginLeft: A.x0, marginTop: A.y0, rotate: rot, strategy: P.strategy === 'fast' ? 'fast' : 'balanced' });
      if (res.placements.length > best.count) {
        best = { count: res.placements.length, ps: res.placements.map(function (p) { return { x: r3(p.x), y: r3(p.y), r: p.r }; }), method: 'MaxRects' };
      }
    }
    return best;
  }

  function rotAllowed(it, P) {
    return Number(P.allow_rotation) === 1 || P.allow_rotation === true ? (it.allow_rotation === undefined || Number(it.allow_rotation) === 1 || it.allow_rotation === true) : false;
  }

  /* ------------------------------------------------------------------
     Remplissage d'une feuille avec plusieurs visuels (MaxRects)
     ------------------------------------------------------------------ */
  function packSheet(need, P, itemsById, strategy, fixed) {
    var A = area(P), gut = Math.max(0, num(P.gutter_mm)), list = [];
    need.forEach(function (n) {
      if (n.qty <= 0) { return; }
      var it = itemsById[n.id], g = geom(it, P);
      list.push({ id: n.id, w: g.fw, h: g.fh, qty: n.qty, rotate: rotAllowed(it, P) });
    });
    if (!list.length) { return []; }
    var opts = { width: A.x1 - A.x0, spacing: gut, maxLength: A.y1 - A.y0, marginLeft: A.x0, marginTop: A.y0,
      rotate: Number(P.allow_rotation) === 1 || P.allow_rotation === true, strategy: strategy || 'balanced', timeBudgetMs: P.timeBudgetMs || 1500 };
    var res = fixed && fixed.length ? Engine.insert(fixed, list, opts) : Engine.pack(list, opts);
    return res.placements.map(function (p) { return { item_id: p.id, x: r3(p.x), y: r3(p.y), r: p.r, locked: false }; });
  }

  function countBy(ps) { var c = {}; ps.forEach(function (p) { c[p.item_id] = (c[p.item_id] || 0) + 1; }); return c; }

  /* ------------------------------------------------------------------
     Plan complet (plusieurs feuilles)
     ------------------------------------------------------------------ */
  /**
   * @param P projet ; items [{id, width_mm, height_mm, bleed_mm, quantity, allow_rotation, per_sheet_max, spacing_mm}]
   * @param fixedSheets feuilles conservées (poses verrouillées) [{runs, positions:[{item_id,x,y,r,locked}]}]
   * @return {sheets:[{runs, positions}], errors:[], method, ms}
   */
  function plan(P, items, fixedSheets) {
    var t0 = Date.now(), byId = {}, errors = [], strategy = P.strategy || 'balanced';
    items.forEach(function (it) { byId[it.id] = it; });
    var active = items.filter(function (it) { return num(it.quantity) > 0; });
    var A = area(P);
    if (A.x1 - A.x0 <= 0 || A.y1 - A.y0 <= 0) { return { sheets: [], errors: [msg('margins')], ms: 0 }; }
    // Visuels trop grands
    active = active.filter(function (it) {
      if (capacity(Object.assign({}, it), Object.assign({}, P, { strategy: 'fast' })).count === 0) {
        errors.push(msg('too_big', { name: it.name, w: num(it.width_mm), h: num(it.height_mm) }));
        return false;
      }
      return true;
    });
    var sheets = (fixedSheets || []).map(function (s) { return { runs: Math.max(1, s.runs | 0), positions: s.positions.slice() }; });
    var rem = {};
    active.forEach(function (it) { rem[it.id] = num(it.quantity); });
    sheets.forEach(function (s) { var c = countBy(s.positions); Object.keys(c).forEach(function (id) { if (rem[id] !== undefined) { rem[id] -= c[id] * s.runs; } }); });
    // 1. Compléter les feuilles conservées dans leurs vides
    sheets.forEach(function (s) {
      var need = active.map(function (it) {
        var cap = num(it.per_sheet_max) > 0 ? num(it.per_sheet_max) - (countBy(s.positions)[it.id] || 0) : Infinity;
        return { id: it.id, qty: Math.max(0, Math.min(cap, Math.ceil(Math.max(0, rem[it.id]) / s.runs))) };
      });
      if (!need.some(function (n) { return n.qty > 0; })) { return; }
      var fixed = s.positions.map(function (p) { var r = footRect(p, geom(byId[p.item_id], P)); return r; });
      var added = packSheet(need, P, byId, strategy, fixed);
      added.forEach(function (p) { s.positions.push(p); rem[p.item_id] -= s.runs; });
    });
    var left = active.filter(function (it) { return rem[it.id] > 0; }).map(function (it) { return Object.assign({}, it, { quantity: rem[it.id] }); });
    var method = sheets.length ? 'compléments' : '';
    if (left.length) {
      var res = left.length === 1 ? planSingle(left[0], P) : planMulti(left, P, byId, strategy);
      sheets = sheets.concat(res.sheets);
      method = (method ? method + ' + ' : '') + res.method;
    }
    sheets = sheets.filter(function (s) { return s.positions.length > 0; });
    return { sheets: sheets, errors: errors, method: method, ms: Date.now() - t0 };
  }

  function planSingle(it, P) {
    var cap = capacity(it, P), q = num(it.quantity), N = Math.min(cap.count, num(it.per_sheet_max) > 0 ? num(it.per_sheet_max) : Infinity, q);
    var mk = function (n) { return cap.ps.slice(0, n).map(function (p) { return { item_id: it.id, x: p.x, y: p.y, r: p.r, locked: false }; }); };
    if (!N) { return { sheets: [], method: '' }; }
    if (Number(P.exact_quantities) === 1) {
      var runs = Math.floor(q / N), rest = q - runs * N, out = [];
      if (runs) { out.push({ runs: runs, positions: mk(N) }); }
      if (rest) { out.push({ runs: 1, positions: mk(rest) }); }
      return { sheets: out, method: cap.method + ' (quantités exactes)' };
    }
    return { sheets: [{ runs: Math.ceil(q / N), positions: mk(N) }], method: cap.method };
  }

  function sheetsTotal(list) { return list.reduce(function (s, x) { return s + x.runs; }, 0); }

  function planMulti(list, P, byId, strategy) {
    var A = area(P), gut = Math.max(0, num(P.gutter_mm)), cands = [];
    // a) Remplissage séquentiel (quantités exactes)
    var rem = {}, seq = [], guard = 0;
    list.forEach(function (it) { rem[it.id] = num(it.quantity); });
    while (guard++ < 300) {
      var need = list.map(function (it) { var cap = num(it.per_sheet_max) > 0 ? num(it.per_sheet_max) : Infinity; return { id: it.id, qty: Math.min(cap, rem[it.id]) }; });
      if (!need.some(function (n) { return n.qty > 0; })) { break; }
      var ps = packSheet(need, P, byId, strategy);
      if (!ps.length) { break; }
      var c = countBy(ps), runs = Infinity;
      Object.keys(c).forEach(function (id) { runs = Math.min(runs, Math.floor(rem[id] / c[id])); });
      runs = Math.max(1, runs);
      Object.keys(c).forEach(function (id) { rem[id] -= c[id] * runs; });
      seq.push({ runs: runs, positions: ps });
    }
    cands.push({ sheets: seq, method: 'remplissage séquentiel' });
    // b) Montage proportionnel répété (gang) : plus petit R tel que ceil(q / R) poses de chaque visuel tiennent
    if (Number(P.exact_quantities) !== 1) {
      var footArea = 0, hi = sheetsTotal(seq);
      list.forEach(function (it) { var g = geom(it, P); footArea += num(it.quantity) * (g.fw + gut) * (g.fh + gut); });
      var lo = Math.max(1, Math.ceil(footArea / ((A.x1 - A.x0 + gut) * (A.y1 - A.y0 + gut))));
      var tryR = function (R, strat) {
        var need = list.map(function (it) { return { id: it.id, qty: Math.ceil(num(it.quantity) / R) }; });
        if (list.some(function (it, i) { return num(it.per_sheet_max) > 0 && need[i].qty > num(it.per_sheet_max); })) { return null; }
        var total = need.reduce(function (s, n) { return s + n.qty; }, 0);
        if (total > 3000) { return null; }
        var ps2 = packSheet(need, P, byId, strat);
        return ps2.length === total ? ps2 : null;
      };
      if (hi >= lo) {
        var best = null, bestR = 0, a = lo, b = hi;
        while (a <= b) {
          var mid = Math.floor((a + b) / 2), ok = tryR(mid, 'fast');
          if (ok) { best = ok; bestR = mid; b = mid - 1; } else { a = mid + 1; }
        }
        // Avec la stratégie demandée, un R plus petit peut tenir
        if (bestR > 1 && strategy !== 'fast') {
          for (var R = bestR - 1; R >= Math.max(lo, bestR - 3); R--) { var better = tryR(R, strategy); if (better) { best = better; bestR = R; } else { break; } }
        }
        if (best) { cands.push({ sheets: [{ runs: bestR, positions: best }], method: 'montage proportionnel × ' + bestR }); }
      }
    }
    cands.sort(function (x, y) { return sheetsTotal(x.sheets) - sheetsTotal(y.sheets) || x.sheets.length - y.sheets.length; });
    return cands[0];
  }

  /* ------------------------------------------------------------------
     Contrôle et statistiques
     ------------------------------------------------------------------ */
  function validate(P, items, sheets) {
    var byId = {}, errors = [], warnings = [], A = area(P), gut = Math.max(0, num(P.gutter_mm)), placed = {};
    items.forEach(function (it) { byId[it.id] = it; placed[it.id] = 0; });
    sheets.forEach(function (s, si) {
      var rects = [], per = {};
      s.positions.forEach(function (p, i) {
        var it = byId[p.item_id];
        if (!it) { errors.push(msg('unknown', { n: si + 1 })); return; }
        var g = geom(it, P), r = footRect(p, g);
        if (r.x < A.x0 - EPS || r.y < A.y0 - EPS || r.x + r.w > A.x1 + EPS || r.y + r.h > A.y1 + EPS) {
          errors.push(msg('outside', { n: si + 1, name: it.name }));
        }
        if ((p.r % 180) !== 0 && !rotAllowed(it, P)) { errors.push(msg('rotation', { n: si + 1, name: it.name })); }
        r.key = si + ':' + i; r.name = it.name;
        rects.push(r);
        per[p.item_id] = (per[p.item_id] || 0) + 1;
        placed[p.item_id] += s.runs;
      });
      Object.keys(per).forEach(function (id) {
        if (num(byId[id].per_sheet_max) > 0 && per[id] > num(byId[id].per_sheet_max)) { errors.push(msg('per_sheet', { n: si + 1, name: byId[id].name })); }
      });
      var v = Engine.validate(rects, A, gut);
      v.overlaps.forEach(function () { errors.push(msg('overlap', { n: si + 1 })); });
      if (v.tooClose.length) { warnings.push(msg('close', { n: si + 1, count: v.tooClose.length })); }
    });
    var missing = [];
    items.forEach(function (it) { var d = num(it.quantity) - placed[it.id]; if (d > 0) { missing.push({ id: it.id, name: it.name, missing: d }); } });
    return { errors: unique(errors), warnings: warnings, missing: missing, placed: placed };
  }

  function unique(a) { var s = {}; return a.filter(function (x) { if (s[x]) { return false; } s[x] = 1; return true; }); }

  function stats(P, items, sheets) {
    var byId = {}, sheetArea = num(P.sheet_w_mm) * num(P.sheet_h_mm), copies = 0, placed = 0, trimTotal = 0, net = 0, perSheet = [];
    items.forEach(function (it) { byId[it.id] = it; copies += num(it.quantity); });
    sheets.forEach(function (s) {
      var a = 0;
      s.positions.forEach(function (p) { var it = byId[p.item_id]; if (it) { a += num(it.width_mm) * num(it.height_mm); } });
      net += s.runs; placed += s.positions.length * s.runs; trimTotal += a * s.runs;
      perSheet.push({ runs: s.runs, copies: s.positions.length, utilization: sheetArea ? Math.round(a / sheetArea * 10000) / 100 : 0, usedArea: a, freeArea: sheetArea - a });
    });
    var waste = Math.ceil(net * Math.max(0, num(P.waste_percent)) / 100);
    var paperArea = net * sheetArea;
    return {
      layouts: sheets.length, sheets_net: net, sheets_waste: waste, sheets_total: net + waste, total_copies: copies, placed_copies: placed,
      overs: Math.max(0, placed - copies), per_sheet: perSheet,
      used_area_m2: trimTotal / 1e6, paper_area_m2: paperArea / 1e6, unused_area_m2: (paperArea - trimTotal) / 1e6,
      utilization: paperArea ? Math.round(trimTotal / paperArea * 10000) / 100 : 0,
      waste_rate: paperArea ? Math.round((1 - trimTotal / paperArea) * 10000) / 100 : 0
    };
  }

  /** Coûts (même formule que le serveur, qui fait foi). */
  function costs(P, st) {
    var sides = Number(P.duplex) === 1 ? 2 : 1, sheets = st.sheets_total;
    var paper = sheets * num(P.paper_cost_per_sheet), printing = sheets * sides * (num(P.print_cost_per_side) + num(P.ink_cost_per_side));
    var finishing = st.total_copies * num(P.finishing_cost_per_item), fixed = num(P.setup_cost) + num(P.labor_cost);
    var total = st.placed_copies ? paper + printing + finishing + fixed : 0;
    var m = Math.min(95, Math.max(0, num(P.margin_percent)));
    var suggested = total / (1 - m / 100);
    var price = P.sale_price !== null && P.sale_price !== undefined && P.sale_price !== '' ? num(P.sale_price) : suggested;
    var round2 = function (v) { return Math.round(v * 100) / 100; };
    return { sides: sides, paper: round2(paper), printing: round2(printing), finishing: round2(finishing), setup: round2(num(P.setup_cost)), labor: round2(num(P.labor_cost)),
      total: round2(total), per_item: st.total_copies ? round2(total / st.total_copies) : 0, suggested: round2(suggested), price: round2(price),
      profit: round2(price - total), margin: price > 0 ? Math.round((price - total) / price * 1000) / 10 : 0 };
  }

  /* ------------------------------------------------------------------
     Recto / verso
     ------------------------------------------------------------------ */
  /** Position verso d'une pose recto (coordonnées vues côté verso). */
  function backPos(pos, g, P) {
    var r = footRect(pos, g), sw = num(P.sheet_w_mm), sh = num(P.sheet_h_mm), dx = num(P.back_offset_x_mm), dy = num(P.back_offset_y_mm);
    switch (P.flip) {
      case 'short': return { item_id: pos.item_id, x: r3(pos.x + dx), y: r3(sh - pos.y - r.h + dy), r: ((pos.r || 0) + 180) % 360 };
      case 'none': return { item_id: pos.item_id, x: r3(pos.x + dx), y: r3(pos.y + dy), r: pos.r || 0 };
      default: return { item_id: pos.item_id, x: r3(sw - pos.x - r.w + dx), y: r3(pos.y + dy), r: pos.r || 0 };
    }
  }

  /** Point du verso (vu côté verso) → même point physique vu côté recto. */
  function backToFront(x, y, P) {
    var sw = num(P.sheet_w_mm), sh = num(P.sheet_h_mm);
    return P.flip === 'short' ? [x, sh - y] : (P.flip === 'none' ? [x, y] : [sw - x, y]);
  }

  /** Écart maximal (mm) entre le format fini recto et verso une fois la feuille retournée. */
  function duplexCheck(P, items, sheet) {
    var byId = {}, worst = 0;
    items.forEach(function (it) { byId[it.id] = it; });
    sheet.positions.forEach(function (p) {
      var g = geom(byId[p.item_id], P), f = trimRect(p, g), bp = backPos(p, g, P), b = trimRect(bp, g);
      var c1 = backToFront(b.x, b.y, P), c2 = backToFront(b.x + b.w, b.y + b.h, P);
      var bx = Math.min(c1[0], c2[0]), by = Math.min(c1[1], c2[1]);
      worst = Math.max(worst, Math.abs(bx - f.x), Math.abs(by - f.y), Math.abs(Math.abs(c2[0] - c1[0]) - f.w), Math.abs(Math.abs(c2[1] - c1[1]) - f.h));
    });
    return r3(worst);
  }

  /* ------------------------------------------------------------------
     Repères d'impression
     ------------------------------------------------------------------ */
  /** Partie libre la plus longue d'un segment horizontal / vertical (aucun visuel touché). */
  function clipSegment(x1, y1, x2, y2, boxes, sw, sh, gap) {
    var horiz = Math.abs(y1 - y2) < EPS, a = horiz ? Math.min(x1, x2) : Math.min(y1, y2), b = horiz ? Math.max(x1, x2) : Math.max(y1, y2);
    var line = horiz ? y1 : x1, lim = horiz ? sw : sh;
    if (line < 0 || line > (horiz ? sh : sw)) { return null; }
    a = Math.max(0, a); b = Math.min(lim, b);
    var blocked = [];
    boxes.forEach(function (r) {
      var lo = horiz ? r.y : r.x, hi = horiz ? r.y + r.h : r.x + r.w;
      if (line > lo - gap && line < hi + gap) { blocked.push(horiz ? [r.x - gap, r.x + r.w + gap] : [r.y - gap, r.y + r.h + gap]); }
    });
    blocked.sort(function (p, q) { return p[0] - q[0]; });
    var free = [], cur = a;
    blocked.forEach(function (iv) { if (iv[1] <= cur) { return; } if (iv[0] > cur) { free.push([cur, Math.min(iv[0], b)]); } cur = Math.max(cur, iv[1]); });
    if (cur < b) { free.push([cur, b]); }
    free = free.filter(function (iv) { return iv[1] - iv[0] >= 1; });
    if (!free.length) { return null; }
    free.sort(function (p, q) { return (q[1] - q[0]) - (p[1] - p[0]); });
    var s = free[0];
    return horiz ? [r3(s[0]), r3(line), r3(s[1]), r3(line)] : [r3(line), r3(s[0]), r3(line), r3(s[1])];
  }

  function cornerTicks(rect, off, len) {
    var x0 = rect.x, y0 = rect.y, x1 = rect.x + rect.w, y1 = rect.y + rect.h, out = [];
    [[x0, y0, -1, -1], [x1, y0, 1, -1], [x0, y1, -1, 1], [x1, y1, 1, 1]].forEach(function (c) {
      out.push([c[0] + c[2] * off, c[1], c[0] + c[2] * (off + len), c[1]]);
      out.push([c[0], c[1] + c[3] * off, c[0], c[1] + c[3] * (off + len)]);
    });
    return out;
  }

  /**
   * Repères d'une face. positions = poses de la face (recto, ou verso déjà miroir).
   * @return {crops, bleeds, regs, bar, slug, guides, warnings}
   */
  function marks(P, items, positions, info) {
    var byId = {}, sw = num(P.sheet_w_mm), sh = num(P.sheet_h_mm), A = area(P), out = { crops: [], bleeds: [], regs: [], bar: [], slug: null, guides: [], warnings: [] };
    items.forEach(function (it) { byId[it.id] = it; });
    var arts = [], trims = [];
    positions.forEach(function (p) {
      var it = byId[p.item_id]; if (!it) { return; }
      var g = geom(it, P), t = trimRect(p, g), bl = bleedRect(p, g);
      trims.push({ t: t, b: bl, g: g });
      arts.push(g.bleed > 0 ? bl : t);
    });
    var off = Math.max(0, num(P.crop_offset_mm)), len = Math.max(1, num(P.crop_length_mm)), seen = {};
    var push = function (list, seg) { if (!seg) { return; } var k = seg.join(','); if (!seen[k]) { seen[k] = 1; list.push(seg); } };
    if (Number(P.mark_crop) === 1) {
      trims.forEach(function (o) {
        var o2 = Math.max(off, o.g.bleed + 0.5);
        cornerTicks(o.t, o2, len).forEach(function (s) { push(out.crops, clipSegment(s[0], s[1], s[2], s[3], arts, sw, sh, 0.5)); });
      });
    }
    if (Number(P.mark_bleed) === 1) {
      trims.forEach(function (o) {
        if (o.g.bleed <= 0) { return; }
        cornerTicks(o.b, Math.max(off, 0.5) , len * 0.6).forEach(function (s) { push(out.bleeds, clipSegment(s[0], s[1], s[2], s[3], arts, sw, sh, 0.5)); });
      });
    }
    if (Number(P.mark_cut_guides) === 1) {
      var xs = {}, ys = {};
      trims.forEach(function (o) { xs[r3(o.t.x)] = 1; xs[r3(o.t.x + o.t.w)] = 1; ys[r3(o.t.y)] = 1; ys[r3(o.t.y + o.t.h)] = 1; });
      Object.keys(xs).forEach(function (x) {
        x = Number(x);
        push(out.guides, clipSegment(x, 0, x, Math.max(0, A.y0 - 1), arts, sw, sh, 0.5));
        push(out.guides, clipSegment(x, Math.min(sh, A.y1 + 1), x, sh, arts, sw, sh, 0.5));
      });
      Object.keys(ys).forEach(function (y) {
        y = Number(y);
        push(out.guides, clipSegment(0, y, Math.max(0, A.x0 - 1), y, arts, sw, sh, 0.5));
        push(out.guides, clipSegment(Math.min(sw, A.x1 + 1), y, sw, y, arts, sw, sh, 0.5));
      });
    }
    var free = function (x, y, w, h) {
      if (x < 0 || y < 0 || x + w > sw || y + h > sh) { return false; }
      return !arts.concat(out._reserved || []).some(function (r) { return x < r.x + r.w + 0.5 && x + w > r.x - 0.5 && y < r.y + r.h + 0.5 && y + h > r.y - 0.5; });
    };
    out._reserved = [];
    if (Number(P.mark_registration) === 1) {
      var R = 4, mt = A.y0, mb = sh - A.y1, ml = A.x0, mr = sw - A.x1, spots = [];
      if (P.registration_position === 'corners') { spots = [[ml / 2, mt / 2], [sw - mr / 2, mt / 2], [ml / 2, sh - mb / 2], [sw - mr / 2, sh - mb / 2]]; }
      else { spots = [[sw / 2, mt / 2], [sw / 2, sh - mb / 2], [ml / 2, sh / 2], [sw - mr / 2, sh / 2]]; }
      spots.forEach(function (c) {
        if (free(c[0] - R, c[1] - R, 2 * R, 2 * R)) { out.regs.push({ x: r3(c[0]), y: r3(c[1]), r: R }); out._reserved.push({ x: c[0] - R, y: c[1] - R, w: 2 * R, h: 2 * R }); }
      });
      if (out.regs.length < 2) { out.warnings.push(msg('no_regs')); }
    }
    var mbot = sh - A.y1, mtop = A.y0;
    var band = function (top) { var m = top ? mtop : mbot; var h = Math.min(5, m - 2); return h >= 3 ? { y: top ? (m - h) / 2 : A.y1 + (m - h) / 2, h: h } : null; };
    if (Number(P.mark_colorbar) === 1) {
      var bd = band(false) || band(true), C = [[1, 0, 0, 0], [0, 1, 0, 0], [0, 0, 1, 0], [0, 0, 0, 1], [0.5, 0, 0, 0], [0, 0.5, 0, 0], [0, 0, 0.5, 0], [0, 0, 0, 0.5],
        [0, 1, 1, 0], [1, 0, 1, 0], [1, 1, 0, 0], [0, 0, 0, 0.25], [0, 0, 0, 0.75]];
      if (bd) {
        var x = Math.max(2, A.x0), pw = bd.h;
        C.forEach(function (c) {
          if (x + pw <= sw / 2 - 6 && free(x, bd.y, pw, bd.h)) { out.bar.push({ x: r3(x), y: r3(bd.y), w: r3(pw), h: r3(bd.h), c: c }); out._reserved.push({ x: x, y: bd.y, w: pw, h: bd.h }); }
          x += pw;
        });
      }
      if (!out.bar.length) { out.warnings.push(msg('no_bar')); }
    }
    if (Number(P.mark_slug) === 1 && info) {
      var sb = band(false) || band(true);
      if (sb) {
        var size = Math.min(2.2, sb.h), x0 = sw / 2 + 6, maxW = sw - x0 - 2;
        var text = info.text, chars = Math.floor(maxW / (size * 0.5));
        if (text.length > chars) { text = text.slice(0, Math.max(0, chars - 1)) + '…'; }
        if (maxW > 10 && free(x0, sb.y + (sb.h - size) / 2, Math.min(maxW, text.length * size * 0.5), size)) { out.slug = { x: r3(x0), y: r3(sb.y + (sb.h + size) / 2 - 0.3), size: size, text: text }; }
      }
      if (!out.slug) { out.warnings.push(msg('no_slug')); }
    }
    delete out._reserved;
    return out;
  }

  return { setMessages: setMessages,
    geom: geom, area: area, footRect: footRect, toSheet: toSheet, rectToSheet: rectToSheet, trimRect: trimRect, bleedRect: bleedRect,
    imageFrame: imageFrame, capacity: capacity, gridLayouts: gridLayouts, plan: plan, validate: validate, stats: stats, costs: costs,
    backPos: backPos, backToFront: backToFront, duplexCheck: duplexCheck, marks: marks, clipSegment: clipSegment, rotAllowed: rotAllowed
  };
});
