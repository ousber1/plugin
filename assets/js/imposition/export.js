/* =====================================================================
   HO CREATIVE — Exports de Smart imposition (feuilles à taille réelle)

   - PDF multipage : une page par feuille et par face, MediaBox = TrimBox = format
     de la feuille en points (1 mm = 72 / 25,4 pt), aucune mise à l'échelle.
     Calques optionnels « Impression » et « Découpe » (OCG) ; repères en couleur de
     repérage (/All) ; gamme CMJN ; traits de découpe en tons directs avec
     surimpression (CutContour, Thru-cut…). JPEG intégrés tels quels (DCTDecode,
     CMJN conservé) ; PNG / rendus intégrés sans perte avec transparence.
   - PNG / TIFF : rendu par bandes à la résolution choisie, résolution inscrite
     dans le fichier (pHYs / XResolution) ; un fichier par feuille et par face.
   - SVG : dimensions en mm, calques Impression / Repères / Découpe.
   Utilise les outils binaires de assets/js/nesting/export.js (HocExport.util).
   ===================================================================== */
(function (root) {
  'use strict';

  var MM_PT = 72 / 25.4;
  var U = function () { return root.HocExport.util; };
  var KAPPA = 0.5522847498;

  function intersects(a, top, bottom) { return a.y < bottom && a.y + a.h > top; }

  /* ------------------------------------------------------------------
     JPEG : en-tête SOF (dimensions, composantes) pour intégration directe
     ------------------------------------------------------------------ */
  function jpegInfo(b) {
    if (b[0] !== 0xFF || b[1] !== 0xD8) { return null; }
    var p = 2, adobe = false;
    while (p + 4 < b.length) {
      if (b[p] !== 0xFF) { p++; continue; }
      var m = b[p + 1], len = (b[p + 2] << 8) | b[p + 3];
      if (m === 0xEE) { adobe = true; }
      if ((m >= 0xC0 && m <= 0xC3) || (m >= 0xC5 && m <= 0xC7) || (m >= 0xC9 && m <= 0xCB) || (m >= 0xCD && m <= 0xCF)) {
        if (m > 0xC2) { return null; } // sans perte, arithmétique, hiérarchique : non pris en charge par DCTDecode
        return { h: (b[p + 5] << 8) | b[p + 6], w: (b[p + 7] << 8) | b[p + 8], n: b[p + 9], adobe: adobe };
      }
      if (m === 0xD8 || m === 0x01 || (m >= 0xD0 && m <= 0xD7)) { p += 2; continue; }
      p += 2 + len;
    }
    return null;
  }

  /* ------------------------------------------------------------------
     PDF
     ------------------------------------------------------------------ */
  /**
   * @param job {title, pages:[{w, h, name, art:[{key, img, url, mime, frames:[{p0,p1,p3}], clip:{x,y,w,h}}], marks, cuts:[{spot, polys}]}]}
   * @param opts {cutOnly, spotDie, progress}
   */
  async function pdf(job, opts) {
    var u = U(), num = u.num, k = MM_PT;
    u.needStreams();
    var objects = [], nextId = 10, images = {}, progress = opts.progress;
    var add = function (id, dict, stream) { objects.push({ id: id, dict: dict, stream: stream }); };
    var spots = {};
    job.pages.forEach(function (pg) { (pg.cuts || []).forEach(function (c) { if (!spots[c.spot]) { spots[c.spot] = 'CS' + Object.keys(spots).length; } }); });

    // Images (une fois par fichier)
    if (!opts.cutOnly) {
      var list = [];
      job.pages.forEach(function (pg) { pg.art.forEach(function (a) { if ((a.img || a.url) && !images[a.key]) { images[a.key] = null; list.push(a); } }); });
      for (var i = 0; i < list.length; i++) {
        var a = list[i], id = nextId++, done = false;
        if (a.mime === 'image/jpeg' && a.url) {
          try {
            var bytes = new Uint8Array(await (await fetch(a.url, { credentials: 'same-origin' })).arrayBuffer()), ji = jpegInfo(bytes);
            if (ji && (ji.n === 1 || ji.n === 3 || ji.n === 4)) {
              var cs = ji.n === 1 ? '/DeviceGray' : (ji.n === 3 ? '/DeviceRGB' : '/DeviceCMYK');
              add(id, '<< /Type /XObject /Subtype /Image /Width ' + ji.w + ' /Height ' + ji.h + ' /ColorSpace ' + cs + ' /BitsPerComponent 8'
                + (ji.n === 4 && ji.adobe ? ' /Decode [1 0 1 0 1 0 1 0]' : '') + ' /Filter /DCTDecode /Length ' + bytes.length + ' >>', bytes);
              done = true;
            }
          } catch (e) { done = false; }
        }
        if (!done) {
          if (!a.img) { throw new Error('Image non chargée : ' + a.key); }
          var px = u.pixels(a.img), z = await u.deflate(px.rgb), smask = null;
          if (px.a) {
            var za = await u.deflate(px.a);
            smask = nextId++;
            add(smask, '<< /Type /XObject /Subtype /Image /Width ' + px.w + ' /Height ' + px.h + ' /ColorSpace /DeviceGray /BitsPerComponent 8 /Filter /FlateDecode /Length ' + za.size + ' >>', u.concat(za.chunks, za.size));
          }
          add(id, '<< /Type /XObject /Subtype /Image /Width ' + px.w + ' /Height ' + px.h + ' /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /FlateDecode'
            + (smask ? ' /SMask ' + smask + ' 0 R' : '') + ' /Length ' + z.size + ' >>', u.concat(z.chunks, z.size));
        }
        images[a.key] = { id: id, name: 'Im' + id };
        if (progress) { progress(0.75 * (i + 1) / list.length); }
        await u.nextFrame();
      }
    }

    var xo = Object.keys(images).filter(function (kk) { return images[kk]; }).map(function (kk) { return '/' + images[kk].name + ' ' + images[kk].id + ' 0 R'; }).join(' ');
    var csDict = '/CSAll [/Separation /All /DeviceCMYK << /FunctionType 2 /Domain [0 1] /C0 [0 0 0 0] /C1 [1 1 1 1] /N 1 >>]'
      + Object.keys(spots).map(function (spot) {
        var tint = spot === opts.spotDie ? '1 0 0 0' : '0 1 0 0';
        return ' /' + spots[spot] + ' [/Separation /' + spot.replace(/[^A-Za-z0-9_-]/g, '') + ' /DeviceCMYK << /FunctionType 2 /Domain [0 1] /C0 [0 0 0 0] /C1 [' + tint + '] /N 1 >>]';
      }).join('');
    var resources = '<< ' + (xo ? '/XObject << ' + xo + ' >> ' : '') + '/ColorSpace << ' + csDict + ' >> /ExtGState << /GS0 << /Type /ExtGState /OP true /op true /OPM 1 >> >>'
      + ' /Font << /F1 4 0 R >> /Properties << /ocP 5 0 R /ocC 6 0 R >> >>';
    var kids = [];
    for (var pi = 0; pi < job.pages.length; pi++) {
      var pg = job.pages[pi], H = pg.h * k, W = pg.w * k, c = [];
      var Q = function (x, y) { return [x * k, H - y * k]; };
      if (!opts.cutOnly) {
        c.push('/OC /ocP BDC');
        pg.art.forEach(function (a) {
          var im = images[a.key];
          if (!im) { return; }
          var r = a.clip, q0 = Q(r.x, r.y + r.h);
          c.push('q ' + num(q0[0]) + ' ' + num(q0[1]) + ' ' + num(r.w * k) + ' ' + num(r.h * k) + ' re W n');
          a.frames.forEach(function (f) {
            var P0 = Q(f.p0[0], f.p0[1]), P1 = Q(f.p1[0], f.p1[1]), P3 = Q(f.p3[0], f.p3[1]);
            c.push('q ' + [P1[0] - P0[0], P1[1] - P0[1], P0[0] - P3[0], P0[1] - P3[1], P3[0], P3[1]].map(num).join(' ') + ' cm /' + im.name + ' Do Q');
          });
          c.push('Q');
        });
        if (pg.marks) { c.push(pdfMarks(pg.marks, Q, k)); }
        c.push('EMC');
      }
      if (pg.cuts && pg.cuts.length) {
        c.push('/OC /ocC BDC /GS0 gs 0.25 w 1 J 1 j');
        Object.keys(spots).forEach(function (spot) {
          var cuts = pg.cuts.filter(function (cut) { return cut.spot === spot; });
          if (!cuts.length) { return; }
          c.push('/' + spots[spot] + ' CS 1 SCN');
          cuts.forEach(function (cut) {
            cut.polys.forEach(function (poly) {
              c.push(poly.map(function (p, i) { var q = Q(p[0], p[1]); return num(q[0]) + ' ' + num(q[1]) + (i ? ' l' : ' m'); }).join(' ') + ' h S');
            });
          });
        });
        c.push('EMC');
      }
      var content = await u.deflate(u.ascii(c.join('\n'))), pid = nextId++, cid = nextId++;
      add(cid, '<< /Filter /FlateDecode /Length ' + content.size + ' >>', u.concat(content.chunks, content.size));
      add(pid, '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ' + num(W) + ' ' + num(H) + '] /TrimBox [0 0 ' + num(W) + ' ' + num(H) + ']'
        + ' /Resources ' + resources + ' /Contents ' + cid + ' 0 R >>');
      kids.push(pid + ' 0 R');
      if (progress) { progress(0.75 + 0.25 * (pi + 1) / job.pages.length); }
    }
    add(1, '<< /Type /Catalog /Pages 2 0 R /OCProperties << /OCGs [5 0 R 6 0 R] /D << /Order [5 0 R 6 0 R] /ON [5 0 R 6 0 R] >> >> >>');
    add(2, '<< /Type /Pages /Kids [' + kids.join(' ') + '] /Count ' + kids.length + ' >>');
    add(3, '<< /Producer (HO CREATIVE Smart imposition) /Title <' + utf16hex(String(job.title || '')) + '> /CreationDate (D:' + new Date().toISOString().replace(/[-:T]/g, '').slice(0, 14) + ') >>');
    add(4, '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>');
    add(5, '<< /Type /OCG /Name (Impression) >>');
    add(6, '<< /Type /OCG /Name (Decoupe) >>');
    return { blob: writePdf(objects), pages: kids.length };
  }

  function writePdf(objects) {
    var u = U();
    objects.sort(function (a, b) { return a.id - b.id; });
    var parts = [u.latin1('%PDF-1.6\n%\xE2\xE3\xCF\xD3\n')], pos = parts[0].length, xref = {}, max = 0;
    objects.forEach(function (o) {
      xref[o.id] = pos; max = Math.max(max, o.id);
      var head = u.latin1(o.id + ' 0 obj\n' + o.dict + (o.stream ? '\nstream\n' : '\nendobj\n'));
      parts.push(head); pos += head.length;
      if (o.stream) { var tail = u.latin1('\nendstream\nendobj\n'); parts.push(o.stream, tail); pos += o.stream.length + tail.length; }
    });
    var x = 'xref\n0 ' + (max + 1) + '\n0000000000 65535 f \n';
    for (var id = 1; id <= max; id++) { x += xref[id] !== undefined ? String(xref[id]).padStart(10, '0') + ' 00000 n \n' : '0000000000 65535 f \n'; }
    x += 'trailer\n<< /Size ' + (max + 1) + ' /Root 1 0 R /Info 3 0 R >>\nstartxref\n' + pos + '\n%%EOF\n';
    parts.push(u.latin1(x));
    return new Blob(parts, { type: 'application/pdf' });
  }

  function pdfEsc(s) {
    // Helvetica WinAnsi : caractères hors Latin-1 remplacés
    return String(s).replace(/[^\x20-\x7E\xA0-\xFF]/g, '?').replace(/[()\\]/g, function (c) { return '\\' + c; });
  }

  function pdfMarks(m, Q, k) {
    var num = U().num, c = ['q /CSAll CS 1 SCN /CSAll cs 1 scn 0.25 w 0 J'];
    var seg = function (s) { var a = Q(s[0], s[1]), b = Q(s[2], s[3]); c.push(num(a[0]) + ' ' + num(a[1]) + ' m ' + num(b[0]) + ' ' + num(b[1]) + ' l S'); };
    m.crops.forEach(seg);
    m.guides.forEach(seg);
    if (m.bleeds.length) { c.push('[1 1] 0 d'); m.bleeds.forEach(seg); c.push('[] 0 d'); }
    m.regs.forEach(function (g) {
      var o = Q(g.x, g.y), r = g.r * k, ri = r * 0.55;
      [r * 0.75, ri * 0.6].forEach(function (rad) {
        var kk = rad * KAPPA, x = o[0], y = o[1];
        c.push(num(x + rad) + ' ' + num(y) + ' m ' + [x + rad, y + kk, x + kk, y + rad, x, y + rad].map(num).join(' ') + ' c '
          + [x - kk, y + rad, x - rad, y + kk, x - rad, y].map(num).join(' ') + ' c ' + [x - rad, y - kk, x - kk, y - rad, x, y - rad].map(num).join(' ') + ' c '
          + [x + kk, y - rad, x + rad, y - kk, x + rad, y].map(num).join(' ') + ' c S');
      });
      c.push(num(o[0] - r) + ' ' + num(o[1]) + ' m ' + num(o[0] + r) + ' ' + num(o[1]) + ' l S ' + num(o[0]) + ' ' + num(o[1] - r) + ' m ' + num(o[0]) + ' ' + num(o[1] + r) + ' l S');
    });
    m.bar.forEach(function (b) {
      var p = Q(b.x, b.y + b.h);
      c.push(b.c.map(num).join(' ') + ' k ' + num(p[0]) + ' ' + num(p[1]) + ' ' + num(b.w * k) + ' ' + num(b.h * k) + ' re f');
    });
    if (m.slug) {
      var s = Q(m.slug.x, m.slug.y);
      c.push('BT /F1 ' + num(m.slug.size * k) + ' Tf /CSAll cs 1 scn ' + num(s[0]) + ' ' + num(s[1]) + ' Td (' + pdfEsc(m.slug.text) + ') Tj ET');
    }
    c.push('Q');
    return c.join('\n');
  }

  /* ------------------------------------------------------------------
     Rendu raster (PNG / TIFF) d'une page, par bandes
     ------------------------------------------------------------------ */
  function drawPage(ctx, pg, k, top, rows) {
    var bottom = (top + rows) / k;
    ctx.setTransform(k, 0, 0, k, 0, -top);
    pg.art.forEach(function (a) {
      if (!a.img || !intersects(a.clip, top / k, bottom)) { return; }
      ctx.save();
      ctx.beginPath(); ctx.rect(a.clip.x, a.clip.y, a.clip.w, a.clip.h); ctx.clip();
      a.frames.forEach(function (f) {
        ctx.save();
        ctx.transform(f.p1[0] - f.p0[0], f.p1[1] - f.p0[1], f.p3[0] - f.p0[0], f.p3[1] - f.p0[1], f.p0[0], f.p0[1]);
        ctx.drawImage(a.img, 0, 0, 1, 1);
        ctx.restore();
      });
      ctx.restore();
    });
    if (pg.marks) { drawMarks(ctx, pg.marks, '#000'); }
  }

  /** Repères sur un contexte 2D en mm (aperçu et exports raster). */
  function drawMarks(ctx, m, color) {
    ctx.save();
    ctx.strokeStyle = color; ctx.fillStyle = color; ctx.lineWidth = 0.1; ctx.lineCap = 'butt';
    var seg = function (s) { ctx.beginPath(); ctx.moveTo(s[0], s[1]); ctx.lineTo(s[2], s[3]); ctx.stroke(); };
    m.crops.forEach(seg); m.guides.forEach(seg);
    if (m.bleeds.length) { ctx.setLineDash([0.35, 0.35]); m.bleeds.forEach(seg); ctx.setLineDash([]); }
    m.regs.forEach(function (g) {
      ctx.beginPath(); ctx.arc(g.x, g.y, g.r * 0.75, 0, Math.PI * 2); ctx.stroke();
      ctx.beginPath(); ctx.arc(g.x, g.y, g.r * 0.33, 0, Math.PI * 2); ctx.stroke();
      seg([g.x - g.r, g.y, g.x + g.r, g.y]); seg([g.x, g.y - g.r, g.x, g.y + g.r]);
    });
    m.bar.forEach(function (b) {
      var cc = b.c, r = Math.round(255 * (1 - cc[0]) * (1 - cc[3])), gg = Math.round(255 * (1 - cc[1]) * (1 - cc[3])), bb = Math.round(255 * (1 - cc[2]) * (1 - cc[3]));
      ctx.fillStyle = 'rgb(' + r + ',' + gg + ',' + bb + ')'; ctx.fillRect(b.x, b.y, b.w, b.h);
    });
    if (m.slug) { ctx.fillStyle = color; ctx.font = m.slug.size + 'px Helvetica, Arial, sans-serif'; ctx.textBaseline = 'alphabetic'; ctx.fillText(m.slug.text, m.slug.x, m.slug.y); }
    ctx.restore();
  }

  async function bands(pg, dpi, onBand, progress) {
    var k = dpi / 25.4, W = Math.round(pg.w * k), H = Math.round(pg.h * k);
    if (W > 32000 || H > 64000) { throw new Error('Image de ' + W + ' × ' + H + ' px trop grande : réduisez la résolution.'); }
    var bandH = Math.max(16, Math.min(2048, Math.floor(4e6 / W)));
    var cv = document.createElement('canvas');
    cv.width = W; cv.height = bandH;
    var ctx = cv.getContext('2d', { willReadFrequently: true });
    ctx.imageSmoothingEnabled = true; ctx.imageSmoothingQuality = 'high';
    for (var top = 0; top < H; top += bandH) {
      var rows = Math.min(bandH, H - top);
      ctx.setTransform(1, 0, 0, 1, 0, 0);
      ctx.clearRect(0, 0, W, bandH);
      if (pg.background) { ctx.fillStyle = pg.background; ctx.fillRect(0, 0, W, bandH); }
      drawPage(ctx, pg, k, top, rows);
      await onBand(ctx.getImageData(0, 0, W, rows).data, rows, W);
      if (progress) { progress((top + rows) / H); }
      await U().nextFrame();
    }
    return { W: W, H: H, bandH: bandH };
  }

  async function png(pg, dpi, progress) {
    var u = U();
    u.needStreams();
    var z = u.deflater();
    var dims = await bands(pg, dpi, async function (data, rows, w) {
      var stride = w * 4, buf = new Uint8Array(rows * (stride + 1));
      for (var y = 0; y < rows; y++) { buf[y * (stride + 1)] = 0; buf.set(data.subarray(y * stride, (y + 1) * stride), y * (stride + 1) + 1); }
      await z.write(buf);
    }, progress);
    var res = await z.close();
    var ihdr = new Uint8Array(13), dv = new DataView(ihdr.buffer);
    dv.setUint32(0, dims.W); dv.setUint32(4, dims.H); ihdr[8] = 8; ihdr[9] = 6;
    var ppm = Math.round(dpi / 0.0254), phys = new Uint8Array(9), pv = new DataView(phys.buffer);
    pv.setUint32(0, ppm); pv.setUint32(4, ppm); phys[8] = 1;
    var parts = [new Uint8Array([137, 80, 78, 71, 13, 10, 26, 10])];
    parts = parts.concat(u.chunk('IHDR', ihdr), u.chunk('pHYs', phys), u.chunk('tEXt', u.latin1('Software\0HO CREATIVE Smart imposition')));
    var all = u.concat(res.chunks, res.size);
    for (var o = 0; o < all.length; o += 1048576) { parts = parts.concat(u.chunk('IDAT', all.subarray(o, Math.min(all.length, o + 1048576)))); }
    parts = parts.concat(u.chunk('IEND', new Uint8Array(0)));
    return { blob: new Blob(parts, { type: 'image/png' }), px_width: dims.W, px_height: dims.H };
  }

  async function tiff(pg, dpi, progress) {
    var u = U();
    u.needStreams();
    var strips = [], counts = [];
    var dims = await bands(pg, dpi, async function (data) {
      var r = await u.deflate(new Uint8Array(data.buffer, data.byteOffset, data.byteLength));
      strips.push(u.concat(r.chunks, r.size)); counts.push(r.size);
    }, progress);
    var n = strips.length, offs = [], pos = 8;
    strips.forEach(function (s) { offs.push(pos); pos += s.length; if (pos % 2) { pos++; } });
    var software = u.latin1('HO CREATIVE Smart imposition\0');
    var tags = [
      [256, 4, 1, dims.W], [257, 4, 1, dims.H], [258, 3, 4, 'bps'], [259, 3, 1, 8], [262, 3, 1, 2],
      [273, 4, n, 'offs'], [277, 3, 1, 4], [278, 4, 1, dims.bandH], [279, 4, n, 'counts'],
      [282, 5, 1, 'xres'], [283, 5, 1, 'yres'], [284, 3, 1, 1], [296, 3, 1, 2], [305, 2, software.length, 'soft'], [338, 3, 1, 2]
    ];
    var ifdPos = pos, extra = ifdPos + 2 + tags.length * 12 + 4, blocks = {};
    var alloc = function (name, bytes) { blocks[name] = { at: extra, bytes: bytes }; extra += bytes.length + (bytes.length % 2); };
    var le = function (vals, size) { var b = new Uint8Array(vals.length * size), d = new DataView(b.buffer); vals.forEach(function (v, i) { if (size === 2) { d.setUint16(i * 2, v, true); } else { d.setUint32(i * 4, v, true); } }); return b; };
    alloc('bps', le([8, 8, 8, 8], 2));
    if (n > 1) { alloc('offs', le(offs, 4)); alloc('counts', le(counts, 4)); }
    alloc('xres', le([dpi * 1000, 1000], 4)); alloc('yres', le([dpi * 1000, 1000], 4)); alloc('soft', software);
    var ifd = new Uint8Array(extra - ifdPos), d = new DataView(ifd.buffer);
    d.setUint16(0, tags.length, true);
    tags.forEach(function (t, i) {
      var o = 2 + i * 12, v = t[3];
      d.setUint16(o, t[0], true); d.setUint16(o + 2, t[1], true); d.setUint32(o + 4, t[2], true);
      if (v === 'offs' && n === 1) { d.setUint32(o + 8, offs[0], true); }
      else if (v === 'counts' && n === 1) { d.setUint32(o + 8, counts[0], true); }
      else if (typeof v === 'string') { d.setUint32(o + 8, blocks[v].at, true); }
      else if (t[1] === 3) { d.setUint16(o + 8, v, true); }
      else { d.setUint32(o + 8, v, true); }
    });
    d.setUint32(2 + tags.length * 12, 0, true);
    Object.keys(blocks).forEach(function (name) { ifd.set(blocks[name].bytes, blocks[name].at - ifdPos); });
    var head = new Uint8Array(8), hd = new DataView(head.buffer);
    head[0] = 0x49; head[1] = 0x49; hd.setUint16(2, 42, true); hd.setUint32(4, ifdPos, true);
    var parts = [head];
    strips.forEach(function (s) { parts.push(s); if (s.length % 2) { parts.push(new Uint8Array(1)); } });
    parts.push(ifd);
    return { blob: new Blob(parts, { type: 'image/tiff' }), px_width: dims.W, px_height: dims.H };
  }

  /** Chaîne PDF en UTF-16BE (BOM) : titres avec accents, tirets, arabe. */
  function utf16hex(str) {
    var h = 'FEFF';
    for (var i = 0; i < str.length; i++) { h += ('0000' + str.charCodeAt(i).toString(16).toUpperCase()).slice(-4); }
    return h;
  }

  /* ------------------------------------------------------------------
     SVG (mm)
     ------------------------------------------------------------------ */
  async function svg(pg, opts) {
    var u = U(), num = u.num, esc = u.esc, out = [];
    out.push('<?xml version="1.0" encoding="UTF-8"?>',
      '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" xmlns:inkscape="http://www.inkscape.org/namespaces/inkscape" version="1.1" width="'
      + num(pg.w) + 'mm" height="' + num(pg.h) + 'mm" viewBox="0 0 ' + num(pg.w) + ' ' + num(pg.h) + '">',
      '<title>' + esc((opts.title || '') + ' — ' + pg.name) + '</title>');
    if (!opts.cutOnly) {
      var data = opts.cache || {}, defs = [], body = [];
      for (var i = 0; i < pg.art.length; i++) {
        var a = pg.art[i];
        if (!a.url) { continue; }
        if (!data[a.url]) { data[a.url] = await u.blobToDataUrl(await (await fetch(a.url, { credentials: 'same-origin' })).blob()); }
        defs.push('<clipPath id="c' + i + '"><rect x="' + num(a.clip.x) + '" y="' + num(a.clip.y) + '" width="' + num(a.clip.w) + '" height="' + num(a.clip.h) + '"/></clipPath>');
        body.push('<g clip-path="url(#c' + i + ')">' + a.frames.map(function (f) {
          return '<image x="0" y="0" width="1" height="1" preserveAspectRatio="none" transform="matrix(' + [f.p1[0] - f.p0[0], f.p1[1] - f.p0[1], f.p3[0] - f.p0[0], f.p3[1] - f.p0[1], f.p0[0], f.p0[1]].map(num).join(' ')
            + ')" xlink:href="' + data[a.url] + '"/>';
        }).join('') + '</g>');
        if (opts.progress) { opts.progress(0.9 * (i + 1) / pg.art.length); }
      }
      out.push('<defs>' + defs.join('') + '</defs>');
      out.push('<g id="Impression" inkscape:groupmode="layer" inkscape:label="Impression">' + body.join('') + '</g>');
      if (pg.marks) {
        var m = pg.marks, mk = ['<g id="Reperes" inkscape:groupmode="layer" inkscape:label="Repères" fill="none" stroke="#000" stroke-width="0.1">'];
        var seg = function (s, dash) { mk.push('<line x1="' + num(s[0]) + '" y1="' + num(s[1]) + '" x2="' + num(s[2]) + '" y2="' + num(s[3]) + '"' + (dash ? ' stroke-dasharray="0.35 0.35"' : '') + '/>'); };
        m.crops.forEach(function (s) { seg(s); }); m.guides.forEach(function (s) { seg(s); }); m.bleeds.forEach(function (s) { seg(s, true); });
        m.regs.forEach(function (g) {
          mk.push('<circle cx="' + num(g.x) + '" cy="' + num(g.y) + '" r="' + num(g.r * 0.75) + '"/><circle cx="' + num(g.x) + '" cy="' + num(g.y) + '" r="' + num(g.r * 0.33) + '"/>');
          seg([g.x - g.r, g.y, g.x + g.r, g.y]); seg([g.x, g.y - g.r, g.x, g.y + g.r]);
        });
        m.bar.forEach(function (b) {
          var cc = b.c, rgb = [Math.round(255 * (1 - cc[0]) * (1 - cc[3])), Math.round(255 * (1 - cc[1]) * (1 - cc[3])), Math.round(255 * (1 - cc[2]) * (1 - cc[3]))];
          mk.push('<rect x="' + num(b.x) + '" y="' + num(b.y) + '" width="' + num(b.w) + '" height="' + num(b.h) + '" fill="rgb(' + rgb.join(',') + ')" stroke="none"/>');
        });
        if (m.slug) { mk.push('<text x="' + num(m.slug.x) + '" y="' + num(m.slug.y) + '" font-family="Helvetica, Arial, sans-serif" font-size="' + num(m.slug.size) + '" fill="#000" stroke="none">' + esc(m.slug.text) + '</text>'); }
        mk.push('</g>');
        out.push(mk.join(''));
      }
    }
    (pg.cuts || []).forEach(function (cut) {
      var color = cut.spot === opts.spotDie ? '#00A0E9' : '#FF00FF', id = cut.spot.replace(/[^A-Za-z0-9_-]/g, '');
      out.push('<g id="' + id + '" inkscape:groupmode="layer" inkscape:label="' + esc(cut.spot) + '" fill="none" stroke="' + color + '" stroke-width="0.25">');
      cut.polys.forEach(function (poly) { out.push('<path d="' + poly.map(function (p, i) { return (i ? 'L' : 'M') + num(p[0]) + ' ' + num(p[1]); }).join(' ') + ' Z"/>'); });
      out.push('</g>');
    });
    out.push('</svg>');
    return { blob: new Blob([out.join('\n')], { type: 'image/svg+xml' }) };
  }

  /* ------------------------------------------------------------------
     Point d'entrée : renvoie une liste de fichiers [{blob, page, px_width, px_height}]
     ------------------------------------------------------------------ */
  async function run(format, job, opts) {
    opts = opts || {};
    var p = opts.progress, n = job.pages.length;
    if (!n) { throw new Error('Aucune feuille à exporter.'); }
    if (format === 'pdf' || format === 'pdf_cut') {
      var r = await pdf(job, Object.assign({}, opts, { cutOnly: format === 'pdf_cut' }));
      return [{ blob: r.blob, page: null, pages: r.pages }];
    }
    var out = [], cache = {};
    for (var i = 0; i < n; i++) {
      var sub = function (f) { if (p) { p((i + f) / n); } }, pg = job.pages[i], res;
      if (format === 'png') { res = await png(pg, opts.dpi, sub); }
      else if (format === 'tiff') { res = await tiff(pg, opts.dpi, sub); }
      else if (format === 'svg' || format === 'svg_cut') { res = await svg(pg, Object.assign({}, opts, { cutOnly: format === 'svg_cut', cache: cache, progress: sub, title: job.title })); }
      else { throw new Error('Format inconnu.'); }
      res.page = pg; out.push(res);
    }
    return out;
  }

  root.HocImposeExport = { run: run, drawMarks: drawMarks, jpegInfo: jpegInfo, MM_PT: MM_PT };
})(typeof self !== 'undefined' ? self : this);
