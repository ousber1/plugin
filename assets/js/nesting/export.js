/* =====================================================================
   HO CREATIVE — Exports d'impression à l'échelle (auto nesting)

   Fichiers produits dans le navigateur, aux dimensions physiques exactes :
   - PNG  : RGBA 8 bits, transparence conservée, résolution inscrite (pHYs),
            rendu par bandes et compression en flux (rouleaux de plusieurs mètres) ;
   - TIFF : RGBA non associé (ExtraSamples = 2), Deflate par bande, X/YResolution ;
   - PDF  : page = largeur du rouleau × longueur utilisée (1 cm = 72/2,54 pt),
            visuels intégrés à leur résolution d'origine (masque alpha /SMask),
            traits de découpe en ton direct (CutContour / Thru-cut, surimpression) ;
            au-delà de 508 cm, /UserUnit conserve l'échelle réelle ;
   - SVG  : millimètres (width/height en cm), calques Print / CutContour / Thru-cut.
   ===================================================================== */
(function (root) {
  'use strict';

  var CM_PT = 72 / 2.54;

  /* ---------- Outils binaires ---------- */
  var CRC = (function () {
    var t = new Uint32Array(256);
    for (var n = 0; n < 256; n++) { var c = n; for (var k = 0; k < 8; k++) { c = c & 1 ? 0xEDB88320 ^ (c >>> 1) : c >>> 1; } t[n] = c >>> 0; }
    return t;
  })();
  function crc32(parts) {
    var c = 0xFFFFFFFF;
    parts.forEach(function (u) { for (var i = 0; i < u.length; i++) { c = CRC[(c ^ u[i]) & 0xFF] ^ (c >>> 8); } });
    return (c ^ 0xFFFFFFFF) >>> 0;
  }
  function u32be(v) { return new Uint8Array([(v >>> 24) & 255, (v >>> 16) & 255, (v >>> 8) & 255, v & 255]); }
  function ascii(s) { var u = new Uint8Array(s.length); for (var i = 0; i < s.length; i++) { u[i] = s.charCodeAt(i) & 255; } return u; }
  function latin1(s) { return ascii(unescape(encodeURIComponent(s)).replace(/[^\x00-\xff]/g, '?')); }

  function needStreams() {
    if (typeof CompressionStream === 'undefined') {
      throw new Error('Navigateur trop ancien pour l\'export (CompressionStream) : utilisez Chrome, Edge, Firefox ou Safari à jour.');
    }
  }

  /** Compression zlib en flux (CompressionStream « deflate » = format zlib). */
  function deflater() {
    var cs = new CompressionStream('deflate'), writer = cs.writable.getWriter(), chunks = [], size = 0;
    var reading = (async function () {
      var r = cs.readable.getReader();
      for (;;) { var x = await r.read(); if (x.done) { break; } chunks.push(x.value); size += x.value.length; }
    })();
    return {
      write: function (u8) { return writer.write(u8); },
      close: async function () { await writer.close(); await reading; return { chunks: chunks, size: size }; }
    };
  }
  async function deflate(u8) { var d = deflater(); await d.write(u8); return d.close(); }
  function concat(chunks, size) { var out = new Uint8Array(size), o = 0; chunks.forEach(function (c) { out.set(c, o); o += c.length; }); return out; }

  function nextFrame() { return new Promise(function (r) { setTimeout(r, 0); }); }

  /* ---------- Préparation commune ---------- */

  /**
   * ops : [{item, img, x, y, r, w, h, pad}] en cm, déjà relatifs à la zone exportée.
   * Rectangle du visuel tourné : bx, by, bw (largeur à l'écran), bh.
   */
  function box(op) {
    var bx = op.x + op.pad, by = op.y + op.pad;
    return op.r === 90 ? { bx: bx, by: by, bw: op.h, bh: op.w } : { bx: bx, by: by, bw: op.w, bh: op.h };
  }

  function bleedOffsets(b) {
    if (!(b > 0)) { return []; }
    var out = [];
    [b, b / 2].forEach(function (rad, ring) {
      var n = ring ? 8 : 16;
      for (var i = 0; i < n; i++) { var a = (i + ring * 0.5) / n * 2 * Math.PI; out.push([rad * Math.cos(a), rad * Math.sin(a)]); }
    });
    return out;
  }

  /** Dessin d'un visuel dans une bande raster (k = px/cm, top = première ligne de la bande). */
  function drawRaster(ctx, op, k, top, bleed) {
    if (!op.img) { return; }
    var b = box(op), offs = bleedOffsets(bleed).concat([[0, 0]]);
    offs.forEach(function (o) {
      var left = Math.round((b.bx + o[0]) * k), y0 = Math.round((b.by + o[1]) * k);
      var bw = Math.round((b.bx + o[0] + b.bw) * k) - left, bh = Math.round((b.by + o[1] + b.bh) * k) - y0;
      if (op.r === 90) {
        ctx.save(); ctx.translate(left + bw, y0 - top); ctx.rotate(Math.PI / 2);
        ctx.drawImage(op.img, 0, 0, bh, bw); ctx.restore();
      } else {
        ctx.drawImage(op.img, left, y0 - top, bw, bh);
      }
    });
  }

  /** Rend la zone par bandes et appelle onBand(rgba Uint8ClampedArray, rows). */
  async function renderBands(job, dpi, onBand, progress) {
    var k = dpi / 2.54, W = Math.round(job.width * k), H = Math.round(job.length * k);
    if (W < 1 || H < 1) { throw new Error('Zone d\'export vide.'); }
    if (W > 32000) { throw new Error('Largeur de ' + W + ' px trop grande pour le navigateur : réduisez la résolution (32 000 px maximum).'); }
    var bandH = Math.max(16, Math.min(2048, Math.floor(4e6 / W)));
    var cv = document.createElement('canvas');
    cv.width = W; cv.height = bandH;
    var ctx = cv.getContext('2d', { willReadFrequently: true });
    ctx.imageSmoothingEnabled = true;
    ctx.imageSmoothingQuality = 'high';
    for (var top = 0; top < H; top += bandH) {
      var rows = Math.min(bandH, H - top);
      ctx.clearRect(0, 0, W, bandH);
      for (var i = 0; i < job.ops.length; i++) {
        var op = job.ops[i], b = box(op), m = (job.bleed || 0) + 0.05;
        if ((b.by - m) * k < top + rows && (b.by + b.bh + m) * k > top) { drawRaster(ctx, op, k, top, job.bleed); }
      }
      var data = ctx.getImageData(0, 0, W, rows).data;
      await onBand(data, rows, W);
      if (progress) { progress(Math.min(1, (top + rows) / H)); }
      await nextFrame();
    }
    return { W: W, H: H, bandH: bandH };
  }

  /* ---------- PNG ---------- */
  function chunk(type, data) {
    var t = ascii(type);
    return [u32be(data.length), t, data, u32be(crc32([t, data]))];
  }

  async function png(job, dpi, progress) {
    needStreams();
    var k = dpi / 2.54, W = Math.round(job.width * k), H = Math.round(job.length * k);
    var z = deflater(), idat = [];
    var dims = await renderBands(job, dpi, async function (data, rows, w) {
      var stride = w * 4, buf = new Uint8Array(rows * (stride + 1));
      for (var y = 0; y < rows; y++) { buf[y * (stride + 1)] = 0; buf.set(data.subarray(y * stride, (y + 1) * stride), y * (stride + 1) + 1); }
      await z.write(buf);
    }, progress);
    var res = await z.close();
    var ihdr = new Uint8Array(13), dv = new DataView(ihdr.buffer);
    dv.setUint32(0, W); dv.setUint32(4, H); ihdr[8] = 8; ihdr[9] = 6; ihdr[10] = 0; ihdr[11] = 0; ihdr[12] = 0;
    var ppm = Math.round(dpi / 0.0254), phys = new Uint8Array(9), pv = new DataView(phys.buffer);
    pv.setUint32(0, ppm); pv.setUint32(4, ppm); phys[8] = 1;
    var parts = [new Uint8Array([137, 80, 78, 71, 13, 10, 26, 10])];
    parts = parts.concat(chunk('IHDR', ihdr), chunk('pHYs', phys), chunk('tEXt', latin1('Software\0HO CREATIVE auto nesting')));
    // IDAT découpé en morceaux de 1 Mo maximum
    var all = concat(res.chunks, res.size);
    for (var o = 0; o < all.length; o += 1048576) { parts = parts.concat(chunk('IDAT', all.subarray(o, Math.min(all.length, o + 1048576)))); }
    parts = parts.concat(chunk('IEND', new Uint8Array(0)));
    return { blob: new Blob(parts, { type: 'image/png' }), px_width: dims.W, px_height: dims.H };
  }

  /* ---------- TIFF ---------- */
  async function tiff(job, dpi, progress) {
    needStreams();
    var strips = [], counts = [], bandH = 0;
    var dims = await renderBands(job, dpi, async function (data, rows) {
      var r = await deflate(new Uint8Array(data.buffer, data.byteOffset, data.byteLength));
      strips.push(concat(r.chunks, r.size)); counts.push(r.size);
      if (!bandH) { bandH = rows; }
    }, progress);
    var n = strips.length, offs = [], pos = 8;
    strips.forEach(function (s) { offs.push(pos); pos += s.length; if (pos % 2) { pos++; } });
    var software = latin1('HO CREATIVE auto nesting\0');
    var tags = [
      [256, 4, 1, dims.W], [257, 4, 1, dims.H], [258, 3, 4, 'bps'], [259, 3, 1, 8], [262, 3, 1, 2],
      [273, 4, n, 'offs'], [277, 3, 1, 4], [278, 4, 1, dims.bandH], [279, 4, n, 'counts'],
      [282, 5, 1, 'xres'], [283, 5, 1, 'yres'], [284, 3, 1, 1], [296, 3, 1, 2], [305, 2, software.length, 'soft'], [338, 3, 1, 2]
    ];
    var ifdPos = pos, ifdSize = 2 + tags.length * 12 + 4, extra = ifdPos + ifdSize, blocks = {};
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

  /* ---------- PDF ---------- */
  function num(v) { var s = (Math.round(v * 10000) / 10000).toFixed(4); return s.replace(/\.?0+$/, '') || '0'; }

  function pixels(img) {
    var w = img.naturalWidth || img.width, h = img.naturalHeight || img.height;
    var cv = document.createElement('canvas');
    cv.width = w; cv.height = h;
    var ctx = cv.getContext('2d', { willReadFrequently: true });
    ctx.drawImage(img, 0, 0);
    var data = ctx.getImageData(0, 0, w, h).data, rgb = new Uint8Array(w * h * 3), a = new Uint8Array(w * h), alpha = false;
    for (var i = 0, j = 0; i < w * h; i++, j += 4) {
      rgb[i * 3] = data[j]; rgb[i * 3 + 1] = data[j + 1]; rgb[i * 3 + 2] = data[j + 2]; a[i] = data[j + 3];
      if (data[j + 3] !== 255) { alpha = true; }
    }
    return { w: w, h: h, rgb: rgb, a: alpha ? a : null };
  }

  async function pdf(job, opts, progress) {
    needStreams();
    var u = 1, Wpt = job.width * CM_PT, Hpt = job.length * CM_PT;
    if (Math.max(Wpt, Hpt) > 14400) { u = Math.ceil(Math.max(Wpt, Hpt) / 14400 * 100) / 100; }
    var k = CM_PT / u, H = job.length * k, W = job.width * k;
    var objects = [], images = {}, nextId = 6;
    var add = function (id, dict, stream) { objects.push({ id: id, dict: dict, stream: stream }); };
    // Images (une seule fois par fichier)
    if (!opts.cutOnly) {
      var list = job.ops.filter(function (o) { return o.img; }), done = 0;
      for (var i = 0; i < list.length; i++) {
        var op = list[i], key = op.item.raster_path || ('it' + op.item.id);
        if (images[key]) { continue; }
        var px = pixels(op.img), z = await deflate(px.rgb), smask = null;
        if (px.a) {
          var za = await deflate(px.a);
          smask = nextId++;
          add(smask, '<< /Type /XObject /Subtype /Image /Width ' + px.w + ' /Height ' + px.h + ' /ColorSpace /DeviceGray /BitsPerComponent 8 /Filter /FlateDecode /Length ' + za.size + ' >>', concat(za.chunks, za.size));
        }
        var id = nextId++;
        add(id, '<< /Type /XObject /Subtype /Image /Width ' + px.w + ' /Height ' + px.h + ' /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /FlateDecode'
          + (smask ? ' /SMask ' + smask + ' 0 R' : '') + ' /Length ' + z.size + ' >>', concat(z.chunks, z.size));
        images[key] = { id: id, name: 'Im' + id };
        done++;
        if (progress) { progress(0.8 * (i + 1) / list.length); }
        await nextFrame();
      }
    }
    // Contenu de la page
    var c = [];
    if (!opts.cutOnly) {
      job.ops.forEach(function (op) {
        if (!op.img) { return; }
        var im = images[op.item.raster_path || ('it' + op.item.id)], b = box(op);
        bleedOffsets(job.bleed).concat([[0, 0]]).forEach(function (o) {
          var bx = (b.bx + o[0]) * k, by = (b.by + o[1]) * k, w = op.w * k, h = op.h * k;
          var m = op.r === 90 ? [0, -w, h, 0, bx, H - by] : [w, 0, 0, h, bx, H - by - h];
          c.push('q ' + m.map(num).join(' ') + ' cm /' + im.name + ' Do Q');
        });
      });
    }
    var cs = '';
    if (job.cuts && job.cuts.length) {
      var spots = {};
      job.cuts.forEach(function (cut) { spots[cut.spot] = spots[cut.spot] || ('CS' + Object.keys(spots).length); });
      c.push('/GS0 gs 0.25 w 1 J 1 j');
      Object.keys(spots).forEach(function (spot) {
        c.push('/' + spots[spot] + ' CS 1 SCN');
        job.cuts.filter(function (cut) { return cut.spot === spot; }).forEach(function (cut) {
          cut.polys.forEach(function (poly) {
            c.push(poly.map(function (p, i) { return num(p[0] * k) + ' ' + num(H - p[1] * k) + (i ? ' l' : ' m'); }).join(' ') + ' h S');
          });
        });
      });
      cs = ' /ColorSpace << ' + Object.keys(spots).map(function (spot) {
        var tint = spot === opts.spotDie ? '1 0 0 0' : '0 1 0 0';
        return '/' + spots[spot] + ' [/Separation /' + spot.replace(/[^A-Za-z0-9_-]/g, '') + ' /DeviceCMYK << /FunctionType 2 /Domain [0 1] /C0 [0 0 0 0] /C1 [' + tint + '] /N 1 >>]';
      }).join(' ') + ' >> /ExtGState << /GS0 << /Type /ExtGState /OP true /op true /OPM 1 >> >>';
    }
    var content = await deflate(ascii(c.join('\n')));
    var xo = Object.keys(images).map(function (kk) { return '/' + images[kk].name + ' ' + images[kk].id + ' 0 R'; }).join(' ');
    add(1, '<< /Type /Catalog /Pages 2 0 R >>');
    add(2, '<< /Type /Pages /Kids [3 0 R] /Count 1 >>');
    add(3, '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ' + num(W) + ' ' + num(H) + '] /TrimBox [0 0 ' + num(W) + ' ' + num(H) + ']'
      + (u !== 1 ? ' /UserUnit ' + num(u) : '') + ' /Resources << ' + (xo ? '/XObject << ' + xo + ' >>' : '') + cs + ' >> /Contents 4 0 R >>');
    add(4, '<< /Filter /FlateDecode /Length ' + content.size + ' >>', concat(content.chunks, content.size));
    add(5, '<< /Producer (HO CREATIVE auto nesting) /Title (' + (opts.title || '').replace(/[()\\]/g, '') + ') /CreationDate (D:' + new Date().toISOString().replace(/[-:T]/g, '').slice(0, 14) + ') >>');
    objects.sort(function (a, b) { return a.id - b.id; });
    var parts = [latin1('%PDF-1.6\n%\xE2\xE3\xCF\xD3\n')], pos = parts[0].length, xref = [];
    objects.forEach(function (o) {
      xref[o.id] = pos;
      var head = latin1(o.id + ' 0 obj\n' + o.dict + (o.stream ? '\nstream\n' : '\nendobj\n'));
      parts.push(head); pos += head.length;
      if (o.stream) { var tail = latin1('\nendstream\nendobj\n'); parts.push(o.stream, tail); pos += o.stream.length + tail.length; }
    });
    var size = objects.length + 1, x = 'xref\n0 ' + size + '\n0000000000 65535 f \n';
    for (var id = 1; id < size; id++) { x += String(xref[id]).padStart(10, '0') + ' 00000 n \n'; }
    x += 'trailer\n<< /Size ' + size + ' /Root 1 0 R /Info 5 0 R >>\nstartxref\n' + pos + '\n%%EOF\n';
    parts.push(latin1(x));
    if (progress) { progress(1); }
    return { blob: new Blob(parts, { type: 'application/pdf' }), userUnit: u };
  }

  /* ---------- SVG ---------- */
  function blobToDataUrl(blob) {
    return new Promise(function (res, rej) { var r = new FileReader(); r.onload = function () { res(r.result); }; r.onerror = rej; r.readAsDataURL(blob); });
  }
  function esc(s) { return String(s).replace(/[&<>"]/g, function (ch) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[ch]; }); }
  function mm(v) { return num(v * 10); }

  async function svg(job, opts, progress) {
    var out = ['<?xml version="1.0" encoding="UTF-8"?>',
      '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" xmlns:inkscape="http://www.inkscape.org/namespaces/inkscape" version="1.1" width="' + num(job.width) + 'cm" height="' + num(job.length) + 'cm" viewBox="0 0 ' + mm(job.width) + ' ' + mm(job.length) + '">',
      '<title>' + esc(opts.title || 'Auto nesting') + '</title>'];
    if (!opts.cutOnly) {
      var urls = {}, list = job.ops.filter(function (o) { return o.img && o.url; });
      for (var i = 0; i < list.length; i++) {
        var key = list[i].url;
        if (!urls[key]) { urls[key] = await blobToDataUrl(await (await fetch(key, { credentials: 'same-origin' })).blob()); }
        if (progress) { progress(0.7 * (i + 1) / list.length); }
      }
      out.push('<defs>');
      Object.keys(urls).forEach(function (key, i) { urls[key] = { id: 'img' + i, data: urls[key] }; });
      out.push('</defs><g id="Print" inkscape:groupmode="layer" inkscape:label="Print">');
      job.ops.forEach(function (op) {
        if (!op.img || !op.url) { return; }
        var b = box(op), u = urls[op.url];
        bleedOffsets(job.bleed).concat([[0, 0]]).forEach(function (o) {
          var bx = b.bx + o[0], by = b.by + o[1], attrs = ' width="' + mm(op.w) + '" height="' + mm(op.h) + '" preserveAspectRatio="none" xlink:href="' + u.data + '"';
          out.push(op.r === 90
            ? '<image x="0" y="0"' + attrs + ' transform="translate(' + mm(bx + op.h) + ' ' + mm(by) + ') rotate(90)"/>'
            : '<image x="' + mm(bx) + '" y="' + mm(by) + '"' + attrs + '/>');
        });
      });
      out.push('</g>');
    }
    (job.cuts || []).forEach(function (cut) {
      var color = cut.spot === opts.spotDie ? '#00A0E9' : '#FF00FF', id = cut.spot.replace(/[^A-Za-z0-9_-]/g, '');
      out.push('<g id="' + id + '" inkscape:groupmode="layer" inkscape:label="' + esc(cut.spot) + '" fill="none" stroke="' + color + '" stroke-width="0.1">');
      cut.polys.forEach(function (poly) {
        out.push('<path d="' + poly.map(function (p, i) { return (i ? 'L' : 'M') + mm(p[0]) + ' ' + mm(p[1]); }).join(' ') + ' Z"/>');
      });
      out.push('</g>');
    });
    out.push('</svg>');
    if (progress) { progress(1); }
    return { blob: new Blob([out.join('\n')], { type: 'image/svg+xml' }) };
  }

  /* ---------- Point d'entrée ---------- */
  /**
   * @param format 'png'|'tiff'|'pdf'|'pdf_cut'|'svg'|'svg_cut'
   * @param job {width, length (cm), ops, cuts:[{spot, polys:[[[x,y]…]]}] (cm, relatifs), bleed (cm)}
   * @param opts {dpi, title, spotKiss, spotDie, progress}
   */
  async function run(format, job, opts) {
    var p = opts.progress;
    switch (format) {
      case 'png': return png(job, opts.dpi, p);
      case 'tiff': return tiff(job, opts.dpi, p);
      case 'pdf': return pdf(job, opts, p);
      case 'pdf_cut': return pdf(job, Object.assign({}, opts, { cutOnly: true }), p);
      case 'svg': return svg(job, opts, p);
      case 'svg_cut': return svg(job, Object.assign({}, opts, { cutOnly: true }), p);
    }
    throw new Error('Format inconnu.');
  }

  root.HocExport = { run: run, CM_PT: CM_PT,
    // Outils binaires partagés (Smart imposition)
    util: { crc32: crc32, u32be: u32be, ascii: ascii, latin1: latin1, needStreams: needStreams, deflater: deflater, deflate: deflate,
      concat: concat, nextFrame: nextFrame, chunk: chunk, pixels: pixels, num: num, esc: esc, blobToDataUrl: blobToDataUrl } };
})(typeof self !== 'undefined' ? self : this);
