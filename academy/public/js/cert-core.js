/* Shared certificate templates and renderer (public designer + official certificate studio). */
(function () {
    'use strict';
    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
    var TYPES = [
        { v: 'success', icon: '🏅', name: { ar: 'نجاح', fr: 'Réussite', en: 'Achievement' } },
        { v: 'participation', icon: '👥', name: { ar: 'مشاركة', fr: 'Participation', en: 'Participation' } },
        { v: 'appreciation', icon: '⭐', name: { ar: 'شكر وتقدير', fr: 'Reconnaissance', en: 'Appreciation' } },
        { v: 'training', icon: '📘', name: { ar: 'تكوين', fr: 'Formation', en: 'Training' } },
        { v: 'internship', icon: '💼', name: { ar: 'تدريب', fr: 'Stage', en: 'Internship' } },
        { v: 'work', icon: '🪪', name: { ar: 'عمل', fr: 'Travail', en: 'Employment' } }
    ];
    var TEMPLATES = [
        { v: 'ornate', o: 'port', name: { ar: 'كلاسيكي مزخرف', fr: 'Classique orné', en: 'Ornate classic' }, c: '#1e2235', c2: '#b8902f' },
        { v: 'academic', o: 'port', name: { ar: 'أكاديمي', fr: 'Académique', en: 'Academic' }, c: '#3a2a9e', c2: '#f5b82e' },
        { v: 'modern', o: 'port', name: { ar: 'عصري', fr: 'Moderne', en: 'Modern' }, c: '#0f766e', c2: '#f59e0b' },
        { v: 'elegant', o: 'port', name: { ar: 'بسيط أنيق', fr: 'Élégant', en: 'Elegant' }, c: '#334155', c2: '#a88a4a' },
        { v: 'zellige', o: 'port', name: { ar: 'زليج مغربي', fr: 'Zellige', en: 'Zellige' }, c: '#0f5c4a', c2: '#c9a227' },
        { v: 'playful', o: 'port', name: { ar: 'مرح', fr: 'Ludique', en: 'Playful' }, c: '#db2777', c2: '#7c3aed' },
        { v: 'premium', o: 'land', name: { ar: 'فخم', fr: 'Prestige', en: 'Premium' }, c: '#141b34', c2: '#d4af37' },
        { v: 'pro', o: 'land', name: { ar: 'تكوين مهني', fr: 'Formation pro', en: 'Professional' }, c: '#1d4ed8', c2: '#38bdf8' },
        { v: 'institution', o: 'land', name: { ar: 'مؤسسة', fr: 'Institution', en: 'Institution' }, c: '#7a1f3d', c2: '#c9a227' },
        { v: 'event', o: 'land', name: { ar: 'مشاركة وحدث', fr: 'Événement', en: 'Event' }, c: '#ea580c', c2: '#2563eb' },
        { v: 'geometric', o: 'land', name: { ar: 'هندسي', fr: 'Géométrique', en: 'Geometric' }, c: '#111827', c2: '#10b981' },
        { v: 'formation', o: 'land', layout: 'fm', name: { ar: 'شهادة تكوين (رسمية)', fr: 'Certificat de formation', en: 'Training certificate' }, c: '#1e3a8a', c2: '#d4a017' },
        { v: 'diploma', o: 'land', layout: 'bi', name: { ar: 'دبلوم ثنائي اللغة', fr: 'Diplôme bilingue', en: 'Bilingual diploma' }, c: '#1f3f8f', c2: '#c2185b' },
        { v: 'custom_land', o: 'land', custom: true, name: { ar: 'تصميمي الخاص (أفقي)', fr: 'Mon design (paysage)', en: 'My design (landscape)' }, c: '#1e1550', c2: '#d4af37' },
        { v: 'custom_port', o: 'port', custom: true, name: { ar: 'تصميمي الخاص (عمودي)', fr: 'Mon design (portrait)', en: 'My design (portrait)' }, c: '#1e1550', c2: '#d4af37' },
        { v: 'photo', o: 'land', name: { ar: 'مع صورة', fr: 'Avec photo', en: 'With photo' }, c: '#4b37c4', c2: '#f5b82e' }
    ];
    function tplOf(v) { return TEMPLATES.filter(function (t) { return t.v === v; })[0] || TEMPLATES[0]; }
    function typeOf(v) { return TYPES.filter(function (t) { return t.v === v; })[0] || TYPES[0]; }

    /* ---- Wording per language / type / gender ---- */
    var TXT = {
        ar: {
            t1: 'شهادة', t2: { success: 'نجاح', participation: 'مشاركة', appreciation: 'شكر وتقدير', training: 'تكوين', internship: 'تدريب', work: 'عمل' },
            intro: { def: 'تُمنح هذه الشهادة إلى', work: 'نشهد بأن', internship: 'نشهد بأن' },
            prefix: { m: 'السيد', f: 'السيدة' },
            dur: '، بحجم ساعي قدره {duration}',
            body: {
                m: { success: 'تقديرًا لإتمامه بنجاح تكوين «{course}»{dur}، مع تمنياتنا له بدوام التوفيق.', participation: 'لمشاركته الفعّالة في «{course}»{dur}، المنظَّم من طرف {org}.', appreciation: 'عربون شكر وتقدير لجهوده المتميزة ومساهمته القيّمة في «{course}».', training: 'لاستفادته من تكوين «{course}»{dur} واجتيازه بنجاح.', internship: 'أنجز تدريبًا داخل {org} في مجال «{course}»{dur}، وأبان خلاله عن جدية وانضباط.', work: 'يشتغل لدى {org} بصفة «{course}». سُلّمت له هذه الشهادة بطلب منه للإدلاء بها عند الحاجة.' },
                f: { success: 'تقديرًا لإتمامها بنجاح تكوين «{course}»{dur}، مع تمنياتنا لها بدوام التوفيق.', participation: 'لمشاركتها الفعّالة في «{course}»{dur}، المنظَّم من طرف {org}.', appreciation: 'عربون شكر وتقدير لجهودها المتميزة ومساهمتها القيّمة في «{course}».', training: 'لاستفادتها من تكوين «{course}»{dur} واجتيازها بنجاح.', internship: 'أنجزت تدريبًا داخل {org} في مجال «{course}»{dur}، وأبانت خلاله عن جدية وانضباط.', work: 'تشتغل لدى {org} بصفة «{course}». سُلّمت لها هذه الشهادة بطلب منها للإدلاء بها عند الحاجة.' }
            },
            number: 'رقم الشهادة', done: 'حُرّر في {city} بتاريخ {date}', doneNoCity: 'بتاريخ {date}', sign: 'التوقيع', stamp: 'الختم'
        },
        fr: {
            t1: 'Certificat', t2: { success: 'de réussite', participation: 'de participation', appreciation: 'de reconnaissance', training: 'de formation', internship: 'de stage', work: 'de travail' },
            t1Over: { internship: 'Attestation', work: 'Attestation' },
            intro: { def: 'Ce certificat est décerné à', work: 'Nous attestons que', internship: 'Nous attestons que' },
            prefix: { m: 'Monsieur', f: 'Madame' },
            dur: ', d’une durée de {duration}',
            body: {
                m: { success: 'pour avoir suivi et réussi la formation « {course} »{dur}. Nous lui adressons nos sincères félicitations.', participation: 'pour sa participation active à « {course} »{dur}, organisé par {org}.', appreciation: 'en reconnaissance de son engagement et de sa précieuse contribution à « {course} ».', training: 'pour avoir suivi avec succès la formation « {course} »{dur}.', internship: 'a effectué un stage au sein de {org} dans le domaine « {course} »{dur}, faisant preuve de sérieux et d’assiduité.', work: 'est employé au sein de {org} en qualité de « {course} ». La présente attestation est délivrée pour servir et valoir ce que de droit.' },
                f: { success: 'pour avoir suivi et réussi la formation « {course} »{dur}. Nous lui adressons nos sincères félicitations.', participation: 'pour sa participation active à « {course} »{dur}, organisé par {org}.', appreciation: 'en reconnaissance de son engagement et de sa précieuse contribution à « {course} ».', training: 'pour avoir suivi avec succès la formation « {course} »{dur}.', internship: 'a effectué un stage au sein de {org} dans le domaine « {course} »{dur}, faisant preuve de sérieux et d’assiduité.', work: 'est employée au sein de {org} en qualité de « {course} ». La présente attestation est délivrée pour servir et valoir ce que de droit.' }
            },
            number: 'N°', done: 'Fait à {city}, le {date}', doneNoCity: 'Le {date}', sign: 'Signature', stamp: 'Cachet'
        },
        en: {
            t1: 'Certificate', t2: { success: 'of Achievement', participation: 'of Participation', appreciation: 'of Appreciation', training: 'of Training', internship: 'of Internship', work: 'of Employment' },
            intro: { def: 'This certificate is proudly presented to', work: 'This is to certify that', internship: 'This is to certify that' },
            prefix: { m: 'Mr.', f: 'Ms.' },
            dur: ' ({duration})',
            body: {
                m: { success: 'for successfully completing the “{course}” program{dur}. Congratulations on this achievement.', participation: 'for active participation in “{course}”{dur}, organized by {org}.', appreciation: 'in recognition of outstanding dedication and valuable contribution to “{course}”.', training: 'for successfully completing the “{course}” training{dur}.', internship: 'completed an internship at {org} in “{course}”{dur}, showing seriousness and commitment.', work: 'is employed at {org} as “{course}”. This certificate is issued upon request for all legal purposes.' }
            },
            number: 'No.', done: 'Issued in {city} on {date}', doneNoCity: 'Issued on {date}', sign: 'Signature', stamp: 'Stamp'
        }
    };
    TXT.en.body.f = TXT.en.body.m;

    /* ---------------- Rendering ---------------- */
    function fmtDate(v, lang) {
        if (!v) return '';
        var p = String(v).split('-');
        if (p.length !== 3) return v;
        if (lang === 'en') { var m = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'][+p[1] - 1]; return m + ' ' + (+p[2]) + ', ' + p[0]; }
        return p[2] + '/' + p[1] + '/' + p[0];
    }
    function fill(str, d, lang) {
        var t = TXT[lang];
        var dur = d.duration ? t.dur.replace('{duration}', d.duration) : '';
        return String(str || '').replace(/\{dur\}/g, dur).replace(/\{course\}/g, d.course || '…').replace(/\{org\}/g, d.org || '…')
            .replace(/\{city\}/g, d.city || '').replace(/\{date\}/g, fmtDate(d.date, lang)).replace(/\{name\}/g, d.name || '').replace(/\{code\}/g, d.code || '').replace(/\{hours\}/g, d.duration || '').replace(/\{duration\}/g, d.duration || '');
    }
    function deco(tpl) {
        var S = function (inner, vb) { return '<svg class="cert__svg" viewBox="' + (vb || '0 0 100 100') + '" preserveAspectRatio="none" aria-hidden="true">' + inner + '</svg>'; };
        switch (tpl.v) {
            case 'ornate': return '<div class="dc dc-corner dc-tl"><i></i><i></i><b></b><s></s><s></s></div><div class="dc dc-corner dc-br"><i></i><i></i><b></b><s></s><s></s></div>';
            case 'academic': return '<div class="dc dc-band"></div><div class="dc dc-band dc-band--b"></div><div class="dc dc-frame"></div>';
            case 'modern': return S('<polygon points="0,0 58,0 0,22" fill="var(--ac)"/><polygon points="0,0 34,0 0,13" fill="var(--ac2)"/><polygon points="100,100 42,100 100,78" fill="var(--ac)"/><polygon points="100,100 66,100 100,87" fill="var(--ac2)"/>');
            case 'elegant': return '<div class="dc dc-frame dc-frame--double"></div>';
            case 'zellige': return '<div class="dc dc-zellige"></div><div class="dc dc-frame dc-frame--inner"></div>';
            case 'playful': return S('<path d="M0,0 H100 V9 C80,15 65,3 45,9 C28,14 14,5 0,10 Z" fill="var(--ac)"/><path d="M0,0 H100 V5 C75,10 60,1 40,6 C25,10 12,3 0,6 Z" fill="var(--ac2)" opacity=".85"/><path d="M0,100 H100 V91 C82,86 66,96 46,91 C28,86 14,95 0,90 Z" fill="var(--ac2)"/><path d="M0,100 H100 V95 C78,91 62,99 42,94 C26,90 12,97 0,94 Z" fill="var(--ac)" opacity=".9"/><circle cx="88" cy="20" r="2.2" fill="var(--ac2)"/><circle cx="12" cy="80" r="1.6" fill="var(--ac)"/><circle cx="93" cy="74" r="1.2" fill="var(--ac)"/>');
            case 'premium': return '<div class="dc dc-frame dc-frame--gold"></div><div class="dc dc-frame dc-frame--gold2"></div>';
            case 'pro': return '<div class="dc dc-side"></div>' + S('<polygon points="100,0 100,30 82,0" fill="var(--ac2)" opacity=".9"/><polygon points="100,0 100,18 90,0" fill="var(--ac)"/>');
            case 'institution': return '<div class="dc dc-frame dc-frame--thick"></div><div class="dc dc-topbar"></div>';
            case 'event': return '<div class="dc dc-ribbon"><span></span></div>' + S('<circle cx="8" cy="12" r="1.4" fill="var(--ac)"/><circle cx="15" cy="7" r="1" fill="var(--ac2)"/><circle cx="92" cy="88" r="1.6" fill="var(--ac2)"/><circle cx="85" cy="93" r="1" fill="var(--ac)"/><rect x="4" y="88" width="10" height="1.4" fill="var(--ac2)"/><rect x="86" y="10" width="10" height="1.4" fill="var(--ac)"/>');
            case 'geometric': return S('<g fill="none" stroke="var(--ac2)" stroke-width=".25" opacity=".55"><path d="M0,20 L20,0 M0,40 L40,0 M0,60 L60,0 M40,100 L100,40 M60,100 L100,60 M80,100 L100,80"/></g><polygon points="0,0 14,0 0,14" fill="var(--ac)"/><polygon points="100,100 86,100 100,86" fill="var(--ac)"/>') + '<div class="dc dc-frame dc-frame--thin"></div>';
            case 'photo': return '<div class="dc dc-side dc-side--soft"></div>';
        }
        return '';
    }
    /* Bilingual diploma (French left, Arabic right, information table, guilloche frame). */
    var glSeq = 0;
    /* Guilloche frame as an inline SVG pattern (works in previews, print and PDF export). */
    function guilloche(c1, c2, cls) {
        var id = 'gl' + (++glSeq) + Math.random().toString(36).slice(2, 7);
        return '<svg class="' + (cls || 'bi') + '-frame" aria-hidden="true" width="100%" height="100%"><defs><pattern id="' + id + '" width="22" height="22" patternUnits="userSpaceOnUse">'
            + '<g fill="none" stroke-width=".7"><path d="M0 11 Q5.5 0 11 11 T22 11" stroke="' + c2 + '" stroke-opacity=".75"/><path d="M0 11 Q5.5 22 11 11 T22 11" stroke="' + c2 + '" stroke-opacity=".75"/>'
            + '<path d="M11 0 Q0 5.5 11 11 T11 22" stroke="' + c1 + '" stroke-opacity=".35"/><path d="M11 0 Q22 5.5 11 11 T11 22" stroke="' + c1 + '" stroke-opacity=".35"/></g>'
            + '<circle cx="11" cy="11" r=".9" fill="' + c2 + '"/></pattern></defs><rect width="100%" height="100%" fill="#fff"/><rect width="100%" height="100%" fill="url(#' + id + ')"/></svg>';
    }
    function renderBi(s, d, ds) {
        var bi = d.bi || {}, g = d.gender === 'f' ? 'f' : d.gender === 'n' ? 'n' : 'm';
        var who = { m: ['CERTIFIE QUE MONSIEUR', 'أشهد بأن السيد'], f: ['CERTIFIE QUE MADAME', 'أشهد بأن السيدة'], n: ['CERTIFIE QUE MONSIEUR/MADAME', 'أشهد بأن السيد(ة)'] }[g];
        var rows = [
            ['NUMÉRO D’IDENTIFICATION', d.idNumber, 'رقم البطاقة الوطنية', 1],
            ['DATE DE NAISSANCE', d.birth, 'تاريخ الازدياد', 1],
            ['SPÉCIALITÉ EN', d.course, 'التخصص', 0],
            ['DATE D’OBTENTION DU DIPLÔME', d.period || fmtDate(d.date, 'fr'), 'تاريخ الحصول على الدبلوم', 1]
        ].filter(function (r) { return r[1]; }).map(function (r) {
            return '<div class="bi-row"><span class="bi-lfr">' + esc(r[0]) + ' :</span><span class="bi-val"' + (r[3] ? ' dir="ltr"' : ' dir="auto"') + '>' + esc(r[1]) + '</span><span class="bi-lar" dir="rtl">' + esc(r[2]) + ' :</span></div>';
        }).join('');
        var sig = function (img, name, ar, fr, side) {
            return '<div class="bi-sig bi-sig--' + side + '"><span dir="rtl">' + esc(ar) + '</span><span>' + esc(fr) + '</span>'
                + (img ? '<img src="' + img + '" alt="">' : '<i></i>') + (name ? '<strong dir="auto">' + esc(name) + '</strong>' : '') + '</div>';
        };
        var qr = d.qr && ds.qrPos !== 'none' ? '<div class="bi-qr" style="--qr:' + Math.round((+ds.qrSize || 96) * .85) + 'px">' + d.qr + (ds.showCode !== false && d.code ? '<b>' + esc(d.code) + '</b>' : '') + '</div>' : '';
        var seal = d.stamp ? '<img class="bi-stamp" src="' + d.stamp + '" alt="">' : '<div class="bi-seal"><span>★</span></div>';
        var wm = (d.logo || ds.bg) && +ds.wm > 0 ? '<img class="bi-wm" src="' + esc(ds.bg || d.logo) + '" alt="" style="opacity:' + (+ds.wm / 100) + '">' : '';
        return '<div class="a4 cert t-diploma o-land" lang="fr" dir="ltr" style="--ac:' + esc(ds.color) + ';--ac2:' + esc(ds.color2) + ';--ink:' + esc(ds.ink || '#111827') + '">'
            + guilloche(esc(ds.color), esc(ds.color2)) + '<div class="bi-paper"></div>' + wm
            + '<div class="bi-in">'
            + '<header class="bi-head">'
            + '<div class="bi-logo">' + (ds.showLogo !== false && d.logo ? '<img src="' + d.logo + '" alt="">' : '') + '</div>'
            + '<div class="bi-titles">' + (bi.kicker ? '<div class="bi-kicker">' + esc(bi.kicker) + '</div>' : '')
            + '<svg class="bi-orn" viewBox="0 0 160 16" aria-hidden="true"><path d="M2 8 C40 -2 60 18 80 8 C100 -2 120 18 158 8" fill="none" stroke="var(--ac2)" stroke-width="1.6"/><path d="M2 11 C40 1 60 21 80 11 C100 1 120 21 158 11" fill="none" stroke="var(--ac2)" stroke-opacity=".5" stroke-width="1"/></svg>'
            + '<h1 class="bi-title">' + esc(bi.title || '') + '</h1>' + (bi.titleAr ? '<div class="bi-title-ar" dir="rtl">' + esc(bi.titleAr) + '</div>' : '') + '</div>'
            + '<div class="bi-corner">' + (ds.hdrimg ? '<img src="' + esc(ds.hdrimg) + '" alt="">' : '') + (d.number ? '<b>N°' + esc(d.number) + '</b>' : '') + '</div>'
            + '</header>'
            + (bi.intro ? '<p class="bi-intro">' + esc(bi.intro) + '</p>' : '')
            + '<div class="bi-stmts"><p>' + esc(bi.stmtFr || '') + '</p><p dir="rtl">' + esc(bi.stmtAr || '') + '</p></div>'
            + '<div class="bi-table">'
            + '<div class="bi-row bi-row--name"><span class="bi-lfr">' + esc(who[0]) + ' :</span><span class="bi-name" dir="auto">' + esc(d.name || '—') + '</span>'
            + '<span class="bi-name bi-name--ar" dir="rtl">' + esc(d.nameAr || '') + '</span><span class="bi-lar" dir="rtl">' + esc(who[1]) + ' :</span></div>'
            + rows + '</div>'
            + (bi.closing ? '<p class="bi-closing">' + esc(bi.closing) + '</p>' : '')
            + '<footer class="bi-foot">' + sig(d.s1img, d.s1name, bi.sig1Ar || '', bi.sig1Fr || '', 'start')
            + '<div class="bi-center">' + seal + qr + '</div>'
            + sig(d.s2img, d.s2name, bi.sig2Ar || '', bi.sig2Fr || '', 'end') + '</footer>'
            + '<div class="bi-notes">' + (bi.noteAr ? '<p class="bi-note-ar" dir="rtl">' + esc(bi.noteAr) + '</p>' : '') + (bi.remark ? '<p class="bi-remark">' + esc(bi.remark) + '</p>' : '') + '</div>'
            + '</div></div>';
    }

    /* «Certificat de formation»: header images, big title, attest line, dotted fields. FR or AR. */
    function renderForm(s, d, ds) {
        var lang = s.lang === 'ar' ? 'ar' : (s.lang === 'en' ? 'en' : 'fr'), rtl = lang === 'ar';
        var t = d.fm || {}, on = d.fmFields || {};
        var name = rtl ? (d.nameAr || d.name) : d.name;
        var values = { name: name, birth: d.birth, idNumber: d.idNumber, course: d.course, duration: d.duration, date: d.period || fmtDate(d.date, lang) };
        var rows = ['name', 'birth', 'idNumber', 'course', 'duration', 'date'].filter(function (k) { return k === 'name' || on[k]; }).map(function (k) {
            var ltr = k === 'idNumber' || k === 'birth' || (k === 'date' && !d.period);
            return '<div class="fm-row"><span class="fm-label">' + esc(t[k] || '') + ' :</span><span class="fm-line"><b' + (ltr ? ' dir="ltr"' : ' dir="auto"') + '>' + esc(values[k] || '') + '</b></span></div>';
        }).join('');
        var img = function (src, cls) { return src ? '<img class="' + cls + '" src="' + esc(src) + '" alt="">' : '<span class="' + cls + '"></span>'; };
        var qr = d.qr && ds.qrPos !== 'none' ? '<div class="fm-qr" style="--qr:' + Math.round((+ds.qrSize || 96) * .8) + 'px">' + d.qr + (ds.showCode !== false && d.code ? '<b dir="ltr">' + esc(d.code) + '</b>' : '') + '</div>' : '<div></div>';
        var wmSrc = ds.wmimg || ds.hdrcenter || d.logo;
        return '<div class="a4 cert t-formation o-land' + (rtl ? ' is-ar' : '') + '" lang="' + lang + '" dir="' + (rtl ? 'rtl' : 'ltr') + '" style="--ac:' + esc(ds.color) + ';--ac2:' + esc(ds.color2) + ';--ink:' + esc(ds.ink || '#111827') + '">'
            + guilloche(esc(ds.color), esc(ds.color), 'fm') + '<div class="fm-paper"></div>'
            + (wmSrc && +ds.wm > 0 ? '<img class="fm-wm" src="' + esc(wmSrc) + '" alt="" style="opacity:' + (+ds.wm / 100) + '">' : '')
            + '<div class="fm-in">'
            + '<header class="fm-head">' + img(ds.showLogo !== false ? d.logo : null, 'fm-logo') + img(ds.hdrcenter, 'fm-center') + img(ds.hdrimg, 'fm-right') + '</header>'
            + '<h1 class="fm-title">' + esc(t.title || '') + '</h1>'
            + '<div class="fm-rule"><i></i></div>'
            + (t.intro ? '<p class="fm-intro">' + esc(t.intro) + '</p>' : '')
            + (t.attest ? '<p class="fm-attest">' + esc(t.attest) + '</p>' : '')
            + '<div class="fm-rows">' + rows + '</div>'
            + (t.closing ? '<p class="fm-closing">' + esc(t.closing) + '</p>' : '')
            + '<footer class="fm-foot">' + qr
            + '<div class="fm-sign"><span>' + esc(t.sign || '') + '</span><div class="fm-sign__imgs">' + (d.s1img ? '<img src="' + d.s1img + '" alt="">' : '') + (d.stamp ? '<img class="fm-stamp" src="' + d.stamp + '" alt="">' : '') + '</div>'
            + (d.s1name ? '<strong dir="auto">' + esc(d.s1name) + '</strong>' : '') + '</div></footer>'
            + '</div></div>';
    }

    function renderCert(s, over) {
        var d = Object.assign({}, s.data, over || {}), lang = s.lang, t = TXT[lang], ds = s.design, tpl = tplOf(s.template), type = s.type;
        if (tpl.layout === 'bi') return renderBi(s, d, ds);
        if (tpl.layout === 'fm') return renderForm(s, d, ds);
        var t1 = d.title1 || (t.t1Over && t.t1Over[type]) || t.t1;
        var t2 = d.title2 || t.t2[type];
        var intro = d.intro || t.intro[type] || t.intro.def;
        var gender = d.gender === 'f' ? 'f' : 'm';
        var body = fill(d.body || t.body[gender][type], d, lang);
        var prefix = ds.prefix && d.gender !== 'n' && d.name ? t.prefix[gender] + ' ' : '';
        var done = d.date ? fill(d.city ? t.done : t.doneNoCity, d, lang) : '';
        var sig = function (img, name, role) {
            if (!img && !name && !role) return '';
            return '<div class="cert__sig">' + (img ? '<img src="' + img + '" alt="">' : '<span class="cert__sigline"></span>') + (name ? '<strong>' + esc(name) + '</strong>' : '') + (role ? '<small>' + esc(role) + '</small>' : '') + '</div>';
        };
        var logo = ds.showLogo && d.logo ? '<img class="cert__logo" src="' + d.logo + '" alt="">' : '';
        var head = (logo || d.org) ? '<div class="cert__org">' + logo + '<div>' + (d.org ? '<strong>' + esc(d.org) + '</strong>' : '') + (d.orgDesc ? '<small>' + esc(d.orgDesc) + '</small>' : '') + '</div></div>' : '';
        var number = ds.showNumber && d.number ? '<div class="cert__num"><span>' + esc(t.number) + '</span> <b dir="ltr">' + esc(d.number) + '</b></div>' : '';
        var photo = d.photo && (tpl.v === 'photo' || ds.showPhoto) ? '<img class="cert__photo" src="' + d.photo + '" alt="">' : '';
        var VERIFY = { ar: 'امسح للتحقق من الشهادة', fr: 'Scannez pour vérifier', en: 'Scan to verify' };
        var qrPos = d.qr ? (ds.qrPos || 'foot') : 'none';
        var qr = d.qr ? '<div class="cert__qr' + (qrPos === 'head' ? ' cert__qr--head' : '') + '" style="--qr:' + (+ds.qrSize || 96) + 'px">' + d.qr
            + (ds.showCode !== false && d.code ? '<b dir="ltr">' + esc(d.code) + '</b>' : '') + '<small>' + esc(VERIFY[lang]) + '</small>' + (d.verifyHost ? '<small dir="ltr">' + esc(d.verifyHost) + '</small>' : '') + '</div>' : '';
        if (qrPos === 'head') number = qr;
        var stamp = d.stamp ? '<div class="cert__stamp' + (qrPos === 'foot' ? ' cert__stamp--float' : '') + '"><img src="' + d.stamp + '" alt=""></div>' : '';
        var center = qrPos === 'foot' ? qr : (stamp || (tpl.v === 'academic' || tpl.v === 'premium' || tpl.v === 'institution' ? '<div class="cert__seal"><span>★</span></div>' : '<div></div>'));
        var bg = ds.bg ? '<img class="cert__bg" src="' + esc(ds.bg) + '" alt="">' : '';
        var cls = 'a4 cert t-' + (tpl.custom ? 'custom' : tpl.v) + ' o-' + tpl.o + (ds.font !== 'default' ? ' f-' + ds.font : '') + ' n-' + (ds.nameStyle || 'bold') + (lang === 'ar' ? ' is-ar' : '');
        return '<div class="' + cls + '" lang="' + lang + '" dir="' + (lang === 'ar' ? 'rtl' : 'ltr') + '" style="--ac:' + esc(ds.color) + ';--ac2:' + esc(ds.color2) + ';--ink:' + esc(ds.ink || '#111827') + ';--tscale:' + ((+ds.scale || 100) / 100) + ';--pad-x:' + (+ds.padX || 80) + 'px;--pad-y:' + (+ds.padY || 70) + 'px">'
            + bg + (tpl.custom ? '' : deco(tpl))
            + '<div class="cert__in">'
            + '<header class="cert__head">' + head + number + '</header>'
            + '<div class="cert__main">'
            + (tpl.v === 'photo' ? photo : '')
            + '<div class="cert__title"><span class="t1">' + esc(t1) + '</span><span class="t2">' + esc(t2) + '</span></div>'
            + '<div class="cert__rule"><i></i></div>'
            + '<p class="cert__intro">' + esc(intro) + '</p>'
            + (tpl.v !== 'photo' ? photo : '')
            + '<div class="cert__name">' + esc(prefix + (d.name || '—')) + '</div>'
            + '<p class="cert__body">' + esc(body) + '</p>'
            + (done ? '<p class="cert__done">' + esc(done) + '</p>' : '')
            + '</div>'
            + '<footer class="cert__foot">' + (sig(d.s1img, d.s1name, d.s1role) || '<div></div>')
            + center
            + '<div class="cert__end">' + sig(d.s2img, d.s2name, d.s2role) + (qrPos === 'foot' ? stamp : '') + '</div></footer>'
            + '</div></div>';
    }
    function pageWidth(tpl) { return tpl.o === 'land' ? 1122 : 793; }

    /* Numbering: CERT-2026-001 → CERT-2026-002 … */
    function nextNumber(base, i) {
        var m = String(base || '').match(/^(.*?)(\d+)(\D*)$/);
        if (!m) return base ? base + '-' + (i + 1) : '';
        var n = String(parseInt(m[2], 10) + i);
        while (n.length < m[2].length) n = '0' + n;
        return m[1] + n + m[3];
    }
    window.CertCore = { TYPES: TYPES, TEMPLATES: TEMPLATES, TXT: TXT, tplOf: tplOf, typeOf: typeOf, render: renderCert, pageWidth: pageWidth, nextNumber: nextNumber, fmtDate: fmtDate, esc: esc };
})();
