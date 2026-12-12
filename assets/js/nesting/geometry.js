/* =====================================================================
   HO CREATIVE — Géométrie des visuels (auto nesting)

   - Contour de découpe d'un PNG transparent : masque alpha → dilatation
     (transformée de distance euclidienne exacte) du décalage de découpe →
     remplissage des trous → suivi des bords → simplification (Douglas-Peucker)
     → lissage (Chaikin). Résultat en millimètres, relatif au coin haut-gauche
     du visuel (peut être négatif : le contour déborde du décalage).
   - Formes simples : rectangle, rectangle arrondi, ellipse.
   - Passage repère visuel → repère rouleau (rotation 0/90°).
   ===================================================================== */
(function (root) {
  'use strict';

  var cache = {};

  /** Transformée de distance 1D (Felzenszwalb & Huttenlocher), carré des distances. */
  function edt1d(f, n, d, v, z) {
    var k = 0, q, s;
    v[0] = 0; z[0] = -Infinity; z[1] = Infinity;
    for (q = 1; q < n; q++) {
      s = ((f[q] + q * q) - (f[v[k]] + v[k] * v[k])) / (2 * q - 2 * v[k]);
      while (s <= z[k]) { k--; s = ((f[q] + q * q) - (f[v[k]] + v[k] * v[k])) / (2 * q - 2 * v[k]); }
      k++; v[k] = q; z[k] = s; z[k + 1] = Infinity;
    }
    k = 0;
    for (q = 0; q < n; q++) { while (z[k + 1] < q) { k++; } d[q] = (q - v[k]) * (q - v[k]) + f[v[k]]; }
  }

  /** Dilatation d'un masque binaire d'un rayon r (en cellules). */
  function dilate(mask, w, h, r) {
    if (r <= 0) { return mask; }
    var INF = 1e20, n = Math.max(w, h), f = new Float64Array(n), d = new Float64Array(n), v = new Int32Array(n), z = new Float64Array(n + 1);
    var grid = new Float64Array(w * h), x, y;
    for (var i = 0; i < w * h; i++) { grid[i] = mask[i] ? 0 : INF; }
    for (x = 0; x < w; x++) {
      for (y = 0; y < h; y++) { f[y] = grid[y * w + x]; }
      edt1d(f, h, d, v, z);
      for (y = 0; y < h; y++) { grid[y * w + x] = d[y]; }
    }
    for (y = 0; y < h; y++) {
      for (x = 0; x < w; x++) { f[x] = grid[y * w + x]; }
      edt1d(f, w, d, v, z);
      for (x = 0; x < w; x++) { grid[y * w + x] = d[x]; }
    }
    var out = new Uint8Array(w * h), r2 = r * r;
    for (i = 0; i < w * h; i++) { out[i] = grid[i] <= r2 ? 1 : 0; }
    return out;
  }

  /** Remplit les trous (zones vides non reliées au bord) : seul le contour extérieur est découpé. */
  function fillHoles(mask, w, h) {
    var seen = new Uint8Array(w * h), stack = [], i, x, y;
    var push = function (p) { if (!mask[p] && !seen[p]) { seen[p] = 1; stack.push(p); } };
    for (x = 0; x < w; x++) { push(x); push((h - 1) * w + x); }
    for (y = 0; y < h; y++) { push(y * w); push(y * w + w - 1); }
    while (stack.length) {
      i = stack.pop(); x = i % w; y = (i / w) | 0;
      if (x > 0) { push(i - 1); }
      if (x < w - 1) { push(i + 1); }
      if (y > 0) { push(i - w); }
      if (y < h - 1) { push(i + w); }
    }
    for (i = 0; i < w * h; i++) { if (!mask[i] && !seen[i]) { mask[i] = 1; } }
    return mask;
  }

  /** Suivi des bords : boucles fermées de sommets de cellules (sens horaire, y vers le bas). */
  function trace(mask, w, h) {
    var at = function (x, y) { return x >= 0 && y >= 0 && x < w && y < h && mask[y * w + x] === 1; };
    var edges = {}, key = function (x, y) { return x + ',' + y; }, count = 0;
    var add = function (x1, y1, x2, y2) { var k = key(x1, y1); (edges[k] = edges[k] || []).push([x2, y2, x2 - x1, y2 - y1]); count++; };
    for (var y = 0; y < h; y++) {
      for (var x = 0; x < w; x++) {
        if (!mask[y * w + x]) { continue; }
        if (!at(x, y - 1)) { add(x, y, x + 1, y); }
        if (!at(x + 1, y)) { add(x + 1, y, x + 1, y + 1); }
        if (!at(x, y + 1)) { add(x + 1, y + 1, x, y + 1); }
        if (!at(x - 1, y)) { add(x, y + 1, x, y); }
      }
    }
    var loops = [];
    Object.keys(edges).forEach(function (start) {
      while (edges[start] && edges[start].length) {
        var p = start.split(',').map(Number), e = edges[start].shift(), loop = [p.slice()], dx = e[2], dy = e[3], cx = e[0], cy = e[1], guard = count + 4;
        while (!(cx === p[0] && cy === p[1]) && guard-- > 0) {
          loop.push([cx, cy]);
          var list = edges[key(cx, cy)];
          if (!list || !list.length) { break; }
          // Point de pincement : on tourne à droite en priorité (contours séparés)
          var pick = 0;
          if (list.length > 1) {
            for (var j = 0; j < list.length; j++) { if (list[j][2] === -dy && list[j][3] === dx) { pick = j; break; } }
          }
          var n = list.splice(pick, 1)[0];
          dx = n[2]; dy = n[3]; cx = n[0]; cy = n[1];
        }
        loops.push(corners(loop));
      }
    });
    return loops;
  }

  /** Ne garde que les sommets où la direction change. */
  function corners(pts) {
    var out = [], n = pts.length;
    for (var i = 0; i < n; i++) {
      var a = pts[(i - 1 + n) % n], b = pts[i], c = pts[(i + 1) % n];
      if ((b[0] - a[0]) * (c[1] - b[1]) - (b[1] - a[1]) * (c[0] - b[0]) !== 0) { out.push(b); }
    }
    return out.length >= 3 ? out : pts;
  }

  function area(poly) {
    var s = 0;
    for (var i = 0, n = poly.length; i < n; i++) { var a = poly[i], b = poly[(i + 1) % n]; s += a[0] * b[1] - b[0] * a[1]; }
    return s / 2;
  }

  function dp(pts, tol) {
    if (pts.length < 3) { return pts; }
    var keep = new Uint8Array(pts.length), stack = [[0, pts.length - 1]], t2 = tol * tol;
    keep[0] = keep[pts.length - 1] = 1;
    while (stack.length) {
      var s = stack.pop(), a = pts[s[0]], b = pts[s[1]], best = -1, bi = -1;
      var dx = b[0] - a[0], dy = b[1] - a[1], len2 = dx * dx + dy * dy;
      for (var i = s[0] + 1; i < s[1]; i++) {
        var p = pts[i], d;
        if (len2 === 0) { d = (p[0] - a[0]) * (p[0] - a[0]) + (p[1] - a[1]) * (p[1] - a[1]); }
        else { var c = (dx * (p[1] - a[1]) - dy * (p[0] - a[0])); d = c * c / len2; }
        if (d > best) { best = d; bi = i; }
      }
      if (best > t2) { keep[bi] = 1; stack.push([s[0], bi], [bi, s[1]]); }
    }
    return pts.filter(function (p, i) { return keep[i]; });
  }

  /** Simplification d'un polygone fermé (coupé en deux au point le plus éloigné du premier). */
  function simplifyClosed(poly, tol) {
    if (poly.length < 8) { return poly; }
    var far = 0, fd = -1;
    poly.forEach(function (p, i) { var d = (p[0] - poly[0][0]) * (p[0] - poly[0][0]) + (p[1] - poly[0][1]) * (p[1] - poly[0][1]); if (d > fd) { fd = d; far = i; } });
    var a = dp(poly.slice(0, far + 1), tol), b = dp(poly.slice(far).concat([poly[0]]), tol);
    return a.slice(0, -1).concat(b.slice(0, -1));
  }

  function chaikin(poly, iterations) {
    for (var k = 0; k < iterations; k++) {
      var out = [];
      for (var i = 0, n = poly.length; i < n; i++) {
        var a = poly[i], b = poly[(i + 1) % n];
        out.push([0.75 * a[0] + 0.25 * b[0], 0.75 * a[1] + 0.25 * b[1]], [0.25 * a[0] + 0.75 * b[0], 0.25 * a[1] + 0.75 * b[1]]);
      }
      poly = out;
    }
    return poly;
  }

  /**
   * Contour de découpe d'une image (bitmap/img/canvas) affichée à wMm × hMm, décalée de offsetMm.
   * @return [[[x, y], …], …] en mm (repère du visuel)
   */
  function contour(img, wMm, hMm, offsetMm, cacheKey) {
    var ck = cacheKey ? cacheKey + '|' + wMm + '|' + hMm + '|' + offsetMm : null;
    if (ck && cache[ck]) { return cache[ck]; }
    var g = Math.max(0.15, Math.max(wMm, hMm) / 700);
    var iw = Math.max(1, Math.round(wMm / g)), ih = Math.max(1, Math.round(hMm / g));
    var gx = wMm / iw, gy = hMm / ih, m = Math.ceil(offsetMm / Math.min(gx, gy)) + 2;
    var W = iw + 2 * m, H = ih + 2 * m;
    var cv = document.createElement('canvas');
    cv.width = W; cv.height = H;
    var ctx = cv.getContext('2d', { willReadFrequently: true });
    ctx.imageSmoothingEnabled = true;
    ctx.drawImage(img, m, m, iw, ih);
    var data = ctx.getImageData(0, 0, W, H).data, mask = new Uint8Array(W * H), any = false;
    for (var i = 0; i < W * H; i++) { if (data[i * 4 + 3] > 24) { mask[i] = 1; any = true; } }
    if (!any) { return rect(wMm, hMm, offsetMm); }
    mask = fillHoles(dilate(mask, W, H, offsetMm / Math.min(gx, gy)), W, H);
    var minArea = 4; // cellules
    var loops = trace(mask, W, H).filter(function (l) { return Math.abs(area(l)) >= minArea; }).map(function (l) {
      return chaikin(simplifyClosed(l, 0.7), 2).map(function (p) { return [(p[0] - m) * gx, (p[1] - m) * gy]; });
    });
    if (ck) { cache[ck] = loops; }
    return loops;
  }

  function rect(w, h, o) { return [[[-o, -o], [w + o, -o], [w + o, h + o], [-o, h + o]]]; }

  function rounded(w, h, o) {
    var r = Math.min(Math.min(w, h) * 0.12 + o, (Math.min(w, h) + 2 * o) / 2), pts = [], x0 = -o, y0 = -o, x1 = w + o, y1 = h + o;
    var corner = function (cx, cy, a0) { for (var k = 0; k <= 8; k++) { var a = (a0 + k * 90 / 8) * Math.PI / 180; pts.push([cx + r * Math.cos(a), cy + r * Math.sin(a)]); } };
    corner(x1 - r, y0 + r, 270); corner(x1 - r, y1 - r, 0); corner(x0 + r, y1 - r, 90); corner(x0 + r, y0 + r, 180);
    return [pts];
  }

  function ellipse(w, h, o) {
    var pts = [], rx = w / 2 + o, ry = h / 2 + o;
    for (var k = 0; k < 96; k++) { var a = k / 96 * 2 * Math.PI; pts.push([w / 2 + rx * Math.cos(a), h / 2 + ry * Math.sin(a)]); }
    return [pts];
  }

  /**
   * Chemins de découpe d'un visuel (mm, repère du visuel).
   * @param item {shape, has_alpha, _img, id}, wMm/hMm taille, offsetMm décalage
   */
  function cutPaths(item, wMm, hMm, offsetMm) {
    switch (item.shape) {
      case 'rounded': return rounded(wMm, hMm, offsetMm);
      case 'ellipse': return ellipse(wMm, hMm, offsetMm);
      case 'contour':
        if (item._img && Number(item.has_alpha)) {
          try { return contour(item._img, wMm, hMm, offsetMm, 'it' + item.id + '-' + (item.raster_path || '')); } catch (e) { /* image non lisible : rectangle */ }
        }
        return rect(wMm, hMm, offsetMm);
      default: return rect(wMm, hMm, offsetMm);
    }
  }

  /**
   * Repère visuel (mm) → repère rouleau (cm).
   * pl = {x, y, r} coin de l'encombrement ; pad = marge d'encombrement (cm) ; fw/fh = encombrement non tourné (cm)
   */
  function toRoll(poly, pl, pad, fw, fh) {
    return poly.map(function (p) {
      var ux = pad + p[0] / 10, uy = pad + p[1] / 10;
      return pl.r === 90 ? [pl.x + (fh - uy), pl.y + ux] : [pl.x + ux, pl.y + uy];
    });
  }

  root.HocGeometry = { contour: contour, cutPaths: cutPaths, toRoll: toRoll, rect: rect, rounded: rounded, ellipse: ellipse, clearCache: function () { cache = {}; } };
})(typeof self !== 'undefined' ? self : this);
