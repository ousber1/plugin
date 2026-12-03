/* Certificate studio: live preview of the official certificate from the form. */
(function () {
    'use strict';
    var C = window.CertCore, P = window.CertPdf, cfg = window.STUDIO;
    var form = document.getElementById('studio');
    if (!form || !C || !P) return;
    var frame = document.getElementById('studio-frame');
    var previewLang = (form.elements.lang || {}).value || 'ar';
    var images = Object.assign({}, cfg.images); // current URLs, replaced by local previews when a file is chosen

    function val(name) { var el = form.elements[name]; if (!el) return ''; return el.type === 'checkbox' ? el.checked : el.value; }
    function tr(name, lang) {
        var order = lang === 'ar' ? ['ar'] : [lang, lang === 'fr' ? 'en' : 'fr'];
        for (var i = 0; i < order.length; i++) { var v = val(name + '[' + order[i] + ']'); if (v) return v; }
        return '';
    }

    function state(lang) {
        var base = cfg.samples[lang];
        var removed = function (k) { var r = form.querySelector('[name="remove_' + k + '"]'); return r && r.checked; };
        var img = function (k) { return removed(k) ? null : images[k]; };
        return {
            lang: lang, type: val('type'), template: val('template'),
            design: {
                color: val('color'), color2: val('color2'), ink: val('ink'), font: val('font'), nameStyle: val('nameStyle'),
                prefix: val('prefix'), showLogo: val('showLogo'), showNumber: val('showNumber'),
                qrPos: val('qrPos'), qrSize: +val('qrSize'), showCode: val('showCode'), scale: +val('scale'),
                padX: +val('padX'), padY: +val('padY'), bg: img('bg'), wm: +val('wm'), hdrimg: img('hdrimg'), hdrcenter: img('hdrcenter'), wmimg: img('wmimg')
            },
            data: Object.assign({}, base.data, {
                logo: img('logo') || cfg.siteLogo, org: tr('org', lang) || base.data.org, orgDesc: tr('orgDesc', lang), city: tr('issueCity', lang),
                s1name: val('s1name'), s1role: tr('s1role', lang), s1img: img('s1img'),
                s2name: val('s2name'), s2role: tr('s2role', lang), s2img: img('s2img'), stamp: img('stamp'),
                title1: val('texts[' + lang + '][title1]'), title2: val('texts[' + lang + '][title2]'),
                intro: val('texts[' + lang + '][intro]'), body: val('texts[' + lang + '][body]'),
                bi: biTexts(base.data.bi || {}),
                fm: fmTexts(lang, base.data.org), fmFields: fmFields()
            })
        };
    }

    function biTexts(def) {
        var out = {};
        ['kicker', 'title', 'titleAr', 'intro', 'stmtFr', 'stmtAr', 'closing', 'sig1Ar', 'sig1Fr', 'sig2Ar', 'sig2Fr', 'noteAr', 'remark'].forEach(function (k) { out[k] = val('bi[' + k + ']'); });
        if (!out.kicker) out.kicker = def.kicker || '';
        return out;
    }

    function fmTexts(lang, defaultOrg) {
        var out = {}, org = tr('org', lang) || defaultOrg || '';
        ['title', 'intro', 'attest', 'name', 'birth', 'idNumber', 'course', 'duration', 'date', 'closing', 'sign'].forEach(function (k) {
            out[k] = String(val('fm[' + lang + '][' + k + ']') || '').replace(/\{org\}/g, org);
        });
        return out;
    }
    function fmFields() {
        var f = { name: true };
        ['birth', 'idNumber', 'course', 'duration', 'date'].forEach(function (k) { f[k] = !!val('fmFields[' + k + ']'); });
        return f;
    }

    var raf;
    function paint() {
        cancelAnimationFrame(raf);
        raf = requestAnimationFrame(function () {
            P.mount(frame, state(previewLang));
            form.querySelectorAll('[data-out]').forEach(function (o) { o.textContent = val(o.getAttribute('data-out')); });
            autoPlaceholders();
            markGallery();
        });
    }

    /* Placeholders show the automatic wording for the chosen type. */
    function autoPlaceholders() {
        var type = val('type');
        form.querySelectorAll('[data-auto]').forEach(function (el) {
            var t = C.TXT[el.dataset.lang], k = el.dataset.auto;
            el.placeholder = k === 'title1' ? ((t.t1Over && t.t1Over[type]) || t.t1)
                : k === 'title2' ? t.t2[type] : k === 'intro' ? (t.intro[type] || t.intro.def) : t.body.m[type];
        });
    }

    /* Template gallery with real thumbnails. */
    var gallery = document.getElementById('studio-gallery');
    function buildGallery() {
        gallery.innerHTML = '';
        C.TEMPLATES.forEach(function (t) {
            var s = state(previewLang); s.template = t.v;
            if (!t.custom) { s.design.color = t.c; s.design.color2 = t.c2; }
            var b = document.createElement('button');
            b.type = 'button'; b.className = 'studio__tpl'; b.dataset.tpl = t.v; b.setAttribute('role', 'option');
            var w = t.o === 'land' ? 1122 : 793, h = t.o === 'land' ? 793 : 1122;
            b.innerHTML = '<span class="studio__thumb" style="aspect-ratio:' + w + '/' + h + '">' + P.html(s) + '</span><span>' + C.esc(t.name.ar) + '</span>';
            b.onclick = function () {
                form.elements.template.value = t.v;
                if (!t.custom) { form.elements.color.value = t.c; form.elements.color2.value = t.c2; }
                paint();
            };
            gallery.appendChild(b);
            requestAnimationFrame(function () { var th = b.querySelector('.studio__thumb'); th.firstElementChild.style.transform = 'scale(' + th.clientWidth / w + ')'; });
        });
        markGallery();
    }
    function markGallery() {
        gallery.querySelectorAll('[data-tpl]').forEach(function (b) { b.setAttribute('aria-selected', b.dataset.tpl === val('template') ? 'true' : 'false'); });
    }

    form.addEventListener('input', paint);
    form.addEventListener('change', paint);

    // Tabs
    form.querySelectorAll('[data-tab]').forEach(function (t) {
        t.addEventListener('click', function () {
            form.querySelectorAll('[data-tab]').forEach(function (x) { x.setAttribute('aria-selected', x === t ? 'true' : 'false'); });
            form.querySelectorAll('[data-pane]').forEach(function (p) { p.hidden = p.dataset.pane !== t.dataset.tab; });
            if (t.dataset.tab === 'tpl') buildGallery();
        });
    });
    form.querySelectorAll('[data-text-lang]').forEach(function (b) {
        b.addEventListener('click', function () {
            form.querySelectorAll('[data-text-lang]').forEach(function (x) { x.setAttribute('aria-pressed', x === b ? 'true' : 'false'); });
            form.querySelectorAll('[data-text-pane]').forEach(function (p) { p.hidden = p.dataset.textPane !== b.dataset.textLang; });
            previewLang = b.dataset.textLang; syncLangButtons(); paint();
        });
    });
    form.querySelectorAll('[data-fm-lang]').forEach(function (b) {
        b.addEventListener('click', function () {
            form.querySelectorAll('[data-fm-lang]').forEach(function (x) { x.setAttribute('aria-pressed', x === b ? 'true' : 'false'); });
            form.querySelectorAll('[data-fm-pane]').forEach(function (p) { p.hidden = p.dataset.fmPane !== b.dataset.fmLang; });
            previewLang = b.dataset.fmLang; syncLangButtons(); paint();
        });
    });
    function syncLangButtons() { document.querySelectorAll('[data-preview-lang]').forEach(function (x) { x.setAttribute('aria-pressed', x.dataset.previewLang === previewLang ? 'true' : 'false'); }); }
    document.querySelectorAll('[data-preview-lang]').forEach(function (b) {
        b.addEventListener('click', function () { previewLang = b.dataset.previewLang; syncLangButtons(); paint(); buildGallery(); });
    });
    form.querySelectorAll('[data-palette]').forEach(function (b) {
        b.addEventListener('click', function () { var c = b.dataset.palette.split(','); form.elements.color.value = c[0]; form.elements.color2.value = c[1]; paint(); });
    });
    form.querySelectorAll('[data-set-template]').forEach(function (b) {
        b.addEventListener('click', function () { form.elements.template.value = b.dataset.setTemplate; paint(); });
    });

    // Local image previews before saving
    form.querySelectorAll('[data-upload]').forEach(function (box) {
        var k = box.dataset.upload, input = box.querySelector('[data-file]');
        input.addEventListener('change', function () {
            var f = input.files[0]; if (!f) return;
            if (!/^image\//.test(f.type) || f.size > 8 * 1024 * 1024) { alert('صورة غير صالحة (حتى 8 م.ب).'); input.value = ''; return; }
            images[k] = URL.createObjectURL(f);
            box.querySelector('[data-thumb]').innerHTML = '<img src="' + images[k] + '" alt="">';
            paint();
        });
    });

    document.getElementById('studio-pdf').addEventListener('click', function () {
        var btn = this; btn.disabled = true;
        P.download([state(previewLang)], 'certificate-sample').catch(function () { alert('تعذّر إنشاء PDF.'); }).finally(function () { btn.disabled = false; });
    });

    var dirty = false;
    form.addEventListener('input', function () { dirty = true; });
    form.addEventListener('submit', function () { dirty = false; });
    window.addEventListener('beforeunload', function (e) { if (dirty) { e.preventDefault(); e.returnValue = ''; } });

    syncLangButtons();
    buildGallery();
    paint();
})();
