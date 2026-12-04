/* BERRADI WALL ART — shared front-end behaviour (no inline scripts: CSP friendly) */
(function () {
    'use strict';

    const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';

    /** fetch() wrapper adding CSRF + JSON headers. */
    window.bwaFetch = function (url, options = {}) {
        const headers = Object.assign({
            'X-Requested-With': 'XMLHttpRequest',
            'Accept': 'application/json',
            'X-CSRF-Token': csrf
        }, options.headers || {});
        if (options.body && !(options.body instanceof FormData) && typeof options.body !== 'string') {
            headers['Content-Type'] = 'application/json';
            options.body = JSON.stringify(options.body);
        }
        return fetch(url, Object.assign({ credentials: 'same-origin' }, options, { headers }))
            .then(async (res) => {
                const data = await res.json().catch(() => ({}));
                if (!res.ok) {
                    const err = new Error(data.message || ('HTTP ' + res.status));
                    err.status = res.status;
                    err.data = data;
                    throw err;
                }
                return data;
            });
    };

    document.addEventListener('DOMContentLoaded', function () {
        // show / hide password
        document.querySelectorAll('[data-toggle-password]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                const input = document.getElementById(btn.getAttribute('data-toggle-password'));
                if (!input) return;
                const show = input.type === 'password';
                input.type = show ? 'text' : 'password';
                const icon = btn.querySelector('i');
                if (icon) icon.className = show ? 'bi bi-eye-slash' : 'bi bi-eye';
            });
        });

        // auto-dismiss toast alerts
        document.querySelectorAll('.toast-stack .alert').forEach(function (el) {
            setTimeout(function () {
                el.style.transition = 'opacity .4s';
                el.style.opacity = '0';
                setTimeout(function () { el.remove(); }, 450);
            }, 6000);
        });

        // confirmation for destructive actions: <form data-confirm="...">
        document.querySelectorAll('form[data-confirm]').forEach(function (form) {
            form.addEventListener('submit', function (e) {
                if (!window.confirm(form.getAttribute('data-confirm'))) {
                    e.preventDefault();
                }
            });
        });

        // image input preview: <input type="file" data-preview="#imgId">
        document.querySelectorAll('input[type="file"][data-preview]').forEach(function (input) {
            input.addEventListener('change', function () {
                const target = document.querySelector(input.getAttribute('data-preview'));
                const file = input.files && input.files[0];
                if (!target || !file || !file.type.startsWith('image/')) return;
                const url = URL.createObjectURL(file);
                target.src = url;
                target.classList.remove('d-none');
                target.onload = function () { URL.revokeObjectURL(url); };
            });
        });

        // prevent double submit
        document.querySelectorAll('form[data-once]').forEach(function (form) {
            form.addEventListener('submit', function () {
                form.querySelectorAll('button[type="submit"]').forEach(function (b) {
                    b.disabled = true;
                    if (b.dataset.loading) b.textContent = b.dataset.loading;
                });
            });
        });

        // check / uncheck all permissions of a module
        document.querySelectorAll('[data-check-group]').forEach(function (toggle) {
            toggle.addEventListener('change', function () {
                document.querySelectorAll('input[data-group="' + toggle.getAttribute('data-check-group') + '"]').forEach(function (cb) {
                    cb.checked = toggle.checked;
                });
            });
        });

        // admin sidebar (mobile)
        const sidebar = document.querySelector('.admin-sidebar');
        const backdrop = document.querySelector('.sidebar-backdrop');
        document.querySelectorAll('[data-sidebar-toggle]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                sidebar?.classList.toggle('open');
                backdrop?.classList.toggle('show');
            });
        });
        backdrop?.addEventListener('click', function () {
            sidebar?.classList.remove('open');
            backdrop.classList.remove('show');
        });
    
        // v2.3 "Souvent achetés ensemble": total of the ticked products
        document.querySelectorAll('[data-fbt]').forEach(function (form) {
            const out = form.querySelector('[data-fbt-total]');
            const btn = form.querySelector('[data-fbt-btn]');
            const tpl = out ? (out.getAttribute('data-locale-money') || '0,00') : '';
            const fmt = function (c) {
                const int = Math.floor(c / 100).toString().replace(/\B(?=(\d{3})+(?!\d))/g, '\u202F');
                return tpl.replace('0,00', int + ',' + String(c % 100).padStart(2, '0'));
            };
            const update = function () {
                let sum = 0, n = 0;
                form.querySelectorAll('input[type=checkbox][data-cents]').forEach(function (cb) {
                    if (cb.checked) { sum += parseInt(cb.getAttribute('data-cents'), 10) || 0; n++; }
                });
                if (out) out.textContent = fmt(sum);
                if (btn) btn.disabled = n === 0;
            };
            form.addEventListener('change', update);
            update();
        });

        // v2.3 occasion countdowns (deadline to order)
        const counters = document.querySelectorAll('[data-countdown]');
        if (counters.length) {
            const tick = function () {
                counters.forEach(function (el) {
                    const end = new Date(el.getAttribute('data-countdown')).getTime();
                    let s = Math.max(0, Math.floor((end - Date.now()) / 1000));
                    const d = Math.floor(s / 86400); s -= d * 86400;
                    const h = Math.floor(s / 3600); s -= h * 3600;
                    const m = Math.floor(s / 60);
                    el.textContent = (d > 0 ? d + el.getAttribute('data-d') + ' ' : '') + String(h).padStart(2, '0') + el.getAttribute('data-h') + ' ' + String(m).padStart(2, '0') + el.getAttribute('data-m');
                });
            };
            tick();
            setInterval(tick, 30000);
        }

        // v2.3 support request form: order item + reason for a return / exchange / reprint, subject for a question
        document.querySelectorAll('[data-support-form]').forEach(function (form) {
            const sync = function () {
                const t = (form.querySelector('input[name=type]:checked') || {}).value || 'question';
                form.querySelectorAll('[data-for-claim]').forEach(function (el) { el.hidden = t === 'question'; });
                form.querySelectorAll('[data-for-question]').forEach(function (el) { el.hidden = t !== 'question'; });
            };
            form.addEventListener('change', sync);
            sync();
        });

        // v2.4 back office hero studio: preview follows the chosen design; fields shown for the chosen photo source / tone
        document.querySelectorAll('[data-hero-admin]').forEach(function (form) {
            const iframe = form.querySelector('[data-hero-iframe]');
            const wrap = form.querySelector('[data-hero-frame-wrap]');
            const nameEl = form.querySelector('[data-hero-preview-name]');
            let names = {};
            try { names = JSON.parse((document.querySelector('[data-hero-names]') || {}).textContent || '{}'); } catch (e) { names = {}; }
            form.querySelectorAll('[data-hero-style]').forEach(function (r) {
                r.addEventListener('change', function () {
                    if (iframe) { iframe.src = iframe.getAttribute('data-base') + '?hero_preview=' + encodeURIComponent(r.value); }
                    if (nameEl) { nameEl.textContent = names[r.value] || r.value; }
                });
            });
            form.querySelectorAll('[data-hero-device]').forEach(function (b) {
                b.addEventListener('click', function () {
                    form.querySelectorAll('[data-hero-device]').forEach(function (x) { x.classList.toggle('active', x === b); });
                    if (wrap) { wrap.classList.toggle('is-mobile', b.getAttribute('data-hero-device') === 'mobile'); }
                });
            });
            const source = form.querySelector('[data-hero-source]');
            const syncSource = function () {
                form.querySelectorAll('[data-hero-for]').forEach(function (el) { el.hidden = !source || el.getAttribute('data-hero-for') !== source.value; });
            };
            if (source) { source.addEventListener('change', syncSource); }
            syncSource();
            const syncTone = function () {
                const t = (form.querySelector('[data-hero-tone]:checked') || {}).value;
                form.querySelectorAll('[data-hero-for-tone]').forEach(function (el) { el.hidden = el.getAttribute('data-hero-for-tone') !== t; });
            };
            form.querySelectorAll('[data-hero-tone]').forEach(function (r) { r.addEventListener('change', syncTone); });
            syncTone();
            const range = form.querySelector('[data-hero-overlay]');
            const out = form.querySelector('[data-hero-overlay-out]');
            if (range && out) { range.addEventListener('input', function () { out.textContent = range.value + ' %'; }); }
        });

        // v2.4 hero "Mur vivant": the frame on the wall changes artwork every 4.5 s (paused when hidden or reduced motion)
        document.querySelectorAll('[data-hs-cycle]').forEach(function (frame) {
            const slides = frame.querySelectorAll('.hs-slide');
            if (slides.length < 2 || !frame.closest('.hs-anim') || window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
                return;
            }
            let i = 0;
            setInterval(function () {
                if (document.hidden) {
                    return;
                }
                slides[i].classList.remove('is-on');
                slides[i].setAttribute('tabindex', '-1');
                slides[i].setAttribute('aria-hidden', 'true');
                i = (i + 1) % slides.length;
                slides[i].classList.add('is-on');
                slides[i].removeAttribute('tabindex');
                slides[i].removeAttribute('aria-hidden');
            }, 4500);
        });
    });
})();
