/* =====================================================================
   HO CREATIVE — Moteur d'imbrication 2D (auto nesting DTF / sticker)

   Problème : placer des rectangles (encombrement des visuels, avec ou sans
   rotation de 90°) sur un rouleau de largeur fixe en minimisant la longueur
   consommée (« strip packing »).

   Algorithme : MaxRects (J. Jylänki) adapté au rouleau
     - liste des rectangles libres maximaux, découpe et élagage à chaque pose ;
     - plusieurs heuristiques de choix (bas-gauche, haut, meilleur petit côté,
       meilleure surface, point de contact) et plusieurs ordres de tri ;
     - 2e passe d'optimisation : compactage (gravité haut/gauche) puis
       ré-insertion de la « queue » du rouleau ;
     - mode Maximum : recherche aléatoire (ordres perturbés) dans un budget de temps.
   L'espacement entre visuels est obtenu en gonflant chaque rectangle et la
   largeur utile de « spacing » : l'espace n'existe qu'entre deux visuels.

   Toutes les coordonnées internes sont des entiers (1 unité = 0,01 mm) pour
   des tests de contact exacts ; l'API publique travaille en centimètres.

   Module UMD : navigateur (window.HocNesting), Web Worker, Node (require).
   ===================================================================== */
(function (root, factory) {
  'use strict';
  if (typeof module === 'object' && module.exports) { module.exports = factory(); }
  else { root.HocNesting = factory(); }
})(typeof self !== 'undefined' ? self : this, function () {
  'use strict';

  var U = 1000; // unités par centimètre
  var toU = function (cm) { return Math.round(cm * U); };
  var toCm = function (u) { return Math.round(u) / U; };
  var now = function () { return (typeof performance !== 'undefined' && performance.now) ? performance.now() : Date.now(); };

  /* ------------------------------------------------------------------
     MaxRects
     ------------------------------------------------------------------ */
  function MaxRects(width, height) {
    this.w = width;
    this.h = height;
    this.free = [{ x: 0, y: 0, w: width, h: height }];
    this.used = [];
  }

  /** Score d'une position candidate (plus petit = meilleur) : [s1, s2]. */
  MaxRects.prototype.score = function (h, f, x, y, w, ht) {
    switch (h) {
      case 'ty':   return [y, x];
      case 'bssf': { var a = f.w - w, b = f.h - ht; return [Math.min(a, b), Math.max(a, b)]; }
      case 'baf':  { var s = Math.min(f.w - w, f.h - ht); return [f.w * f.h - w * ht, s]; }
      case 'cp':   return [-this.contact(x, y, w, ht), y + ht];
      default:     return [y + ht, x]; // 'bl' : bas du visuel le plus haut possible, puis à gauche
    }
  };

  /** Longueur de bord en contact avec le rouleau ou les visuels déjà posés. */
  MaxRects.prototype.contact = function (x, y, w, h) {
    var c = 0;
    if (x === 0 || x + w === this.w) { c += h; }
    if (y === 0) { c += w; }
    for (var i = 0; i < this.used.length; i++) {
      var r = this.used[i];
      if (r.x === x + w || r.x + r.w === x) { c += overlap(r.y, r.y + r.h, y, y + h); }
      if (r.y === y + h || r.y + r.h === y) { c += overlap(r.x, r.x + r.w, x, x + w); }
    }
    return c;
  };

  function overlap(a1, a2, b1, b2) { return (a2 < b1 || b2 < a1) ? 0 : Math.min(a2, b2) - Math.max(a1, b1); }

  /** Meilleure position pour un rectangle w × h (rotation éventuelle). */
  MaxRects.prototype.find = function (w, h, canRotate, heuristic) {
    var best = null, b1 = Infinity, b2 = Infinity;
    for (var i = 0; i < this.free.length; i++) {
      var f = this.free[i], s;
      if (w <= f.w && h <= f.h) {
        s = this.score(heuristic, f, f.x, f.y, w, h);
        if (s[0] < b1 || (s[0] === b1 && s[1] < b2)) { b1 = s[0]; b2 = s[1]; best = { x: f.x, y: f.y, w: w, h: h, r: 0 }; }
      }
      if (canRotate && w !== h && h <= f.w && w <= f.h) {
        s = this.score(heuristic, f, f.x, f.y, h, w);
        if (s[0] < b1 || (s[0] === b1 && s[1] < b2)) { b1 = s[0]; b2 = s[1]; best = { x: f.x, y: f.y, w: h, h: w, r: 90 }; }
      }
    }
    return best;
  };

  /** Pose un rectangle (à n'importe quelle position libre) et met à jour les rectangles libres. */
  MaxRects.prototype.place = function (n) {
    var created = [], kept = [];
    for (var i = 0; i < this.free.length; i++) {
      var f = this.free[i];
      if (n.x >= f.x + f.w || n.x + n.w <= f.x || n.y >= f.y + f.h || n.y + n.h <= f.y) { kept.push(f); continue; }
      if (n.x < f.x + f.w && n.x + n.w > f.x) {
        if (n.y > f.y && n.y < f.y + f.h) { created.push({ x: f.x, y: f.y, w: f.w, h: n.y - f.y }); }
        if (n.y + n.h < f.y + f.h) { created.push({ x: f.x, y: n.y + n.h, w: f.w, h: f.y + f.h - (n.y + n.h) }); }
      }
      if (n.y < f.y + f.h && n.y + n.h > f.y) {
        if (n.x > f.x && n.x < f.x + f.w) { created.push({ x: f.x, y: f.y, w: n.x - f.x, h: f.h }); }
        if (n.x + n.w < f.x + f.w) { created.push({ x: n.x + n.w, y: f.y, w: f.x + f.w - (n.x + n.w), h: f.h }); }
      }
    }
    // Élagage : seuls les nouveaux rectangles peuvent être contenus dans un autre
    // (un ancien rectangle non découpé n'est jamais inclus dans un morceau de découpe).
    var out = [];
    for (var a = 0; a < created.length; a++) {
      var r = created[a], contained = false, k;
      for (k = 0; k < created.length && !contained; k++) {
        if (k !== a && inside(r, created[k]) && (!inside(created[k], r) || k < a)) { contained = true; }
      }
      for (k = 0; k < kept.length && !contained; k++) { if (inside(r, kept[k])) { contained = true; } }
      if (!contained) { out.push(r); }
    }
    this.free = kept.concat(out);
    this.used.push({ x: n.x, y: n.y, w: n.w, h: n.h });
  };

  function inside(a, b) { return a.x >= b.x && a.y >= b.y && a.x + a.w <= b.x + b.w && a.y + a.h <= b.y + b.h; }

  /* ------------------------------------------------------------------
     Préparation, tris, exécution d'une passe
     ------------------------------------------------------------------ */
  function expand(items, opts) {
    var s = toU(opts.spacing || 0), list = [], idx = 0;
    items.forEach(function (it, order) {
      var q = Math.max(0, Math.floor(it.qty == null ? 1 : it.qty));
      for (var c = 0; c < q; c++) {
        list.push({ id: it.id, copy: c, order: order, seq: idx++, w: toU(it.w) + s, h: toU(it.h) + s,
          rot: opts.rotate !== false && it.rotate !== false });
      }
    });
    return list;
  }

  var SORTS = {
    list: function (a, b) { return a.seq - b.seq; },
    area: function (a, b) { return b.w * b.h - a.w * a.h || Math.max(b.w, b.h) - Math.max(a.w, a.h) || a.seq - b.seq; },
    maxside: function (a, b) { return Math.max(b.w, b.h) - Math.max(a.w, a.h) || b.w * b.h - a.w * a.h || a.seq - b.seq; },
    height: function (a, b) { return b.h - a.h || b.w - a.w || a.seq - b.seq; },
    width: function (a, b) { return b.w - a.w || b.h - a.h || a.seq - b.seq; },
    perimeter: function (a, b) { return (b.w + b.h) - (a.w + a.h) || a.seq - b.seq; }
  };

  function binHeight(list, opts) {
    if (opts.maxLength > 0) { return toU(opts.maxLength) + toU(opts.spacing || 0); }
    var h = 0;
    list.forEach(function (it) { h += Math.max(it.w, it.h); });
    return Math.max(h, 1);
  }

  function run(order, heuristic, W, H) {
    var mr = new MaxRects(W, H), placed = [], unplaced = [];
    for (var i = 0; i < order.length; i++) {
      var it = order[i], n = mr.find(it.w, it.h, it.rot, heuristic);
      if (!n) { unplaced.push(it); continue; }
      mr.place(n);
      placed.push({ it: it, x: n.x, y: n.y, w: n.w, h: n.h, r: n.r });
    }
    return evaluate(placed, unplaced);
  }

  function evaluate(placed, unplaced) {
    var len = 0, area = 0;
    placed.forEach(function (p) { if (p.y + p.h > len) { len = p.y + p.h; } });
    unplaced.forEach(function (it) { area += it.w * it.h; });
    return { placed: placed, unplaced: unplaced, length: len, missing: area };
  }

  function better(a, b) {
    if (!b) { return true; }
    if (a.missing !== b.missing) { return a.missing < b.missing; }
    return a.length < b.length;
  }

  /* ------------------------------------------------------------------
     2e passe : compactage et ré-insertion de la queue
     ------------------------------------------------------------------ */
  function compact(res) {
    var ps = res.placed;
    for (var round = 0; round < 12; round++) {
      var moved = false;
      ps.sort(function (a, b) { return a.y - b.y || a.x - b.x; });
      for (var i = 0; i < ps.length; i++) {
        var p = ps[i], ny = 0, nx = 0, j, o;
        for (j = 0; j < ps.length; j++) {
          o = ps[j];
          if (j !== i && o.x < p.x + p.w && o.x + o.w > p.x && o.y + o.h <= p.y && o.y + o.h > ny) { ny = o.y + o.h; }
        }
        if (ny < p.y) { p.y = ny; moved = true; }
        for (j = 0; j < ps.length; j++) {
          o = ps[j];
          if (j !== i && o.y < p.y + p.h && o.y + o.h > p.y && o.x + o.w <= p.x && o.x + o.w > nx) { nx = o.x + o.w; }
        }
        if (nx < p.x) { p.x = nx; moved = true; }
      }
      if (!moved) { break; }
    }
    return evaluate(ps, res.unplaced);
  }

  function clonePlaced(ps) { return ps.map(function (p) { return { it: p.it, x: p.x, y: p.y, w: p.w, h: p.h, r: p.r }; }); }

  /** Retire les visuels situés en fin de rouleau et les ré-insère dans les vides. */
  function reinsertTail(res, W, H, heuristics) {
    var best = res;
    [0.92, 0.8, 0.65, 0.5].forEach(function (ratio) {
      heuristics.forEach(function (heur) {
        var cut = best.length * ratio, keep = [], tail = best.unplaced.slice();
        best.placed.forEach(function (p) { (p.y + p.h > cut ? tail : keep).push(p); });
        if (!tail.length || tail.length > 400) { return; }
        var mr = new MaxRects(W, H), placed = clonePlaced(keep), unplaced = [];
        placed.forEach(function (p) { mr.place(p); });
        tail.map(function (t) { return t.it || t; }).sort(SORTS.area).forEach(function (it) {
          var n = mr.find(it.w, it.h, it.rot, heur);
          if (!n) { unplaced.push(it); return; }
          mr.place(n);
          placed.push({ it: it, x: n.x, y: n.y, w: n.w, h: n.h, r: n.r });
        });
        var cand = compact(evaluate(placed, unplaced));
        if (better(cand, best)) { best = cand; }
      });
    });
    return best;
  }

  /* ------------------------------------------------------------------
     API publique
     ------------------------------------------------------------------ */
  function rng(seed) {
    var a = seed >>> 0;
    return function () {
      a = (a + 0x6D2B79F5) >>> 0;
      var t = Math.imul(a ^ (a >>> 15), 1 | a);
      t = (t + Math.imul(t ^ (t >>> 7), 61 | t)) ^ t;
      return ((t ^ (t >>> 14)) >>> 0) / 4294967296;
    };
  }

  /**
   * Imbrication complète.
   * @param items [{id, w, h, qty, rotate}] — w/h = encombrement en cm
   * @param opts  {width (largeur utile cm), spacing, maxLength (0 = illimité), rotate,
   *               strategy: 'fast'|'balanced'|'max', keepOrder, timeBudgetMs, seed, iterations}
   * @return {placements:[{id, copy, x, y, w, h, r}], unplaced:[{id, copy}], length (cm), runs, ms}
   */
  function pack(items, opts) {
    opts = opts || {};
    var t0 = now(), s = toU(opts.spacing || 0), W = toU(opts.width) + s;
    var list = expand(items, opts), H = binHeight(list, opts);
    var strategy = opts.strategy || 'balanced', runs = 0;
    var sorts = opts.keepOrder ? ['list'] : (strategy === 'fast' ? ['area'] : ['area', 'maxside', 'height', 'width', 'perimeter']);
    var heurs = strategy === 'fast' ? ['bl'] : (list.length <= 400 ? ['bl', 'ty', 'bssf', 'baf', 'cp'] : ['bl', 'ty', 'bssf', 'baf']);
    var best = null;
    sorts.forEach(function (key) {
      var order = list.slice().sort(SORTS[key]);
      heurs.forEach(function (h) {
        var r = run(order, h, W, H);
        runs++;
        if (better(r, best)) { best = r; best.sortKey = key; best.heur = h; }
      });
    });
    if (strategy !== 'fast' && best.placed.length) {
      best = compact(best);
      if (!opts.keepOrder) { best = reinsertTail(best, W, H, ['bl', 'cp']); }
    }
    if (strategy === 'max' && !opts.keepOrder && list.length > 1) {
      var random = rng(opts.seed || 20261214), budget = opts.timeBudgetMs == null ? 4000 : opts.timeBudgetMs;
      var maxIter = opts.iterations || Infinity, iter = 0, baseOrder = list.slice().sort(SORTS[best.sortKey || 'area']);
      var hs = ['bl', 'ty', 'cp', 'bssf'];
      while (iter < maxIter && now() - t0 < budget) {
        iter++;
        var order = baseOrder.slice(), swaps = 1 + Math.floor(random() * Math.max(2, order.length / 6));
        for (var k = 0; k < swaps; k++) {
          var i = Math.floor(random() * order.length), j = Math.min(order.length - 1, i + 1 + Math.floor(random() * 4)), tmp = order[i];
          order[i] = order[j]; order[j] = tmp;
        }
        var cand = run(order, hs[iter % (list.length <= 400 ? 4 : 3)], W, H);
        runs++;
        if (cand.length <= best.length * 1.03 || cand.missing < best.missing) { cand = compact(cand); }
        if (better(cand, best)) { best = cand; baseOrder = order; }
      }
      best = reinsertTail(best, W, H, ['bl', 'cp', 'ty']);
    }
    return output(best, opts, s, runs, now() - t0);
  }

  function output(res, opts, s, runs, ms) {
    var ml = opts.marginLeft || 0, mt = opts.marginTop || 0;
    var placements = res.placed.map(function (p) {
      return { id: p.it.id, copy: p.it.copy, x: toCm(p.x) + ml, y: toCm(p.y) + mt, w: toCm(p.w - s), h: toCm(p.h - s), r: p.r };
    }).sort(function (a, b) { return a.y - b.y || a.x - b.x; });
    return {
      placements: placements,
      unplaced: res.unplaced.map(function (it) { return { id: it.id, copy: it.copy }; }),
      length: res.placed.length ? toCm(res.length - s) : 0,
      runs: runs, ms: Math.round(ms)
    };
  }

  /**
   * Ajoute des exemplaires dans les vides d'une disposition existante (sans la modifier).
   * @param existing [{x, y, w, h}] en cm (coordonnées rouleau, marges incluses)
   */
  function insert(existing, items, opts) {
    var s = toU(opts.spacing || 0), W = toU(opts.width) + s, ml = opts.marginLeft || 0, mt = opts.marginTop || 0;
    var list = expand(items, opts), H = opts.maxLength > 0 ? toU(opts.maxLength) + s : binHeight(list, opts) + existing.reduce(function (m, p) {
      return Math.max(m, toU(p.y - mt + p.h) + s);
    }, 0);
    var mr = new MaxRects(W, H), placed = [], unplaced = [];
    existing.forEach(function (p) {
      var n = { x: toU(p.x - ml), y: toU(p.y - mt), w: toU(p.w) + s, h: toU(p.h) + s };
      n.x = Math.max(0, n.x); n.y = Math.max(0, n.y);
      n.w = Math.min(n.w, W - n.x); n.h = Math.min(n.h, H - n.y);
      if (n.w > 0 && n.h > 0) { mr.place(n); }
    });
    list.sort(SORTS.area).forEach(function (it) {
      var n = mr.find(it.w, it.h, it.rot, 'bl');
      if (!n) { unplaced.push(it); return; }
      mr.place(n);
      placed.push({ it: it, x: n.x, y: n.y, w: n.w, h: n.h, r: n.r });
    });
    var out = output(evaluate(placed, unplaced), opts, s, 1, 0);
    return { placements: out.placements, unplaced: out.unplaced };
  }

  /**
   * Contrôle d'une disposition : sorties de la zone utile et chevauchements.
   * @param rects [{key, x, y, w, h}] en cm ; area {x0, x1, y0, y1 (Infinity si continu)}
   * @return {outside:[key], overlaps:[[keyA, keyB]], tooClose:[[keyA, keyB]]}
   */
  function validate(rects, area, spacing) {
    var eps = 0.001, sp = Math.max(0, (spacing || 0) - eps), outside = [], overlaps = [], close = [];
    var sorted = rects.slice().sort(function (a, b) { return a.y - b.y; });
    sorted.forEach(function (r) {
      if (r.x < area.x0 - eps || r.y < area.y0 - eps || r.x + r.w > area.x1 + eps || r.y + r.h > area.y1 + eps) { outside.push(r.key); }
    });
    for (var i = 0; i < sorted.length; i++) {
      var a = sorted[i];
      for (var j = i + 1; j < sorted.length; j++) {
        var b = sorted[j];
        if (b.y >= a.y + a.h + sp) { break; }
        var ox = Math.min(a.x + a.w, b.x + b.w) - Math.max(a.x, b.x), oy = Math.min(a.y + a.h, b.y + b.h) - Math.max(a.y, b.y);
        if (ox > eps && oy > eps) { overlaps.push([a.key, b.key]); }
        else if (sp > 0 && ox > -sp && oy > -sp) { close.push([a.key, b.key]); }
      }
    }
    return { outside: outside, overlaps: overlaps, tooClose: close };
  }

  return { pack: pack, insert: insert, validate: validate, UNITS_PER_CM: U };
});
