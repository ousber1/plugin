/* Tests du moteur d'imbrication (Node, sans dépendance) : node tests/js/nesting-engine.test.js
   Sortie : une ligne JSON {passed, failed, failures[]} ; code de sortie 1 en cas d'échec. */
'use strict';
const path = require('path');
const N = require(path.join(__dirname, '../../assets/js/nesting/engine.js'));
let passed = 0; const failures = [];
const ok = (cond, msg) => { if (cond) { passed++; } else { failures.push(msg); } };

/** Vérifie une disposition : tout dans la zone utile, aucun chevauchement, espacement respecté. */
function check(name, items, opts, res) {
  const area = { x0: opts.marginLeft || 0, x1: (opts.marginLeft || 0) + opts.width, y0: opts.marginTop || 0, y1: opts.maxLength > 0 ? (opts.marginTop || 0) + opts.maxLength : Infinity };
  const rects = res.placements.map((p, i) => ({ key: i, x: p.x, y: p.y, w: p.w, h: p.h }));
  const v = N.validate(rects, area, opts.spacing);
  ok(v.outside.length === 0, name + ' : visuels hors zone ' + v.outside.length);
  ok(v.overlaps.length === 0, name + ' : chevauchements ' + v.overlaps.length);
  ok(v.tooClose.length === 0, name + ' : espacement non respecté ' + v.tooClose.length);
  // Dimensions conservées (avec ou sans rotation)
  const byId = Object.fromEntries(items.map(it => [it.id, it]));
  ok(res.placements.every(p => { const it = byId[p.id]; return p.r === 0 ? (Math.abs(p.w - it.w) < 1e-6 && Math.abs(p.h - it.h) < 1e-6) : (Math.abs(p.w - it.h) < 1e-6 && Math.abs(p.h - it.w) < 1e-6); }), name + ' : dimensions modifiées');
  const total = items.reduce((s, it) => s + it.qty, 0);
  ok(res.placements.length + res.unplaced.length === total, name + ' : exemplaires perdus');
  const maxBottom = Math.max(0, ...res.placements.map(p => p.y + p.h)) - (opts.marginTop || 0);
  ok(Math.abs(maxBottom - res.length) < 1e-6, name + ' : longueur incohérente ' + maxBottom + ' / ' + res.length);
  return res;
}

// 1. Cas à solution exacte : 6 carrés 10×10 sur 30 cm, sans espace → 20 cm
{
  const items = [{ id: 1, w: 10, h: 10, qty: 6 }], opts = { width: 30, spacing: 0, strategy: 'fast' };
  const r = check('exact', items, opts, N.pack(items, opts));
  ok(r.length === 20, 'exact : longueur ' + r.length + ' au lieu de 20');
}
// 2. Rotation utile : visuel 28×10 sur une largeur de 12 → doit tourner
{
  const items = [{ id: 1, w: 28, h: 10, qty: 2 }], opts = { width: 12, spacing: 0 };
  const r = check('rotation', items, opts, N.pack(items, opts));
  ok(r.placements.every(p => p.r === 90) && r.unplaced.length === 0, 'rotation : non utilisée');
  const r2 = N.pack(items, { width: 12, rotate: false });
  ok(r2.unplaced.length === 2, 'rotation interdite : les visuels trop larges doivent rester non placés');
}
// 3. Espacement et marges : 2 visuels 14,9 cm avec 0,2 cm d'espace sur 30 cm utiles → côte à côte (14,9+0,2+14,9 = 30)
{
  const items = [{ id: 1, w: 14.9, h: 5, qty: 2 }], opts = { width: 30, spacing: 0.2, marginLeft: 0.5, marginTop: 1, rotate: false };
  const r = check('espacement', items, opts, N.pack(items, opts));
  ok(r.length === 5, 'espacement : longueur ' + r.length);
  ok(Math.abs(Math.min(...r.placements.map(p => p.x)) - 0.5) < 1e-9 && r.placements.every(p => p.y >= 1), 'marges non appliquées');
}
// 4. DTF 30 cm, tailles variées : fast / balanced / max — max <= fast, utilisation correcte
const mixed = [
  { id: 'logo', w: 9.5, h: 9.5, qty: 24 }, { id: 'dos', w: 28, h: 32, qty: 3 }, { id: 'coeur', w: 7, h: 6.2, qty: 40 },
  { id: 'manche', w: 4, h: 18, qty: 12 }, { id: 'poitrine', w: 12, h: 8, qty: 15 }, { id: 'texte', w: 22, h: 4.5, qty: 10 }
];
{
  const opts = { width: 29, spacing: 0.3, marginLeft: 0.5, marginTop: 1 };
  const area = mixed.reduce((s, it) => s + (it.w + 0.3) * (it.h + 0.3) * it.qty, 0);
  const lower = area / 29.3;
  const f = check('dtf fast', mixed, opts, N.pack(mixed, { ...opts, strategy: 'fast' }));
  const b = check('dtf balanced', mixed, opts, N.pack(mixed, { ...opts, strategy: 'balanced' }));
  const m = check('dtf max', mixed, opts, N.pack(mixed, { ...opts, strategy: 'max', iterations: 300, timeBudgetMs: 20000 }));
  ok(b.length <= f.length + 1e-9, 'balanced pire que fast ' + b.length + ' > ' + f.length);
  ok(m.length <= b.length + 1e-9, 'max pire que balanced ' + m.length + ' > ' + b.length);
  ok(m.length < lower * 1.15, 'dtf : utilisation trop faible (' + m.length + ' cm, borne ' + lower.toFixed(1) + ')');
  console.error('DTF 30 cm : fast ' + f.length + ' / balanced ' + b.length + ' (' + b.ms + ' ms) / max ' + m.length + ' — borne inférieure ' + lower.toFixed(1));
}
// 5. Vinyle 100 cm, 600 exemplaires : rapide et valide
{
  const items = [{ id: 'a', w: 5, h: 5, qty: 300 }, { id: 'b', w: 8, h: 3, qty: 200 }, { id: 'c', w: 20, h: 12, qty: 60 }, { id: 'd', w: 45, h: 30, qty: 40 }];
  const opts = { width: 98, spacing: 0.4, marginLeft: 1, marginTop: 1 };
  const t = Date.now();
  const r = check('vinyle 100', items, opts, N.pack(items, { ...opts, strategy: 'balanced' }));
  ok(Date.now() - t < 15000, 'vinyle : trop lent ' + (Date.now() - t) + ' ms');
  const area = items.reduce((s, it) => s + (it.w + 0.4) * (it.h + 0.4) * it.qty, 0);
  ok(r.length < area / 98.4 * 1.15, 'vinyle : utilisation trop faible');
  console.error('Vinyle 100 cm : ' + r.placements.length + ' exemplaires, ' + r.length + ' cm en ' + (Date.now() - t) + ' ms — borne ' + (area / 98.4).toFixed(1));
}
// 6. Longueur limitée : les visuels qui ne tiennent pas sont « restants »
{
  const items = [{ id: 1, w: 10, h: 10, qty: 10 }], opts = { width: 30, maxLength: 20, strategy: 'balanced' };
  const r = check('longueur max', items, opts, N.pack(items, opts));
  ok(r.placements.length === 6 && r.unplaced.length === 4, 'longueur max : ' + r.placements.length + ' placés');
}
// 7. Insertion dans les vides d'une disposition existante
{
  const existing = [{ x: 0, y: 0, w: 20, h: 10 }];
  const r = N.insert(existing, [{ id: 'n', w: 9, h: 9, qty: 1 }], { width: 30, spacing: 0.5 });
  ok(r.placements.length === 1 && r.placements[0].x >= 20.5 && r.placements[0].y === 0, 'insert : position ' + JSON.stringify(r.placements[0]));
}
// 8. Ordre de la liste respecté
{
  const items = [{ id: 'petit', w: 2, h: 2, qty: 1 }, { id: 'grand', w: 30, h: 10, qty: 1 }];
  const r = N.pack(items, { width: 30, keepOrder: true });
  ok(r.placements.find(p => p.id === 'petit').y === 0 && r.placements.find(p => p.id === 'grand').y === 2, 'ordre de la liste non respecté');
}
// 9. Validation : chevauchement détecté
{
  const v = N.validate([{ key: 'a', x: 0, y: 0, w: 10, h: 10 }, { key: 'b', x: 9, y: 9, w: 5, h: 5 }, { key: 'c', x: 31, y: 0, w: 5, h: 5 }], { x0: 0, x1: 30, y0: 0, y1: Infinity }, 0);
  ok(v.overlaps.length === 1 && v.outside.length === 1, 'validation : ' + JSON.stringify(v));
}
console.log(JSON.stringify({ passed, failed: failures.length, failures }));
process.exit(failures.length ? 1 : 0);
