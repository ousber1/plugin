/*
 * BERRADI WALL ART — live photo preview on personalised product pages.
 * The customer's photo (read locally, or the private thumbnail after a reload) and text are drawn on a mock-up of
 * the object, in the browser. Nothing is sent anywhere by this script.
 */
(function () {
    'use strict';

    const box = document.querySelector('[data-mockup]');
    if (!box) return;
    const stage = box.querySelector('[data-mockup-stage]');
    const perso = document.querySelector('[data-perso]');
    const shapeName = box.getAttribute('data-mockup');
    const photoHere = box.getAttribute('data-photo-here') || '';
    const yourText = box.getAttribute('data-your-text') || '';
    let uid = 0;
    let photoUrl = '';
    // v2.2 gift designer: photo zoom / position / rotation, text colour / size / position
    const design = { zoom: 1, x: 0, y: 0, rot: 0, color: null, size: 'm', pos: 'bottom' };
    const designInput = document.querySelector('[data-mk-design]');
    const saveDesign = function () {
        if (designInput) designInput.value = JSON.stringify(design);
    };

    const esc = function (s) {
        return String(s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; });
    };
    const heading = document.querySelector('h1');
    const serif = esc((heading ? getComputedStyle(heading).fontFamily : '') || 'Georgia, serif');

    // ---------------------------------------------------------------- shapes (viewBox 400 × 300)
    const HEART = 'M200 268 C 118 212, 92 160, 118 118 C 142 82, 188 90, 200 124 C 212 90, 258 82, 282 118 C 308 160, 282 212, 200 268 Z';
    const wood = '<linearGradient id="@wood" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#e2c493"/><stop offset="1" stop-color="#c0945c"/></linearGradient>';
    const grain = function (x, y, w, h) {
        let g = '';
        for (let i = 1; i < 7; i++) {
            const yy = y + (h / 7) * i;
            g += '<path d="M' + x + ' ' + yy + ' C ' + (x + w * 0.3) + ' ' + (yy - 6) + ', ' + (x + w * 0.6) + ' ' + (yy + 6) + ', ' + (x + w) + ' ' + (yy - 2) + '" stroke="rgba(110,70,30,.16)" stroke-width="1.4" fill="none"/>';
        }
        return g;
    };
    const gloss = '<linearGradient id="@gloss" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#fff" stop-opacity=".45"/><stop offset=".45" stop-color="#fff" stop-opacity="0"/></linearGradient>';
    const onPhoto = { fill: '#fff', stroke: 'rgba(0,0,0,.55)' };

    // a hanging bathrobe (front), centred on cx, top at y
    const robeSvg = function (cx, y, k, color) {
        const dark = 'rgba(0,0,0,.10)';
        const darker = 'rgba(0,0,0,.2)';
        return '<g transform="translate(' + (cx - 200 * k) + ' ' + (y - 40 * k) + ') scale(' + k + ')">' +
            '<path d="M178 24 a 22 22 0 0 1 44 0" fill="none" stroke="#8f949b" stroke-width="3"/><path d="M146 52 L200 34 L254 52" fill="none" stroke="#a9824f" stroke-width="5"/>' +
            '<path d="M150 54 L130 64 L100 186 L128 198 L146 120 Z M250 54 L270 64 L300 186 L272 198 L254 120 Z" fill="' + color + '"/><path d="M150 54 L130 64 L100 186 L128 198 L146 120 Z M250 54 L270 64 L300 186 L272 198 L254 120 Z" fill="' + dark + '"/>' +
            '<path d="M150 52 L250 52 L272 282 L128 282 Z" fill="' + color + '" stroke="rgba(0,0,0,.08)"/>' +
            '<path d="M181 50 L219 50 L200 104 Z" fill="' + darker + '"/><path d="M232 48 L218 48 L196 150 L184 140 Z" fill="' + dark + '"/><path d="M168 48 L182 48 L210 186 L196 192 Z" fill="' + color + '" stroke="rgba(0,0,0,.14)"/>' +
            '<path d="M210 186 L216 282" stroke="' + darker + '" stroke-width="1.5"/><path d="M138 186 L262 186 L263 198 L137 198 Z" fill="' + dark + '"/><ellipse cx="212" cy="192" rx="8" ry="7" fill="' + darker + '"/>' +
            '<path d="M207 196 L215 196 L210 250 L203 248 Z M214 196 L221 196 L232 244 L225 246 Z" fill="' + dark + '"/>' +
            '<rect x="152" y="212" width="36" height="34" rx="3" fill="none" stroke="' + darker + '"/><rect x="214" y="212" width="36" height="34" rx="3" fill="none" stroke="' + darker + '"/></g>';
    };

    const SHAPES = {
        mug: function () {
            return {
                defs: '<linearGradient id="@shade" x1="0" x2="1"><stop offset="0" stop-color="#000" stop-opacity=".18"/><stop offset=".35" stop-color="#000" stop-opacity="0"/><stop offset=".7" stop-color="#fff" stop-opacity=".12"/><stop offset="1" stop-color="#000" stop-opacity=".22"/></linearGradient>',
                bg: '<ellipse cx="200" cy="268" rx="110" ry="12" fill="rgba(0,0,0,.08)"/><path d="M285 100 C 350 100, 350 215, 285 215" stroke="#e4e4e4" stroke-width="22" fill="none"/><rect x="110" y="58" width="180" height="205" rx="12" fill="#f7f7f5"/>',
                areas: [{ clip: '<rect x="128" y="82" width="144" height="122" rx="4"/>', box: [128, 82, 144, 122] }],
                over: '<rect x="110" y="58" width="180" height="205" rx="12" fill="url(#@shade)"/><ellipse cx="200" cy="60" rx="90" ry="9" fill="#e9e9e6"/>',
                text: [{ x: 200, y: 230, size: 17, max: 150 }, { x: 200, y: 250, size: 11, max: 150 }],
            };
        },
        bottle: function () {
            return {
                defs: '<linearGradient id="@shade" x1="0" x2="1"><stop offset="0" stop-color="#000" stop-opacity=".25"/><stop offset=".4" stop-color="#fff" stop-opacity=".25"/><stop offset="1" stop-color="#000" stop-opacity=".3"/></linearGradient>',
                bg: '<rect x="176" y="22" width="48" height="44" rx="9" fill="#2d2d2d"/><rect x="160" y="60" width="80" height="222" rx="26" fill="#d9dde1"/>',
                areas: [{ clip: '<rect x="166" y="112" width="68" height="90" rx="4"/>', box: [166, 112, 68, 90] }],
                over: '<rect x="160" y="60" width="80" height="222" rx="26" fill="url(#@shade)"/>',
                text: [{ x: 200, y: 228, size: 13, max: 70 }, { x: 200, y: 245, size: 9, max: 70 }],
            };
        },
        tshirt: function () {
            const tee = 'M140 38 L176 26 Q200 48 224 26 L260 38 L314 84 L284 116 L264 100 L264 284 L136 284 L136 100 L116 116 L86 84 Z';
            return {
                bg: '<path d="' + tee + '" fill="#fbfbfa" stroke="#dedbd5" stroke-width="2"/>',
                areas: [{ clip: '<rect x="158" y="84" width="84" height="100" rx="3"/>', box: [158, 84, 84, 100] }],
                over: '',
                text: [{ x: 200, y: 208, size: 15, max: 110 }, { x: 200, y: 226, size: 10, max: 110 }],
            };
        },
        cushion: function () {
            const p = 'M86 48 Q200 30 314 48 Q332 150 314 252 Q200 270 86 252 Q68 150 86 48 Z';
            return {
                defs: '<radialGradient id="@shade" cx=".5" cy=".5" r=".6"><stop offset=".6" stop-color="#000" stop-opacity="0"/><stop offset="1" stop-color="#000" stop-opacity=".28"/></radialGradient>',
                bg: '<path d="' + p + '" fill="#f3efe8"/>',
                areas: [{ clip: '<path d="' + p + '"/>', box: [70, 32, 260, 236] }],
                over: '<path d="' + p + '" fill="url(#@shade)"/>',
                text: [Object.assign({ x: 200, y: 222, size: 20, max: 200 }, onPhoto), Object.assign({ x: 200, y: 242, size: 12, max: 200 }, onPhoto)],
            };
        },
        puzzle: function () {
            let lines = '';
            const x0 = 60, y0 = 40, w = 280, h = 210, cols = 6, rows = 4;
            for (let c = 1; c < cols; c++) {
                const x = x0 + (w / cols) * c;
                let d = 'M' + x + ' ' + y0;
                for (let r = 0; r < rows; r++) {
                    const top = y0 + (h / rows) * r, mid = top + h / rows / 2, sweep = (r + c) % 2;
                    d += ' V' + (mid - 7) + ' a7 7 0 0 ' + sweep + ' 0 14 V' + (top + h / rows);
                }
                lines += '<path d="' + d + '"/>';
            }
            for (let r = 1; r < rows; r++) {
                const y = y0 + (h / rows) * r;
                let d = 'M' + x0 + ' ' + y;
                for (let c = 0; c < cols; c++) {
                    const left = x0 + (w / cols) * c, mid = left + w / cols / 2, sweep = (r + c) % 2;
                    d += ' H' + (mid - 7) + ' a7 7 0 0 ' + sweep + ' 14 0 H' + (left + w / cols);
                }
                lines += '<path d="' + d + '"/>';
            }
            return {
                bg: '<rect x="64" y="46" width="280" height="210" fill="rgba(0,0,0,.1)"/>',
                areas: [{ clip: '<rect x="60" y="40" width="280" height="210"/>', box: [60, 40, 280, 210] }],
                over: '<g stroke="rgba(255,255,255,.7)" stroke-width="1.6" fill="none">' + lines + '</g><g stroke="rgba(0,0,0,.18)" stroke-width=".8" fill="none" transform="translate(1 1)">' + lines + '</g>',
                text: [],
            };
        },
        notebook: function () {
            return {
                bg: '<rect x="124" y="30" width="170" height="244" rx="6" fill="rgba(0,0,0,.08)"/><rect x="118" y="24" width="170" height="244" rx="6" fill="#ebe5d9"/><rect x="118" y="24" width="14" height="244" rx="4" fill="#cfc5b2"/>',
                areas: [{ clip: '<rect x="150" y="54" width="108" height="128" rx="3"/>', box: [150, 54, 108, 128] }],
                over: '<rect x="262" y="24" width="8" height="244" fill="#232323"/>',
                text: [{ x: 204, y: 214, size: 18, max: 120 }, { x: 204, y: 234, size: 11, max: 120 }],
            };
        },
        keychain: function (v) {
            const shape = v.heart ? '<path d="' + HEART + '"/>' : v.round ? '<circle cx="200" cy="176" r="92"/>' : '<rect x="132" y="82" width="136" height="186" rx="16"/>';
            const top = v.heart ? 110 : 84;
            return {
                defs: gloss,
                bg: '<circle cx="200" cy="34" r="17" fill="none" stroke="#b9b9b9" stroke-width="5"/><path d="M200 51 V' + (top + 6) + '" stroke="#a9a9a9" stroke-width="4"/>',
                areas: [{ clip: shape, box: v.heart ? [100, 82, 200, 190] : v.round ? [108, 84, 184, 184] : [132, 82, 136, 186] }],
                over: '<g fill="url(#@gloss)" stroke="rgba(255,255,255,.85)" stroke-width="3">' + shape + '</g><circle cx="200" cy="' + (top + 8) + '" r="5" fill="#fff" stroke="#bbb"/>',
                text: [Object.assign({ x: 200, y: v.heart ? 222 : 246, size: 16, max: 120 }, onPhoto)],
            };
        },
        phone: function (v) {
            return {
                defs: gloss,
                bg: '<rect x="128" y="16" width="144" height="272" rx="26" fill="#1f1f1f"/>',
                areas: [{ clip: '<rect x="133" y="21" width="134" height="262" rx="22"/>', box: [133, 21, 134, 262] }],
                over: '<rect x="146" y="34" width="50" height="56" rx="13" fill="rgba(25,25,25,.9)"/><circle cx="160" cy="49" r="8" fill="#0d0d0d" stroke="#555"/><circle cx="160" cy="75" r="8" fill="#0d0d0d" stroke="#555"/><circle cx="182" cy="62" r="4" fill="#ddd"/>' + (v.glossy ? '<rect x="133" y="21" width="134" height="262" rx="22" fill="url(#@gloss)"/>' : ''),
                text: [Object.assign({ x: 200, y: 252, size: 17, max: 120 }, onPhoto), Object.assign({ x: 200, y: 270, size: 10, max: 120 }, onPhoto)],
            };
        },
        mousepad: function (v) {
            const s = v.round ? '<circle cx="200" cy="150" r="112"/>' : v.wide ? '<rect x="8" y="92" width="384" height="144" rx="12"/>' : '<rect x="42" y="50" width="316" height="206" rx="16"/>';
            const b = v.round ? [88, 38, 224, 224] : v.wide ? [8, 92, 384, 144] : [42, 50, 316, 206];
            return {
                bg: '<g transform="translate(4 6)" fill="rgba(0,0,0,.14)">' + s + '</g>',
                areas: [{ clip: s, box: b }],
                over: '<g fill="none" stroke="#2a2a2a" stroke-width="3">' + s + '</g>',
                text: [Object.assign({ x: 200, y: b[1] + b[3] - 18, size: 17, max: b[2] - 40 }, onPhoto)],
            };
        },
        magnets: function () {
            const tiles = [[44, 78, 104, -6], [152, 62, 104, 3], [262, 82, 98, -3]];
            return {
                bg: '<rect x="0" y="0" width="400" height="300" fill="#e7ebee"/><rect x="0" y="0" width="400" height="300" fill="url(#@gloss)" opacity=".5"/>',
                defs: gloss,
                areas: tiles.map(function (t) {
                    return { clip: '<rect x="' + t[0] + '" y="' + t[1] + '" width="' + t[2] + '" height="' + t[2] + '" rx="4"/>', box: [t[0], t[1], t[2], t[2]], transform: 'rotate(' + t[3] + ' ' + (t[0] + t[2] / 2) + ' ' + (t[1] + t[2] / 2) + ')', frame: true };
                }),
                over: '',
                text: [],
            };
        },
        globe: function () {
            return {
                defs: '<radialGradient id="@glass" cx=".35" cy=".3" r=".75"><stop offset="0" stop-color="#fff" stop-opacity=".55"/><stop offset=".35" stop-color="#fff" stop-opacity="0"/><stop offset="1" stop-color="#8fb3c9" stop-opacity=".35"/></radialGradient>',
                bg: '<path d="M126 226 L274 226 L258 284 L142 284 Z" fill="#2b2b2b"/>',
                areas: [{ clip: '<circle cx="200" cy="132" r="100"/>', box: [100, 32, 200, 200] }],
                over: '<circle cx="200" cy="132" r="100" fill="url(#@glass)" stroke="rgba(255,255,255,.7)" stroke-width="2"/><g fill="#fff" opacity=".9"><circle cx="150" cy="90" r="2.5"/><circle cx="240" cy="70" r="2"/><circle cx="262" cy="150" r="2.5"/><circle cx="170" cy="170" r="1.8"/><circle cx="215" cy="110" r="1.6"/><circle cx="135" cy="140" r="2"/></g>',
                text: [{ x: 200, y: 262, size: 13, max: 120, fill: '#c6a66b' }],
            };
        },
        lamp: function (v) {
            const s = v.heart ? '<path d="' + HEART.replace(/268/g, '236').replace(/124/g, '92').replace(/118/g, '86') + '"/>' : '<circle cx="200" cy="128" r="102"/>';
            return {
                defs: '<filter id="@engrave"><feColorMatrix type="matrix" values=".34 .34 .34 0 .18  .26 .26 .26 0 .1  .1 .1 .1 0 0  0 0 0 .92 0"/></filter><radialGradient id="@glow" cx=".5" cy=".9" r=".7"><stop offset="0" stop-color="#ffcf7a" stop-opacity=".45"/><stop offset="1" stop-color="#ffcf7a" stop-opacity="0"/></radialGradient>',
                bg: '<rect x="0" y="0" width="400" height="300" fill="#17171b"/><rect x="0" y="0" width="400" height="300" fill="url(#@glow)"/>',
                areas: [{ clip: s, box: v.heart ? [100, 50, 200, 190] : [98, 26, 204, 204], filter: 'engrave' }],
                over: '<g fill="none" stroke="rgba(255,214,150,.75)" stroke-width="2">' + s + '</g><rect x="126" y="238" width="148" height="34" rx="6" fill="#3b2a1c"/><rect x="126" y="238" width="148" height="6" fill="#4d3825"/>',
                text: [{ x: 200, y: v.heart ? 205 : 208, size: 16, max: 150, fill: '#ffe2b0', stroke: 'rgba(0,0,0,.45)' }],
            };
        },
        block: function () {
            return {
                defs: gloss,
                bg: '<rect x="98" y="46" width="214" height="204" rx="4" fill="rgba(170,200,215,.55)"/><ellipse cx="205" cy="262" rx="120" ry="8" fill="rgba(0,0,0,.1)"/>',
                areas: [{ clip: '<rect x="86" y="34" width="214" height="204" rx="4"/>', box: [86, 34, 214, 204] }],
                over: '<rect x="86" y="34" width="214" height="204" rx="4" fill="url(#@gloss)" stroke="rgba(255,255,255,.9)" stroke-width="3"/>',
                text: [Object.assign({ x: 193, y: 214, size: 17, max: 180 }, onPhoto)],
            };
        },
        music: function () {
            return {
                defs: gloss,
                bg: '<rect x="122" y="14" width="156" height="274" rx="6" fill="rgba(255,255,255,.55)" stroke="#d8d8d8"/>',
                areas: [{ clip: '<rect x="136" y="28" width="128" height="128" rx="3"/>', box: [136, 28, 128, 128] }],
                over: '<rect x="136" y="214" width="128" height="3" rx="1.5" fill="#ccc"/><rect x="136" y="214" width="52" height="3" rx="1.5" fill="#171717"/><g fill="#171717"><path d="M193 236 l14 9 -14 9 z"/><path d="M168 238 v14 l-10 -7 z M158 238 v14"/><path d="M232 238 v14 l10 -7 z M242 238 v14"/></g><g fill="#171717">' +
                    [0, 1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12].map(function (i) { const h = [6, 12, 9, 15, 7, 13, 10, 16, 8, 12, 6, 14, 9][i]; return '<rect x="' + (162 + i * 6) + '" y="' + (276 - h) + '" width="3.4" height="' + h + '" rx="1.5"/>'; }).join('') + '</g><rect x="122" y="14" width="156" height="274" rx="6" fill="url(#@gloss)"/>',
                text: [{ x: 200, y: 182, size: 14, max: 124, weight: '700', serif: false }, { x: 200, y: 200, size: 10, max: 124, serif: false, fill: '#666' }],
            };
        },
        wood: function () {
            return {
                defs: wood,
                bg: '<rect x="72" y="66" width="262" height="178" rx="14" fill="rgba(0,0,0,.12)"/><rect x="66" y="58" width="262" height="178" rx="14" fill="url(#@wood)"/>' + grain(66, 58, 262, 178),
                areas: [],
                over: '',
                text: [{ x: 197, y: 150, size: 34, max: 230, fill: '#6a4322' }, { x: 197, y: 186, size: 15, max: 230, fill: '#7a5230' }],
            };
        },
        cutname: function () {
            return {
                defs: wood + '<filter id="@shadow"><feDropShadow dx="3" dy="4" stdDeviation="2" flood-opacity=".3"/></filter>',
                bg: '<rect x="0" y="0" width="400" height="300" fill="#efe9df"/>',
                areas: [],
                over: '',
                text: [{ x: 200, y: 168, size: 64, max: 360, fill: 'url(#@wood)', filter: 'shadow', script: true }, { x: 200, y: 222, size: 16, max: 300, fill: '#8a6a45' }],
            };
        },
        neon: function (v) {
            return {
                defs: '<filter id="@glow" x="-20%" y="-50%" width="140%" height="200%"><feGaussianBlur stdDeviation="4" result="b"/><feMerge><feMergeNode in="b"/><feMergeNode in="b"/><feMergeNode in="SourceGraphic"/></feMerge></filter>',
                bg: '<rect x="0" y="0" width="400" height="300" fill="#151517"/><g stroke="rgba(255,255,255,.04)">' + [50, 100, 150, 200, 250].map(function (y) { return '<path d="M0 ' + y + ' H400"/>'; }).join('') + '</g><rect x="30" y="80" width="340" height="130" rx="12" fill="rgba(255,255,255,.03)" stroke="rgba(255,255,255,.08)"/>',
                areas: [],
                over: '',
                text: [{ x: 200, y: 160, size: 54, max: 320, fill: '#fff', stroke: v.color, strokeWidth: 2.5, filter: 'glow', script: true }],
                tint: v.color,
            };
        },
        box: function () {
            return {
                defs: gloss,
                bg: '<ellipse cx="200" cy="276" rx="150" ry="10" fill="rgba(0,0,0,.1)"/><rect x="78" y="128" width="244" height="146" fill="#1a1a1a"/><rect x="70" y="102" width="260" height="34" rx="3" fill="#262626"/><rect x="188" y="102" width="24" height="172" fill="#c6a66b"/><path d="M200 102 C 170 70, 150 86, 196 102 M200 102 C 230 70, 250 86, 204 102" stroke="#c6a66b" stroke-width="7" fill="none"/>',
                areas: [{ clip: '<rect x="232" y="56" width="96" height="120" rx="2"/>', box: [232, 56, 96, 120], transform: 'rotate(8 280 116)', frame: true }],
                over: '',
                text: [{ x: 140, y: 205, size: 17, max: 100, fill: '#c6a66b' }],
            };
        },
        poster: function () {
            return {
                bg: '<rect x="0" y="0" width="400" height="300" fill="#ece6dc"/><rect x="0" y="262" width="400" height="38" fill="#d9cfbf"/><rect x="128" y="34" width="152" height="204" fill="rgba(0,0,0,.12)"/><rect x="122" y="28" width="152" height="204" fill="#1b1b1b"/><rect x="130" y="36" width="136" height="188" fill="#fbfaf7"/>',
                areas: [{ clip: '<rect x="142" y="48" width="112" height="132"/>', box: [142, 48, 112, 132] }],
                over: '',
                text: [{ x: 198, y: 200, size: 13, max: 112, fill: '#1b1b1b' }, { x: 198, y: 214, size: 8, max: 112, fill: '#555' }],
            };
        },
        // v3.4 embroidered bathrobes & towels: the name is "embroidered" in the thread colour chosen in the form
        robe: function (v) {
            return {
                defs: '',
                bg: '<rect x="0" y="0" width="400" height="300" fill="#f1ebe2"/><rect x="0" y="270" width="400" height="30" fill="#e2d6c4"/>' + robeSvg(200, 34, 1, v.cloth),
                areas: [],
                over: '',
                text: [{ x: 236, y: 132, size: 17, max: 62, fill: v.thread, script: true, stroke: 'rgba(0,0,0,.18)', strokeWidth: 0.5 }],
            };
        },
        robe2: function (v) {
            return {
                defs: '',
                bg: '<rect x="0" y="0" width="400" height="300" fill="#f1ebe2"/><rect x="0" y="270" width="400" height="30" fill="#e2d6c4"/><rect x="20" y="32" width="360" height="3" fill="#9a9ea5"/>' + robeSvg(115, 44, 0.78, v.cloth) + robeSvg(285, 44, 0.78, v.cloth) +
                    '<path d="M200 150 c -6 -9 -18 -3 -10 6 l10 9 l10 -9 c 8 -9 -4 -15 -10 -6 z" fill="' + v.thread + '"/>',
                areas: [],
                over: '',
                text: [{ x: 143, y: 129, size: 14, max: 50, fill: v.thread, script: true }, { x: 313, y: 129, size: 14, max: 50, fill: v.thread, script: true }],
            };
        },
        towel: function (v) {
            const t = function (x, y, w, h, c) {
                return '<rect x="' + x + '" y="' + y + '" width="' + w + '" height="' + h + '" rx="9" fill="' + c + '" stroke="rgba(0,0,0,.08)"/><rect x="' + x + '" y="' + (y + h * 0.62) + '" width="' + w + '" height="' + (h * 0.15) + '" fill="rgba(0,0,0,.08)"/>';
            };
            return {
                defs: '',
                bg: '<rect x="0" y="0" width="400" height="300" fill="#e9eeea"/><rect x="70" y="246" width="260" height="10" rx="3" fill="#b08d62"/>' + t(80, 196, 240, 50, v.cloth) + t(98, 150, 204, 46, v.cloth) + t(118, 104, 164, 46, v.cloth),
                areas: [],
                over: '',
                text: [{ x: 200, y: 131, size: 20, max: 140, fill: v.thread, script: true }],
            };
        },
        lamp_heart: function (v) {
            return SHAPES.lamp(Object.assign({}, v, { heart: true }));
        },
        canvas: function () {
            return {
                bg: '<rect x="0" y="0" width="400" height="300" fill="#ece6dc"/><rect x="0" y="262" width="400" height="38" fill="#d9cfbf"/><rect x="110" y="34" width="190" height="210" fill="rgba(0,0,0,.14)"/><rect x="296" y="30" width="8" height="208" fill="#9b9488"/>',
                areas: [{ clip: '<rect x="104" y="26" width="192" height="212"/>', box: [104, 26, 192, 212] }],
                over: '',
                text: [Object.assign({ x: 200, y: 206, size: 19, max: 170 }, onPhoto), Object.assign({ x: 200, y: 224, size: 10, max: 170 }, onPhoto)],
            };
        },
    };

    // ---------------------------------------------------------------- reading the form
    const NEON = { rose: '#ff4fa3', pink: '#ff4fa3', bleu: '#4fc3ff', blue: '#4fc3ff', blanc: '#fff4e0', white: '#fff4e0', vert: '#4dff88', green: '#4dff88', rouge: '#ff4040', red: '#ff4040', jaune: '#ffe34d', yellow: '#ffe34d', violet: '#b06bff', purple: '#b06bff', orange: '#ff9d3d' };
    const THREAD = { or: '#c9a14a', argent: '#aab1ba', blanc: '#ffffff', noir: '#1e1e22', marine: '#233257', rose: '#e07a9a', bordeaux: '#7b1e34' };
    const CLOTH = { blanc: '#f6f3ee', gris: '#c9cbd0', beige: '#dccbb0', sauge: '#b5c4ae', marine: '#2e3b5b', 'bleu ciel': '#a9cfea', rose: '#f2c1cc', 'rose poudré': '#ebc3c3', champagne: '#e9d5b0' };
    const variant = function () {
        const parts = [];
        document.querySelectorAll('[data-product-form] input[type=radio]:checked').forEach(function (r) { parts.push((r.getAttribute('data-name') || '') + ' ' + r.value); });
        const t = parts.join(' ').toLowerCase();
        let color = '#ff4fa3';
        const sel = document.querySelector('[data-mockup-color] select');
        if (sel && sel.value) {
            const v = sel.value.toLowerCase();
            Object.keys(NEON).forEach(function (k) { if (v.indexOf(k) !== -1) color = NEON[k]; });
        }
        // v3.4 embroidery thread (select "color") and fabric colour (variant radios / "towel_color" select)
        let thread = '#c9a14a';
        if (sel && sel.value) {
            const first = sel.value.toLowerCase().split(/[\s(]/)[0];
            if (THREAD[first]) thread = THREAD[first];
        }
        let cloth = '#f6f3ee';
        const towelSel = document.querySelector('[data-perso-field] select[name$="[towel_color]"]');
        const clothText = (t + ' ' + (towelSel ? towelSel.value.toLowerCase() : ''));
        Object.keys(CLOTH).forEach(function (k) { if (clothText.indexOf(k) !== -1) cloth = CLOTH[k]; });
        return { heart: /c(œ|oe)ur|heart|قلب/.test(t), round: /\brond|round|دائر/.test(t), wide: /xxl/.test(t), glossy: /brillant|gloss|rigide/.test(t), color: color, thread: thread, cloth: cloth };
    };
    const line = function (n) {
        const field = document.querySelector('[data-mockup-line="' + n + '"]');
        if (!field) return null;
        const el = field.querySelector('input, textarea');
        let v = el ? el.value.trim() : '';
        if (el && el.type === 'date' && /^\d{4}-\d{2}-\d{2}$/.test(v)) v = v.slice(8, 10) + '.' + v.slice(5, 7) + '.' + v.slice(0, 4);
        return v.split('\n')[0];
    };
    const fontChoice = function () {
        const f = document.querySelector('.font-select');
        return f && f.value ? f.value : '';
    };

    // ---------------------------------------------------------------- drawing
    const draw = function () {
        const make = SHAPES[shapeName];
        if (!make) return;
        const v = variant();
        const s = make(v);
        const id = 'mk' + (++uid);
        const ref = function (str) { return (str || '').replace(/@/g, id + '-'); };
        let defs = ref(s.defs);
        let body = ref(s.bg);
        s.areas.forEach(function (a, i) {
            defs += '<clipPath id="' + id + '-c' + i + '">' + a.clip + '</clipPath>';
            const b = a.box;
            let inner;
            if (photoUrl) {
                const cx = b[0] + b[2] / 2, cy = b[1] + b[3] / 2;
                const tr = 'translate(' + (cx + design.x * b[2] / 2 * design.zoom) + ' ' + (cy + design.y * b[3] / 2 * design.zoom) + ') rotate(' + design.rot + ') scale(' + design.zoom + ') translate(' + (-cx) + ' ' + (-cy) + ')';
                inner = '<image href="' + esc(photoUrl) + '" x="' + b[0] + '" y="' + b[1] + '" width="' + b[2] + '" height="' + b[3] + '" preserveAspectRatio="xMidYMid slice" transform="' + tr + '"' + (a.filter ? ' filter="url(#' + id + '-' + a.filter + ')"' : '') + '/>';
            } else {
                inner = '<rect x="' + b[0] + '" y="' + b[1] + '" width="' + b[2] + '" height="' + b[3] + '" fill="#e6dfd2"/>' +
                    (b[2] > 90 ? '<text x="' + (b[0] + b[2] / 2) + '" y="' + (b[1] + b[3] / 2 + 4) + '" text-anchor="middle" font-size="11" fill="#8b7d66">' + esc(photoHere) + '</text>' : '');
            }
            const framed = a.frame ? '<rect x="' + (b[0] - 5) + '" y="' + (b[1] - 5) + '" width="' + (b[2] + 10) + '" height="' + (b[3] + 10) + '" rx="3" fill="#fff" stroke="rgba(0,0,0,.12)"/>' : '';
            body += '<g' + (a.transform ? ' transform="' + a.transform + '"' : '') + '>' + framed + '<g clip-path="url(#' + id + '-c' + i + ')">' + inner + '</g></g>';
        });
        body += ref(s.over);
        const font = fontChoice();
        // text position chosen in the designer: moved inside the photo area (or the object)
        const area = s.areas.length ? s.areas[0].box : [60, 60, 280, 180];
        const firstY = s.text.length ? s.text[0].y : 0;
        const shiftY = design.pos === 'top' ? (area[1] + area[3] * 0.2) - firstY : (design.pos === 'middle' ? (area[1] + area[3] * 0.55) - firstY : 0);
        const sizeK = design.size === 's' ? 0.8 : (design.size === 'l' ? 1.25 : 1);
        s.text.forEach(function (t, i) {
            let value = line(i + 1);
            if (value === null) return;
            let opacity = 1;
            if (value === '') {
                if (i > 0) return;
                value = yourText;
                opacity = 0.5;
            }
            const family = t.script && font ? esc(font) + ', ' + serif : (t.serif === false ? 'inherit' : serif);
            body += '<text data-max="' + t.max + '" x="' + t.x + '" y="' + (t.y + shiftY) + '" text-anchor="middle" font-family="' + family + '" font-size="' + Math.round(t.size * sizeK) + '"' +
                (t.weight ? ' font-weight="' + t.weight + '"' : ' font-weight="600"') +
                ' fill="' + (design.color ? design.color : ref(t.fill || '#171717')) + '"' + (t.stroke ? ' stroke="' + t.stroke + '" stroke-width="' + (t.strokeWidth || 0.6) + '" paint-order="stroke"' : '') +
                (t.filter ? ' filter="url(#' + id + '-' + t.filter + ')"' : '') + ' opacity="' + opacity + '">' + esc(value) + '</text>';
        });
        stage.innerHTML = '<svg viewBox="0 0 400 300" xmlns="http://www.w3.org/2000/svg" aria-hidden="true"><defs>' + defs + '</defs>' + body + '</svg>';
        // shrink long text to its space
        stage.querySelectorAll('text[data-max]').forEach(function (t) {
            const max = parseFloat(t.getAttribute('data-max'));
            let size = parseFloat(t.getAttribute('font-size'));
            try {
                while (size > 7 && t.getComputedTextLength() > max) {
                    size -= 1;
                    t.setAttribute('font-size', String(size));
                }
            } catch (e) { /* not rendered yet */ }
        });
    };

    // ---------------------------------------------------------------- photo: local file first (instant, full quality), private thumbnail after a reload
    const firstPhoto = perso ? perso.querySelector('[data-photo-box]') : null;
    if (firstPhoto) {
        const input = firstPhoto.querySelector('[data-photo-input]');
        const thumb = firstPhoto.querySelector('[data-photo-thumb]');
        if (thumb && thumb.getAttribute('src')) photoUrl = thumb.getAttribute('src');
        input.addEventListener('change', function () {
            const file = input.files && input.files[0];
            if (!file) return;
            if (/^image\/(jpeg|png|webp|gif)$/.test(file.type)) {
                if (photoUrl.indexOf('blob:') === 0) URL.revokeObjectURL(photoUrl);
                photoUrl = URL.createObjectURL(file);
                draw();
            }
        });
        // formats the browser cannot show (HEIC): use the converted thumbnail once uploaded
        if (thumb) {
            new MutationObserver(function () {
                const src = thumb.getAttribute('src') || '';
                if (src && photoUrl.indexOf('blob:') !== 0) { photoUrl = src; draw(); }
            }).observe(thumb, { attributes: true, attributeFilter: ['src'] });
        }
    }
    let timer = 0;
    const later = function () { clearTimeout(timer); timer = setTimeout(draw, 60); };
    document.addEventListener('input', function (e) { if (e.target.closest('[data-perso-field]')) later(); });
    document.addEventListener('change', function (e) { if (e.target.closest('[data-perso-field], [data-product-form]')) later(); });
    const tools = document.querySelector('[data-mk-tools]');
    if (tools) {
        const zoom = tools.querySelector('[data-mk-zoom]');
        if (zoom) zoom.addEventListener('input', function () { design.zoom = parseInt(zoom.value, 10) / 100; saveDesign(); draw(); });
        tools.addEventListener('click', function (e) {
            const b = e.target.closest('button');
            if (!b) return;
            if (b.hasAttribute('data-mk-rotate')) design.rot = (design.rot + 90) % 360;
            if (b.hasAttribute('data-mk-reset')) { design.zoom = 1; design.x = 0; design.y = 0; design.rot = 0; if (zoom) zoom.value = '100'; }
            if (b.hasAttribute('data-mk-color')) design.color = b.getAttribute('data-mk-color') || null;
            if (b.hasAttribute('data-mk-size')) design.size = b.getAttribute('data-mk-size');
            if (b.hasAttribute('data-mk-pos')) design.pos = b.getAttribute('data-mk-pos');
            ['data-mk-color', 'data-mk-size', 'data-mk-pos'].forEach(function (attr) {
                const key = attr === 'data-mk-color' ? 'color' : (attr === 'data-mk-size' ? 'size' : 'pos');
                tools.querySelectorAll('[' + attr + ']').forEach(function (x) { x.classList.toggle('active', (x.getAttribute(attr) || null) === design[key]); });
            });
            saveDesign();
            draw();
        });
        // move the photo by dragging it on the preview
        let dragging = null;
        stage.addEventListener('pointerdown', function (e) {
            if (!photoUrl) return;
            dragging = { x: e.clientX, y: e.clientY, dx: design.x, dy: design.y, w: stage.clientWidth, h: stage.clientHeight };
            stage.setPointerCapture(e.pointerId);
            stage.classList.add('is-dragging');
        });
        stage.addEventListener('pointermove', function (e) {
            if (!dragging) return;
            design.x = Math.max(-1, Math.min(1, dragging.dx + (e.clientX - dragging.x) / dragging.w * 2.5 / design.zoom));
            design.y = Math.max(-1, Math.min(1, dragging.dy + (e.clientY - dragging.y) / dragging.h * 2.5 / design.zoom));
            later();
        });
        const stop = function () { if (dragging) { dragging = null; stage.classList.remove('is-dragging'); saveDesign(); } };
        stage.addEventListener('pointerup', stop);
        stage.addEventListener('pointercancel', stop);
    }
    if (document.fonts && document.fonts.ready) document.fonts.ready.then(draw);
    draw();
})();
