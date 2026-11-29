/* Certificate designer: language → type → template, then an editor with live A4 preview,
   signatures, stamp, batch generation from a list or a CSV file. Client-side only. */
(function () {
    'use strict';
    var K = window.ToolKit, L = K.L, esc = K.esc;
    var root = document.getElementById('tool-app');
    if (!root) return;
    var STORE = K.store('tool:cert:v1');

    var UI = {
        step1: { ar: 'لغة الشهادة', fr: 'Langue du certificat', en: 'Certificate language' },
        step2: { ar: 'نوع الشهادة', fr: 'Type de certificat', en: 'Certificate type' },
        step3: { ar: 'اختر القالب', fr: 'Choisissez un modèle', en: 'Choose a template' },
        all: { ar: 'الكل', fr: 'Tous', en: 'All' }, port: { ar: 'عمودية', fr: 'Portrait', en: 'Portrait' }, land: { ar: 'أفقية', fr: 'Paysage', en: 'Landscape' },
        start: { ar: 'ابدأ التصميم', fr: 'Commencer', en: 'Start designing' },
        resume: { ar: 'متابعة التصميم المحفوظ', fr: 'Reprendre', en: 'Continue saved design' },
        info: { ar: 'المعلومات', fr: 'Informations', en: 'Details' }, design: { ar: 'التصميم', fr: 'Design', en: 'Design' },
        sample: { ar: 'ملء بمثال', fr: 'Exemple', en: 'Fill example' }, clear: { ar: 'مسح', fr: 'Effacer', en: 'Clear' },
        back: { ar: 'القالب واللغة', fr: 'Modèle et langue', en: 'Template & language' },
        pdf: { ar: 'تحميل PDF', fr: 'Télécharger PDF', en: 'Download PDF' },
        batchPdf: { ar: 'تحميل {n} شهادة PDF', fr: 'Télécharger {n} certificats PDF', en: 'Download {n} certificates PDF' },
        csv: { ar: 'استيراد من Excel / CSV', fr: 'Importer Excel / CSV', en: 'Import Excel / CSV' },
        csvHint: { ar: 'احفظ ملف Excel بصيغة CSV: نقرأ العمود الأول كأسماء.', fr: 'Enregistrez votre fichier Excel en CSV : la 1re colonne est lue comme noms.', en: 'Save your Excel file as CSV: the first column is read as names.' },
        batchHint: { ar: 'كل شهادة تأخذ رقمًا متتاليًا انطلاقًا من رقم الشهادة.', fr: 'Chaque certificat reçoit un numéro consécutif à partir du numéro saisi.', en: 'Each certificate gets a consecutive number starting from the certificate number.' },
        confirmClear: { ar: 'مسح كل المعلومات؟', fr: 'Tout effacer ?', en: 'Clear everything?' },
        private: { ar: '🔒 تُحفظ معلوماتك تلقائيًا في هذا المتصفح فقط ولا تُرسل إلى أي خادم.', fr: '🔒 Vos données restent dans ce navigateur uniquement.', en: '🔒 Your data is saved in this browser only.' },
        pdfHint: { ar: 'في نافذة الطباعة اختر «حفظ بصيغة PDF» واترك الهوامش «بدون».', fr: 'Dans la fenêtre d’impression, choisissez « Enregistrer en PDF », marges « Aucune ».', en: 'In the print dialog choose “Save as PDF” with margins set to “None”.' },
        tooBig: { ar: 'تعذّر الحفظ: الصور كبيرة جدًا.', fr: 'Enregistrement impossible : images trop lourdes.', en: 'Could not save: images too large.' },
        csvBad: { ar: 'تعذّرت قراءة الملف. استعمل ملف CSV أو TXT.', fr: 'Fichier illisible. Utilisez un CSV ou TXT.', en: 'Could not read the file. Use a CSV or TXT file.' },
        official: { ar: 'هذه الأداة لتصميم شهادات فعالياتك وتكويناتك. لا تُسجَّل الشهادات في نظام التحقق الخاص بالأكاديمية.', fr: 'Outil pour vos propres événements et formations : les certificats ne sont pas enregistrés dans le système de vérification de l’académie.', en: 'For your own events and trainings: certificates are not registered in the academy verification system.' }
    };
    var LANGS = [
        { v: 'ar', name: 'العربية', sub: { ar: 'بالعربية', fr: 'Arabe', en: 'Arabic' }, b: 'AR' },
        { v: 'fr', name: 'Français', sub: { ar: 'بالفرنسية', fr: 'Français', en: 'French' }, b: 'FR' },
        { v: 'en', name: 'English', sub: { ar: 'بالإنجليزية', fr: 'Anglais', en: 'English' }, b: 'EN' }
    ];
    var C = window.CertCore, TYPES = C.TYPES, TEMPLATES = C.TEMPLATES.filter(function (t) { return !t.custom && !t.layout; }), TXT = C.TXT, tplOf = C.tplOf, typeOf = C.typeOf, renderCert = C.render, pageWidth = C.pageWidth, nextNumber = C.nextNumber;

    function blankData() {
        return {
            name: '', gender: 'm', number: 'CERT-' + new Date().getFullYear() + '-001', photo: '',
            course: '', duration: '', city: '', date: new Date().toISOString().slice(0, 10),
            logo: '', org: '', orgDesc: '',
            s1name: '', s1role: '', s1img: '', s2name: '', s2role: '', s2img: '', stamp: '',
            title1: '', title2: '', intro: '', body: '', names: ''
        };
    }
    function design(v) { var t = tplOf(v); return { template: v, color: t.c, color2: t.c2, font: 'default', prefix: true, showNumber: true, showLogo: true, nameStyle: 'bold' }; }
    function sample(lang) {
        var p = function (a, f, e) { return lang === 'fr' ? f : lang === 'en' ? e : a; };
        return {
            name: p('ياسين بنعلي', 'Yassine Benali', 'Yassine Benali'), gender: 'm',
            course: p('تطوير الويب المتكامل', 'Développement web full-stack', 'Full-Stack Web Development'),
            duration: p('120 ساعة', '120 heures', '120 hours'), city: p('طنجة', 'Tanger', 'Tangier'),
            org: p('أكاديمية نبراس', 'Académie Nibras', 'Nibras Academy'), orgDesc: p('مركز التكوين في المهن الرقمية', 'Centre de formation aux métiers du numérique', 'Digital skills training centre'),
            s1name: p('محمد العمراني', 'Mohamed El Amrani', 'Mohamed El Amrani'), s1role: p('المدير', 'Directeur', 'Director'),
            s2name: p('سارة الإدريسي', 'Sara El Idrissi', 'Sara El Idrissi'), s2role: p('المكوّنة الرئيسية', 'Formatrice principale', 'Lead trainer'),
            names: p('ياسين بنعلي\nسلمى العلوي\nكريم التازي', 'Yassine Benali\nSalma Alaoui\nKarim Tazi', 'Yassine Benali\nSalma Alaoui\nKarim Tazi')
        };
    }

    var state = STORE.load();
    if (!state || state.v !== 1) state = null;
    var draft = { lang: state ? state.lang : (K.lang === 'fr' || K.lang === 'en' ? K.lang : 'ar'), type: state ? state.type : 'success', template: state ? state.template : 'ornate', filter: 'all' };
    var save = K.debounce(function () { if (!STORE.save(state)) alert(L(UI.tooBig)); }, 400);

    function batchNames() { return String(state.data.names || '').split('\n').map(function (x) { return x.trim(); }).filter(Boolean); }

    /* ---------------- Schemas ---------------- */
    function infoSchema() {
        return [
            { id: 'who', open: true, title: { ar: 'المستفيد', fr: 'Bénéficiaire', en: 'Recipient' }, fields: [
                { k: 'name', label: { ar: 'اسم المستفيد', fr: 'Nom du bénéficiaire', en: 'Recipient name' } },
                { k: 'gender', type: 'select', half: true, label: { ar: 'الجنس', fr: 'Genre', en: 'Gender' }, options: [{ v: 'm', label: { ar: 'ذكر', fr: 'Homme', en: 'Male' } }, { v: 'f', label: { ar: 'أنثى', fr: 'Femme', en: 'Female' } }, { v: 'n', label: { ar: 'بدون لقب', fr: 'Sans civilité', en: 'No title' } }] },
                { k: 'number', dir: 'ltr', half: true, label: { ar: 'رقم الشهادة', fr: 'N° du certificat', en: 'Certificate No.' } },
                { k: 'photo', type: 'image', round: true, maxSize: 420, label: { ar: 'صورة المستفيد (قالب الصورة)', fr: 'Photo (modèle avec photo)', en: 'Photo (photo template)' } }
            ] },
            { id: 'course', open: true, title: { ar: 'التكوين والتاريخ', fr: 'Formation et date', en: 'Program and date' }, fields: [
                { k: 'course', label: { ar: 'اسم التكوين / الحدث / المنصب', fr: 'Formation / événement / poste', en: 'Program / event / position' } },
                { k: 'duration', half: true, label: { ar: 'المدة (مثلًا: 40 ساعة)', fr: 'Durée (ex. 40 heures)', en: 'Duration (e.g. 40 hours)' } },
                { k: 'city', half: true, label: { ar: 'المدينة', fr: 'Ville', en: 'City' } },
                { k: 'date', type: 'date', half: true, label: { ar: 'التاريخ', fr: 'Date', en: 'Date' } }
            ] },
            { id: 'org', title: { ar: 'الجهة المانحة', fr: 'Organisme', en: 'Issuer' }, fields: [
                { k: 'logo', type: 'image', maxSize: 500, png: true, label: { ar: 'الشعار', fr: 'Logo', en: 'Logo' } },
                { k: 'org', label: { ar: 'اسم المؤسسة', fr: 'Nom de l’organisme', en: 'Organization name' } },
                { k: 'orgDesc', label: { ar: 'وصف المؤسسة (اختياري)', fr: 'Description (facultatif)', en: 'Description (optional)' } }
            ] },
            { id: 'signs', title: { ar: 'التوقيعات والختم', fr: 'Signatures et cachet', en: 'Signatures and stamp' }, fields: [
                { k: 's1name', half: true, label: { ar: 'الموقّع الأول — الاسم', fr: 'Signataire 1 — nom', en: 'Signer 1 — name' } },
                { k: 's1role', half: true, label: { ar: 'الصفة', fr: 'Fonction', en: 'Role' } },
                { k: 's1img', type: 'signature', maxSize: 500, png: true, label: { ar: 'صورة التوقيع', fr: 'Signature', en: 'Signature' } },
                { k: 's2name', half: true, label: { ar: 'الموقّع الثاني — الاسم', fr: 'Signataire 2 — nom', en: 'Signer 2 — name' } },
                { k: 's2role', half: true, label: { ar: 'الصفة', fr: 'Fonction', en: 'Role' } },
                { k: 's2img', type: 'signature', maxSize: 500, png: true, label: { ar: 'صورة التوقيع', fr: 'Signature', en: 'Signature' } },
                { k: 'stamp', type: 'image', maxSize: 400, png: true, label: { ar: 'صورة الختم (اختياري)', fr: 'Cachet (facultatif)', en: 'Stamp (optional)' } }
            ] },
            { id: 'texts', title: { ar: 'نصوص الشهادة', fr: 'Textes du certificat', en: 'Certificate texts' }, fields: [
                { k: 'title1', half: true, label: { ar: 'العنوان (السطر 1)', fr: 'Titre (ligne 1)', en: 'Title (line 1)' }, placeholder: function () { var t = TXT[state.lang]; return (t.t1Over && t.t1Over[state.type]) || t.t1; } },
                { k: 'title2', half: true, label: { ar: 'العنوان (السطر 2)', fr: 'Titre (ligne 2)', en: 'Title (line 2)' }, placeholder: function () { return TXT[state.lang].t2[state.type]; } },
                { k: 'intro', label: { ar: 'العبارة قبل الاسم', fr: 'Phrase avant le nom', en: 'Line before the name' }, placeholder: function () { var t = TXT[state.lang]; return t.intro[state.type] || t.intro.def; } },
                { k: 'body', type: 'textarea', rows: 3, label: { ar: 'نص الشهادة', fr: 'Texte', en: 'Text' }, placeholder: function () { return TXT[state.lang].body[state.data.gender === 'f' ? 'f' : 'm'][state.type]; },
                  hint: { ar: 'اتركه فارغًا للنص التلقائي. يمكنك استعمال {name} و{course} و{dur} و{org} و{city} و{date}.', fr: 'Laissez vide pour le texte automatique. Variables : {name} {course} {dur} {org} {city} {date}.', en: 'Leave empty for the automatic text. Variables: {name} {course} {dur} {org} {city} {date}.' } }
            ] },
            { id: 'batch', title: { ar: 'توليد جماعي', fr: 'Génération en lot', en: 'Batch generation' }, fields: [
                { k: 'names', type: 'textarea', rows: 5, label: { ar: 'الأسماء (اسم في كل سطر)', fr: 'Noms (un par ligne)', en: 'Names (one per line)' }, hint: UI.batchHint }
            ], extra: 'batch' }
        ];
    }
    function designSchema() {
        return [{ id: 'design', open: true, title: { ar: 'المظهر', fr: 'Apparence', en: 'Appearance' }, fields: [
            { k: 'template', type: 'select', label: { ar: 'القالب', fr: 'Modèle', en: 'Template' }, options: TEMPLATES.map(function (t) { return { v: t.v, label: { ar: L(t.name) + ' — ' + L(UI[t.o]), fr: t.name.fr + ' — ' + UI[t.o].fr, en: t.name.en + ' — ' + UI[t.o].en } }; }) },
            { k: 'color', type: 'color', half: true, label: { ar: 'اللون الأساسي', fr: 'Couleur principale', en: 'Main color' } },
            { k: 'color2', type: 'color', half: true, label: { ar: 'لون الزخرفة', fr: 'Couleur d’accent', en: 'Accent color' } },
            { k: 'font', type: 'select', half: true, label: { ar: 'الخط', fr: 'Police', en: 'Font' }, options: [{ v: 'default', label: 'Tajawal / Inter' }, { v: 'serif', label: 'Serif' }] },
            { k: 'nameStyle', type: 'select', half: true, label: { ar: 'خط الاسم', fr: 'Style du nom', en: 'Name style' }, options: [{ v: 'bold', label: { ar: 'عريض', fr: 'Gras', en: 'Bold' } }, { v: 'script', label: { ar: 'مائل أنيق', fr: 'Calligraphique', en: 'Script' } }, { v: 'caps', label: { ar: 'أحرف كبيرة', fr: 'Majuscules', en: 'Capitals' } }] },
            { k: 'prefix', type: 'checkbox', label: { ar: 'إضافة اللقب قبل الاسم (السيد / السيدة)', fr: 'Ajouter la civilité (M. / Mme)', en: 'Add title before the name (Mr. / Ms.)' } },
            { k: 'showNumber', type: 'checkbox', label: { ar: 'إظهار رقم الشهادة', fr: 'Afficher le numéro', en: 'Show certificate number' } },
            { k: 'showLogo', type: 'checkbox', label: { ar: 'إظهار الشعار', fr: 'Afficher le logo', en: 'Show logo' } },
            { k: 'showPhoto', type: 'checkbox', label: { ar: 'إظهار صورة المستفيد في كل القوالب', fr: 'Afficher la photo sur tous les modèles', en: 'Show photo on all templates' } }
        ] }];
    }

    /* ---------------- Views ---------------- */
    function thumbHtml(s) {
        var tpl = tplOf(s.template);
        return '<div class="tk-thumb" style="aspect-ratio:' + (tpl.o === 'land' ? '297/210' : '210/297') + '">' + renderCert(s) + '</div>';
    }
    function setupView() {
        var langOpts = LANGS.map(function (l) {
            return '<button type="button" class="tk-option" data-lang="' + l.v + '" aria-pressed="' + (draft.lang === l.v) + '"><span class="tk-badge">' + l.b + '</span><span><strong>' + l.name + '</strong><small>' + esc(L(l.sub)) + '</small></span></button>';
        }).join('');
        var typeOpts = TYPES.map(function (t) {
            return '<button type="button" class="tk-option" data-type="' + t.v + '" aria-pressed="' + (draft.type === t.v) + '"><span class="tk-badge" aria-hidden="true">' + t.icon + '</span><span><strong>' + esc(L(t.name)) + '</strong><small>' + esc(t.name[draft.lang === 'ar' ? 'fr' : draft.lang]) + '</small></span></button>';
        }).join('');
        root.innerHTML = '<div class="tk-wizard">'
            + '<section class="tk-step"><h2><span class="tk-num">1</span>' + esc(L(UI.step1)) + '</h2><div class="tk-options">' + langOpts + '</div></section>'
            + '<section class="tk-step"><h2><span class="tk-num">2</span>' + esc(L(UI.step2)) + '</h2><div class="tk-options">' + typeOpts + '</div></section>'
            + '<section class="tk-step"><h2><span class="tk-num">3</span>' + esc(L(UI.step3)) + '</h2><div class="tk-filters">'
            + ['all', 'port', 'land'].map(function (f) { return '<button type="button" class="chip' + (draft.filter === f ? ' is-active' : '') + '" data-filter="' + f + '">' + esc(L(UI[f])) + '</button>'; }).join('')
            + '</div><div class="tk-gallery tk-gallery--cert" id="tk-gallery"></div></section>'
            + '<div class="tk-bar"><span class="small" id="tk-summary"></span><div class="row">'
            + (state ? '<button type="button" class="btn btn--outline" id="tk-resume">' + esc(L(UI.resume)) + '</button>' : '')
            + '<button type="button" class="btn btn--primary btn--lg" id="tk-start">' + esc(L(UI.start)) + '</button></div></div></div>';
        var g = document.getElementById('tk-gallery');
        var demo = Object.assign(blankData(), sample(draft.lang));
        TEMPLATES.filter(function (t) { return draft.filter === 'all' || t.o === draft.filter; }).forEach(function (t) {
            var b = document.createElement('button');
            b.type = 'button'; b.className = 'tk-tpl'; b.setAttribute('aria-pressed', draft.template === t.v);
            b.innerHTML = thumbHtml({ lang: draft.lang, type: draft.type, template: t.v, design: design(t.v), data: demo }) + '<span>' + esc(L(t.name)) + ' <small class="muted">· ' + esc(L(UI[t.o])) + '</small></span>';
            b.onclick = function () { draft.template = t.v; setupView(); };
            g.appendChild(b);
            var thumb = b.querySelector('.tk-thumb');
            requestAnimationFrame(function () { thumb.firstElementChild.style.transform = 'scale(' + thumb.clientWidth / pageWidth(t) + ')'; });
        });
        root.querySelectorAll('[data-lang]').forEach(function (b) { b.onclick = function () { draft.lang = b.dataset.lang; setupView(); }; });
        root.querySelectorAll('[data-type]').forEach(function (b) { b.onclick = function () { draft.type = b.dataset.type; setupView(); }; });
        root.querySelectorAll('[data-filter]').forEach(function (b) { b.onclick = function () { draft.filter = b.dataset.filter; setupView(); }; });
        document.getElementById('tk-start').onclick = function () {
            var keepDesign = state && state.template === draft.template ? state.design : design(draft.template);
            var data = state ? state.data : Object.assign(blankData(), sample(draft.lang));
            if (state && state.lang !== draft.lang) { data.title1 = data.title2 = data.intro = data.body = ''; }
            state = { v: 1, lang: draft.lang, type: draft.type, template: draft.template, design: keepDesign, data: data };
            state.design.template = draft.template;
            STORE.save(state); editorView();
        };
        var resume = document.getElementById('tk-resume');
        if (resume) resume.onclick = editorView;
        document.getElementById('tk-summary').textContent = LANGS.filter(function (l) { return l.v === draft.lang; })[0].name + ' · ' + L(typeOf(draft.type).name) + ' · ' + L(tplOf(draft.template).name);
    }

    function editorView() {
        if (!state) { setupView(); return; }
        state.design.template = state.template;
        root.innerHTML = '<div class="tk-toolbar no-print"><div class="row">'
            + '<button type="button" class="btn btn--ghost btn--sm" id="tk-back">✎ ' + esc(L(UI.back)) + '</button></div>'
            + '<button type="button" class="btn btn--primary btn--sm" id="tk-pdf">⤓ ' + esc(L(UI.pdf)) + '</button></div>'
            + '<div class="tk-editor no-print"><div>'
            + '<div class="tk-tabs" role="tablist"><button type="button" role="tab" aria-selected="true" data-tab="info">' + esc(L(UI.info)) + '</button><button type="button" role="tab" aria-selected="false" data-tab="design">' + esc(L(UI.design)) + '</button></div>'
            + '<div class="tk-mini"><button type="button" class="btn btn--outline btn--sm" id="tk-sample">' + esc(L(UI.sample)) + '</button><button type="button" class="btn btn--ghost btn--sm" id="tk-clear">' + esc(L(UI.clear)) + '</button></div>'
            + '<div id="tk-form"></div><div id="tk-batch"></div><p class="tk-private">' + esc(L(UI.private)) + '</p><p class="tk-private">ℹ️ ' + esc(L(UI.official)) + '</p></div>'
            + '<div class="tk-previewcol"><div class="tk-prevhead"><span id="tk-status"></span><button type="button" class="btn btn--primary btn--sm" id="tk-pdf2">PDF ⤓</button></div>'
            + '<div class="tk-frame" id="tk-frame"></div><p class="hint" style="margin-top:8px">' + esc(L(UI.pdfHint)) + '</p></div></div>'
            + '<div class="cert-print printable" id="cert-print" aria-hidden="true"></div>';
        var frame = document.getElementById('tk-frame');
        function fit() {
            var page = frame.firstElementChild; if (!page) return;
            var sc = Math.min(1, frame.clientWidth / pageWidth(tplOf(state.template)));
            page.style.transform = 'scale(' + sc + ')';
            frame.style.height = Math.ceil(page.offsetHeight * sc) + 'px';
        }
        window.addEventListener('resize', K.debounce(fit, 80));
        function paint() {
            frame.innerHTML = renderCert(state); fit();
            document.getElementById('tk-status').textContent = LANGS.filter(function (l) { return l.v === state.lang; })[0].name + ' · ' + L(typeOf(state.type).name) + ' · ' + L(tplOf(state.template).name);
            drawBatch();
        }
        var repaint = K.debounce(paint, 120);
        function onChange(key) {
            if (key === 'template') {
                state.template = state.design.template;
                var t = tplOf(state.template);
                state.design.color = t.c; state.design.color2 = t.c2;
                drawForm();
            }
            save(); repaint();
        }
        var tab = 'info';
        function drawForm() {
            var box = document.getElementById('tk-form');
            if (tab === 'info') K.buildForm(box, infoSchema(), function () { return state.data; }, onChange);
            else K.buildForm(box, designSchema(), function () { return state.design; }, onChange);
            document.getElementById('tk-batch').hidden = tab !== 'info';
        }
        function drawBatch() {
            var box = document.getElementById('tk-batch'); if (!box) return;
            var n = batchNames().length;
            box.innerHTML = '<div class="tk-batchbar"><label class="btn btn--outline btn--sm" tabindex="0">' + esc(L(UI.csv)) + '<input type="file" accept=".csv,.txt,text/csv,text/plain" hidden id="tk-csv"></label>'
                + '<button type="button" class="btn btn--primary btn--sm" id="tk-batchpdf"' + (n ? '' : ' disabled') + '>⤓ ' + esc(L(UI.batchPdf).replace('{n}', n)) + '</button></div>'
                + '<p class="hint">' + esc(L(UI.csvHint)) + '</p>';
            document.getElementById('tk-csv').onchange = function (e) {
                var f = e.target.files[0]; if (!f) return;
                if (f.size > 2 * 1024 * 1024 || /\.(xlsx?|ods)$/i.test(f.name)) { alert(L(UI.csvHint)); return; }
                var fr = new FileReader();
                fr.onload = function () {
                    var text = String(fr.result || '').replace(/^﻿/, '');
                    var rows = text.split(/\r?\n/).map(function (line) { return line.split(/[;,\t]/)[0].replace(/^"|"$/g, '').trim(); }).filter(Boolean);
                    if (rows.length && /^(name|nom|الاسم|names|noms)$/i.test(rows[0])) rows.shift();
                    if (!rows.length) { alert(L(UI.csvBad)); return; }
                    state.data.names = rows.slice(0, 500).join('\n'); save(); drawForm(); paint();
                };
                fr.onerror = function () { alert(L(UI.csvBad)); };
                fr.readAsText(f);
            };
            document.getElementById('tk-batchpdf').onclick = function () { printAll(batchNames()); };
        }
        function printAll(names) {
            var tpl = tplOf(state.template);
            var out = document.getElementById('cert-print');
            out.innerHTML = (names && names.length ? names : [state.data.name]).map(function (name, i) {
                return renderCert(state, names && names.length ? { name: name, number: nextNumber(state.data.number, i) } : null);
            }).join('');
            var style = document.getElementById('cert-page-style') || document.head.appendChild(K.el('style', { id: 'cert-page-style' }));
            style.textContent = '@media print { @page { size: A4 ' + (tpl.o === 'land' ? 'landscape' : 'portrait') + '; margin: 0; } }';
            document.body.classList.add('cert-printing');
            var prev = document.title;
            document.title = (L(typeOf(state.type).name) + ' ' + (names && names.length > 1 ? '(' + names.length + ')' : (state.data.name || ''))).trim().replace(/\s+/g, '_');
            var done = function () { document.body.classList.remove('cert-printing'); document.title = prev; window.removeEventListener('afterprint', done); };
            window.addEventListener('afterprint', done);
            setTimeout(function () { window.print(); setTimeout(done, 1500); }, 60);
        }
        root.querySelectorAll('[data-tab]').forEach(function (b) {
            b.onclick = function () { tab = b.dataset.tab; root.querySelectorAll('[data-tab]').forEach(function (x) { x.setAttribute('aria-selected', x === b); }); drawForm(); };
        });
        document.getElementById('tk-back').onclick = function () { draft = { lang: state.lang, type: state.type, template: state.template, filter: 'all' }; setupView(); window.scrollTo(0, 0); };
        document.getElementById('tk-sample').onclick = function () {
            var keep = { logo: state.data.logo, s1img: state.data.s1img, s2img: state.data.s2img, stamp: state.data.stamp, photo: state.data.photo };
            state.data = Object.assign(blankData(), sample(state.lang), keep); save(); drawForm(); paint();
        };
        document.getElementById('tk-clear').onclick = function () { if (confirm(L(UI.confirmClear))) { state.data = blankData(); save(); drawForm(); paint(); } };
        document.getElementById('tk-pdf').onclick = document.getElementById('tk-pdf2').onclick = function () { printAll(null); };
        drawForm(); paint();
        window.scrollTo(0, Math.max(0, root.getBoundingClientRect().top + window.scrollY - 80));
    }

    window.CertDesigner = { render: renderCert, nextNumber: nextNumber, templates: TEMPLATES, types: TYPES };
    setupView();
})();
