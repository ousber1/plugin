/* Tests du moteur de Smart imposition (Node) : node tests/js/imposition.test.js
   Dernière ligne de sortie : JSON {passed, failed, failures}. Code de sortie 1 en cas d'échec. */
'use strict';
const I = require('../../assets/js/imposition/impose.js');

let passed = 0; const failures = [];
const ok = (cond, msg) => { if (cond) { passed++; } else { failures.push(msg); } };
const eq = (a, b, msg) => ok(a === b, msg + ' (attendu ' + JSON.stringify(b) + ', obtenu ' + JSON.stringify(a) + ')');

const base = (o) => Object.assign({
  sheet_w_mm: 320, sheet_h_mm: 450, margin_top_mm: 10, margin_bottom_mm: 10, margin_left_mm: 10, margin_right_mm: 10,
  gutter_mm: 0, allow_rotation: 1, strategy: 'balanced', exact_quantities: 0, duplex: 0, flip: 'long', back_offset_x_mm: 0, back_offset_y_mm: 0,
  cut_mode: 'none', cut_offset_mm: 0, crop_offset_mm: 3, crop_length_mm: 5, mark_crop: 1, mark_bleed: 0, mark_registration: 1,
  registration_position: 'sides', mark_colorbar: 1, mark_slug: 1, mark_cut_guides: 1, waste_percent: 0, timeBudgetMs: 800,
}, o || {});
const item = (id, w, h, q, o) => Object.assign({ id, name: 'V' + id, width_mm: w, height_mm: h, bleed_mm: 0, quantity: q, allow_rotation: 1, per_sheet_max: 0, spacing_mm: null }, o || {});

/** Contrôle géométrique indépendant : zone imprimable, gouttière, fond perdu. */
function checkSheets(P, items, sheets, label) {
  const by = {}; items.forEach(i => { by[i.id] = i; });
  const A = I.area(P), gut = P.gutter_mm;
  sheets.forEach((s, si) => {
    const rects = s.positions.map(p => ({ r: I.footRect(p, I.geom(by[p.item_id], P)), p }));
    rects.forEach(({ r, p }) => {
      ok(r.x >= A.x0 - 0.01 && r.y >= A.y0 - 0.01 && r.x + r.w <= A.x1 + 0.01 && r.y + r.h <= A.y1 + 0.01, label + ' : pose hors zone imprimable (feuille ' + (si + 1) + ')');
      const g = I.geom(by[p.item_id], P), t = I.trimRect(p, g), b = I.bleedRect(p, g);
      ok(b.x >= r.x - 0.01 && b.y >= r.y - 0.01 && b.x + b.w <= r.x + r.w + 0.01 && b.y + b.h <= r.y + r.h + 0.01, label + ' : fond perdu hors encombrement');
      ok(Math.abs(t.x - b.x - g.bleed) < 0.01 && Math.abs(t.w - (b.w - 2 * g.bleed)) < 0.01, label + ' : fond perdu autour du format fini');
    });
    for (let i = 0; i < rects.length; i++) {
      for (let j = i + 1; j < rects.length; j++) {
        const a = rects[i].r, b = rects[j].r;
        const gx = Math.max(b.x - (a.x + a.w), a.x - (b.x + b.w)), gy = Math.max(b.y - (a.y + a.h), a.y - (b.y + b.h));
        ok(Math.max(gx, gy) >= gut - 0.01, label + ' : gouttière non respectée ou chevauchement (feuille ' + (si + 1) + ')');
      }
    }
  });
}
const total = (sheets) => sheets.reduce((s, x) => s + x.runs, 0);
const covered = (items, sheets) => {
  const c = {}; sheets.forEach(s => s.positions.forEach(p => { c[p.item_id] = (c[p.item_id] || 0) + s.runs; }));
  return items.every(i => (c[i.id] || 0) >= i.quantity);
};

/* TEST 1 — Cartes de visite 90 × 50 mm sur SRA3 */
{
  const P = base({ gutter_mm: 0 }), it = item(1, 90, 50, 1000, { bleed_mm: 2 });
  const cap = I.capacity(it, P);
  // Encombrement 94 × 54 : grille portrait 3 × 7 = 21, paysage 5 × 4 = 20, mixte 5 × 4 + 3 = 23
  ok(cap.count >= 23, 'T1 : au moins 23 cartes par SRA3 (obtenu ' + cap.count + ', ' + cap.method + ')');
  const r = I.plan(P, [it]);
  eq(r.sheets.length, 1, 'T1 : un seul montage');
  eq(r.sheets[0].runs, Math.ceil(1000 / cap.count), 'T1 : nombre de feuilles = ceil(1000 / poses)');
  checkSheets(P, [it], r.sheets, 'T1');
  eq(I.validate(P, [it], r.sheets).errors.length, 0, 'T1 : disposition valide');
  // Sans fond perdu, marges 5 : 90 × 50 → 3 × 8 = 24 au minimum
  const c2 = I.capacity(item(2, 90, 50, 1), base({ margin_top_mm: 5, margin_bottom_mm: 5, margin_left_mm: 5, margin_right_mm: 5 }));
  ok(c2.count >= 26, 'T1 : sans fond perdu, au moins 26 cartes (obtenu ' + c2.count + ')');
}

/* TEST 2 + 6 — 100 stickers 50 × 50 sur feuille personnalisée, plusieurs feuilles */
{
  const P = base({ sheet_w_mm: 300, sheet_h_mm: 400, gutter_mm: 3 }), it = item(1, 50, 50, 100);
  const cap = I.capacity(it, P);
  eq(cap.count, 35, 'T2 : 5 × 7 = 35 stickers par feuille 300 × 400 (gouttière 3)');
  const r = I.plan(P, [it]);
  eq(total(r.sheets), 3, 'T6 : 3 feuilles pour 100 stickers');
  ok(covered([it], r.sheets), 'T2 : 100 stickers couverts');
  checkSheets(P, [it], r.sheets, 'T2');
  const ex = I.plan(Object.assign({}, P, { exact_quantities: 1 }), [it]);
  eq(ex.sheets.length, 2, 'T6 : quantités exactes = 2 montages (35 × 2 + 30)');
  eq(ex.sheets[0].runs * ex.sheets[0].positions.length + ex.sheets[1].runs * ex.sheets[1].positions.length, 100, 'T6 : exactement 100 stickers, aucun en plus');
  const st = I.stats(P, [it], r.sheets);
  eq(st.sheets_net, 3, 'T6 : statistiques — feuilles');
  eq(st.overs, 5, 'T6 : 5 stickers en plus');
  ok(Math.abs(st.utilization - 100 * 105 * 2500 / (3 * 300 * 400)) < 0.01, 'T6 : utilisation = surface finie / surface papier');
}

/* TEST 3 + 8 — Plusieurs visuels de tailles et quantités différentes */
{
  const P = base({ gutter_mm: 2 });
  const items = [item(1, 90, 50, 200, { bleed_mm: 2 }), item(2, 148, 105, 40, { bleed_mm: 3 }), item(3, 100, 100, 30, { bleed_mm: 2 }), item(4, 210, 99, 25, { bleed_mm: 2, allow_rotation: 0 })];
  ['fast', 'balanced', 'max'].forEach(strategy => {
    const Q = Object.assign({}, P, { strategy });
    const r = I.plan(Q, items);
    ok(covered(items, r.sheets), 'T3 (' + strategy + ') : toutes les quantités couvertes');
    checkSheets(Q, items, r.sheets, 'T3 ' + strategy);
    const v = I.validate(Q, items, r.sheets);
    eq(v.errors.length, 0, 'T8 (' + strategy + ') : aucun chevauchement ni débordement');
    eq(v.missing.length, 0, 'T8 (' + strategy + ') : aucune pose manquante');
    r.sheets.forEach(s => s.positions.filter(p => p.item_id === 4).forEach(p => ok(p.r === 0, 'T3 : rotation interdite respectée')));
    let area = 0; items.forEach(i => { const g = I.geom(i, Q); area += i.quantity * (g.fw + 2) * (g.fh + 2); });
    ok(total(r.sheets) >= Math.ceil(area / (302 * 432)), 'T3 : pas moins de feuilles que la borne théorique');
  });
  // Exactes : aucune pose en plus
  const ex = I.plan(Object.assign({}, P, { exact_quantities: 1 }), items);
  const c = {}; ex.sheets.forEach(s => s.positions.forEach(p => { c[p.item_id] = (c[p.item_id] || 0) + s.runs; }));
  ok(items.every(i => c[i.id] === i.quantity), 'T3 : quantités exactes respectées ' + JSON.stringify(c));
  // T8 : une disposition fausse est refusée
  const bad = [{ runs: 1, positions: [{ item_id: 1, x: 10, y: 10, r: 0 }, { item_id: 1, x: 40, y: 20, r: 0 }, { item_id: 2, x: 300, y: 10, r: 0 }, { item_id: 4, x: 10, y: 200, r: 90 }] }];
  const v = I.validate(P, items, bad);
  ok(v.errors.some(e => /chevauchent/.test(e)), 'T8 : chevauchement détecté');
  ok(v.errors.some(e => /zone imprimable/.test(e)), 'T8 : débordement détecté');
  ok(v.errors.some(e => /rotation/.test(e)), 'T8 : rotation interdite détectée');
}

/* TEST 4 — La rotation améliore ou maintient l'utilisation */
{
  const cases = [[90, 50, 320, 450], [100, 60, 210, 297], [120, 80, 297, 420], [85, 55, 320, 450], [148, 210, 320, 450], [70, 45, 297, 420], [63, 88, 320, 450]];
  cases.forEach(([w, h, sw, sh]) => {
    const P = base({ sheet_w_mm: sw, sheet_h_mm: sh, margin_top_mm: 5, margin_bottom_mm: 5, margin_left_mm: 5, margin_right_mm: 5, gutter_mm: 2 });
    const with90 = I.capacity(item(1, w, h, 1, { bleed_mm: 2 }), P).count;
    const without = I.capacity(item(1, w, h, 1, { bleed_mm: 2 }), Object.assign({}, P, { allow_rotation: 0 })).count;
    ok(with90 >= without, 'T4 : rotation ≥ sans rotation pour ' + w + '×' + h + ' sur ' + sw + '×' + sh + ' (' + with90 + ' / ' + without + ')');
  });
  const P = base(), it = item(1, 90, 50, 1, { bleed_mm: 2 });
  ok(I.capacity(it, P).count > I.capacity(it, Object.assign({}, P, { allow_rotation: 0 })).count, 'T4 : la rotation améliore les cartes 90 × 50 sur SRA3');
}

/* TEST 5 — Marges, gouttières, fond perdu, espacement propre */
{
  const P = base({ margin_top_mm: 15, margin_left_mm: 12, margin_right_mm: 8, margin_bottom_mm: 20, gutter_mm: 4 });
  const items = [item(1, 85, 55, 60, { bleed_mm: 3 }), item(2, 50, 50, 40, { bleed_mm: 1, spacing_mm: 10 })];
  const r = I.plan(P, items);
  checkSheets(P, items, r.sheets, 'T5');
  // Espacement propre 10 mm : distance ≥ 10 entre le visuel 2 et ses voisins
  const by = { 1: items[0], 2: items[1] };
  r.sheets.forEach(s => {
    const R = s.positions.map(p => ({ id: p.item_id, b: I.bleedRect(p, I.geom(by[p.item_id], P)) }));
    for (let i = 0; i < R.length; i++) {
      for (let j = i + 1; j < R.length; j++) {
        if (R[i].id !== 2 && R[j].id !== 2) { continue; }
        const a = R[i].b, b = R[j].b, gx = Math.max(b.x - (a.x + a.w), a.x - (b.x + b.w)), gy = Math.max(b.y - (a.y + a.h), a.y - (b.y + b.h));
        ok(Math.max(gx, gy) >= 10 - 0.01, 'T5 : espacement propre de 10 mm respecté');
      }
    }
  });
  // Plus grand que la zone : signalé, jamais placé
  const big = I.plan(P, [item(9, 500, 100, 2)]);
  ok(big.errors.length === 1 && big.sheets.length === 0, 'T5 : visuel trop grand signalé');
  // Poses maximum par feuille
  const lim = I.plan(base(), [item(1, 50, 50, 100, { per_sheet_max: 10 })]);
  ok(lim.sheets.every(s => s.positions.length <= 10) && total(lim.sheets) === 10, 'T5 : 10 poses maximum par feuille → 10 feuilles');
}

/* TEST 9 — Recto / verso */
{
  const items = [item(1, 90, 50, 100, { bleed_mm: 2 }), item(2, 60, 40, 30, { bleed_mm: 2 })];
  ['long', 'short', 'none'].forEach(flip => {
    const P = base({ duplex: 1, flip, margin_left_mm: 7, margin_right_mm: 13, margin_top_mm: 9, margin_bottom_mm: 17 });
    const r = I.plan(P, items);
    r.sheets.forEach(s => eq(I.duplexCheck(P, items, s), 0, 'T9 : recto et verso alignés (' + flip + ')'));
    // Verso : même zone, aucune pose hors feuille
    r.sheets.forEach(s => s.positions.forEach(p => {
      const g = I.geom(items.find(i => i.id === p.item_id), P), b = I.footRect(I.backPos(p, g, P), g);
      ok(b.x >= -0.01 && b.y >= -0.01 && b.x + b.w <= P.sheet_w_mm + 0.01 && b.y + b.h <= P.sheet_h_mm + 0.01, 'T9 : verso dans la feuille (' + flip + ')');
    }));
  });
  const P = base({ duplex: 1, flip: 'long', back_offset_x_mm: 0.4, back_offset_y_mm: -0.3 });
  const r = I.plan(P, items);
  eq(I.duplexCheck(P, items, r.sheets[0]), 0.4, 'T9 : le calage verso est mesuré (0,4 mm)');
  // Bord court : l'image verso est tournée de 180°
  const p0 = r.sheets[0].positions[0], g0 = I.geom(items[0], P);
  eq(I.backPos(p0, g0, base({ flip: 'short' })).r, (p0.r + 180) % 360, 'T9 : bord court = verso tourné de 180°');
}

/* Repères : jamais sur un visuel */
{
  const P = base({ gutter_mm: 6, mark_bleed: 1 }), items = [item(1, 90, 50, 200, { bleed_mm: 2 }), item(2, 60, 60, 20, { bleed_mm: 2 })];
  const r = I.plan(P, items);
  r.sheets.forEach(s => {
    const m = I.marks(P, items, s.positions, { text: 'IMP-2026-0001 · Test · Feuille 1/1 · Recto' });
    const by = { 1: items[0], 2: items[1] };
    const arts = s.positions.map(p => I.bleedRect(p, I.geom(by[p.item_id], P)));
    const hit = (seg) => arts.some(a => {
      const x1 = Math.min(seg[0], seg[2]), x2 = Math.max(seg[0], seg[2]), y1 = Math.min(seg[1], seg[3]), y2 = Math.max(seg[1], seg[3]);
      return x1 < a.x + a.w && x2 > a.x && y1 < a.y + a.h && y2 > a.y;
    });
    ok(m.crops.length > 0, 'Repères : traits de coupe générés');
    ok(m.crops.concat(m.bleeds, m.guides).every(sg => !hit(sg)), 'Repères : aucun trait sur un visuel');
    ok(m.regs.length === 4, 'Repères : 4 cibles de repérage (marges de 10 mm)');
    ok(m.regs.every(g => !arts.some(a => g.x + g.r > a.x && g.x - g.r < a.x + a.w && g.y + g.r > a.y && g.y - g.r < a.y + a.h)), 'Repères : cibles hors visuels');
    ok(m.bar.length >= 5, 'Repères : gamme de contrôle');
    ok(m.slug && m.slug.y <= P.sheet_h_mm, 'Repères : identification de feuille');
    ok(m.crops.concat(m.bleeds, m.guides).every(sg => sg.every((v, i) => v >= -0.01 && v <= (i % 2 ? P.sheet_h_mm : P.sheet_w_mm) + 0.01)), 'Repères : dans la feuille');
  });
  const tight = I.marks(base({ margin_top_mm: 3, margin_bottom_mm: 3, margin_left_mm: 3, margin_right_mm: 3 }), [item(1, 90, 50, 1)], [{ item_id: 1, x: 3, y: 3, r: 0 }], { text: 'x' });
  ok(tight.warnings.length >= 1, 'Repères : marges trop étroites signalées');
}

/* Coûts (même formule que le serveur) */
{
  const P = base({ duplex: 1, paper_cost_per_sheet: 1.2, print_cost_per_side: 0.8, ink_cost_per_side: 0.5, setup_cost: 20, labor_cost: 30, finishing_cost_per_item: 0.05, waste_percent: 10, margin_percent: 40, sale_price: null });
  const it = item(1, 90, 50, 1000, { bleed_mm: 2 });
  const r = I.plan(P, [it]), st = I.stats(P, [it], r.sheets), c = I.costs(P, st);
  const sheets = st.sheets_net + Math.ceil(st.sheets_net * 0.1);
  eq(st.sheets_total, sheets, 'Coûts : feuilles + 10 % de gâche');
  eq(c.total, Math.round((sheets * 1.2 + sheets * 2 * 1.3 + 1000 * 0.05 + 50) * 100) / 100, 'Coûts : total');
  eq(c.suggested, Math.round(c.total / 0.6 * 100) / 100, 'Coûts : prix conseillé pour 40 % de marge');
  eq(c.margin, 40, 'Coûts : marge 40 %');
}

/* Compléments autour de poses verrouillées */
{
  const P = base(), it = item(1, 90, 50, 60, { bleed_mm: 2 });
  const fixed = [{ runs: 1, positions: [{ item_id: 1, x: 100, y: 200, r: 0, locked: true }] }];
  const r = I.plan(P, [it], fixed);
  ok(r.sheets[0].positions.some(p => p.x === 100 && p.y === 200 && p.locked), 'Verrou : pose verrouillée conservée');
  ok(covered([it], r.sheets), 'Verrou : quantité couverte');
  checkSheets(P, [it], r.sheets, 'Verrou');
}

const out = { passed, failed: failures.length, failures: failures.slice(0, 20) };
console.log(JSON.stringify(out));
process.exit(failures.length ? 1 : 0);
