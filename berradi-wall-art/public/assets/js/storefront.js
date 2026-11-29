/* BERRADI WALL ART — storefront interactions (CSP friendly, no inline JS) */
(function () {
    'use strict';

    document.addEventListener('DOMContentLoaded', function () {
        // ------------------------------------------------ payment: send the signed form to the bank once
        const autopost = document.querySelector('form[data-autopost]');
        if (autopost) {
            // only automatically the first time (coming back with the browser's Back button shows the button instead)
            let first = true;
            try {
                first = !sessionStorage.getItem('bwa-posted-' + location.pathname);
                sessionStorage.setItem('bwa-posted-' + location.pathname, '1');
            } catch (e) { first = true; }
            if (first) setTimeout(function () { autopost.submit(); }, 600);
        }
        // ------------------------------------------------ auto-submit filters
        document.querySelectorAll('form[data-autosubmit]').forEach(function (form) {
            form.querySelectorAll('select, input[type="radio"]').forEach(function (el) {
                el.addEventListener('change', function () { form.requestSubmit ? form.requestSubmit() : form.submit(); });
            });
        });

        // ------------------------------------------------ product gallery
        const gallery = document.querySelector('[data-gallery]');
        if (gallery) {
            const main = gallery.querySelector('[data-main-image]');
            const roomImg = gallery.querySelector('[data-room-art] img');
            gallery.querySelectorAll('[data-thumb]').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    gallery.querySelectorAll('[data-thumb]').forEach(function (b) { b.classList.remove('active'); });
                    btn.classList.add('active');
                    if (main) main.src = btn.getAttribute('data-thumb');
                    if (roomImg) roomImg.src = btn.getAttribute('data-thumb');
                });
            });
            gallery.querySelectorAll('.view-toggle[data-view]').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    const view = btn.getAttribute('data-view');
                    gallery.querySelectorAll('.view-toggle[data-view]').forEach(function (b) { b.classList.toggle('active', b === btn); });
                    gallery.querySelectorAll('[data-stage]').forEach(function (s) {
                        s.classList.toggle('d-none', s.getAttribute('data-stage') !== view);
                    });
                });
            });
        }

        // ------------------------------------------------ mega menus: tap to open on phones / tablets
        document.querySelectorAll('[data-mega-menu] .mega-toggle').forEach(function (btn) {
            btn.addEventListener('click', function () {
                const li = btn.closest('.has-mega');
                const open = !li.classList.contains('open');
                li.classList.toggle('open', open);
                btn.setAttribute('aria-expanded', open ? 'true' : 'false');
            });
        });
        // Escape closes a desktop mega menu opened with the keyboard
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && document.activeElement && document.activeElement.closest('.mega')) {
                const link = document.activeElement.closest('.has-mega').querySelector('.cat-link');
                if (link) link.focus();
                document.activeElement.blur();
            }
        });

        // ------------------------------------------------ personalised gifts: private photo upload (same endpoint as the photo builder)
        const perso = document.querySelector('[data-perso]');
        if (perso) {
            const uploadUrl = perso.getAttribute('data-upload-url');
            const csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
            perso.querySelectorAll('[data-photo-box]').forEach(function (box) {
                const field = box.closest('[data-perso-field]');
                const input = box.querySelector('[data-photo-input]');
                const hidden = field.querySelector('[data-photo-value]');
                const thumb = box.querySelector('[data-photo-thumb]');
                const status = box.querySelector('[data-photo-status]');
                const label = box.querySelector('[data-photo-label]');
                const lowres = field.querySelector('[data-photo-lowres]');
                const pw = parseFloat(box.getAttribute('data-print-w') || '0');
                const ph = parseFloat(box.getAttribute('data-print-h') || '0');
                if (hidden.value) { thumb.src = uploadUrl.replace(/upload$/, 'image/' + hidden.value + '/thumb'); thumb.classList.remove('d-none'); label.textContent = perso.getAttribute('data-change'); }
                input.addEventListener('change', function () {
                    const file = input.files && input.files[0];
                    if (!file || !uploadUrl) return;
                    const fd = new FormData();
                    fd.append('photo', file);
                    fd.append('_token', csrf);
                    status.textContent = perso.getAttribute('data-uploading');
                    status.classList.remove('text-danger');
                    fetch(uploadUrl, { method: 'POST', body: fd, headers: { 'X-CSRF-Token': csrf, 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
                        .then(function (r) { return r.json().catch(function () { return { ok: false }; }); })
                        .then(function (res) {
                            if (!res || !res.ok) { status.textContent = (res && res.message) || '—'; status.classList.add('text-danger'); return; }
                            hidden.value = res.image.uuid;
                            thumb.src = res.image.thumb;
                            thumb.classList.remove('d-none');
                            status.textContent = res.image.name || '';
                            label.textContent = perso.getAttribute('data-change');
                            if (lowres && pw > 0 && ph > 0) {
                                const dpi = Math.min(res.image.width / (pw / 2.54), res.image.height / (ph / 2.54));
                                lowres.classList.toggle('d-none', dpi >= 100);
                            }
                            hidden.dispatchEvent(new Event('change', { bubbles: true }));
                        })
                        .catch(function () { status.textContent = '—'; status.classList.add('text-danger'); });
                });
            });
            perso.querySelectorAll('[data-count]').forEach(function (el) {
                const max = parseInt(el.getAttribute('maxlength') || '0', 10);
                if (!max) return;
                const out = document.createElement('div');
                out.className = 'form-text text-end';
                el.insertAdjacentElement('afterend', out);
                const show = function () { out.textContent = el.value.length + ' / ' + max; };
                el.addEventListener('input', show);
                show();
            });
        }

        // ------------------------------------------------ quantity steppers
        document.querySelectorAll('[data-qty]').forEach(function (box) {
            const input = box.querySelector('input');
            box.querySelectorAll('[data-step]').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    const min = parseInt(input.min || '1', 10);
                    const max = parseInt(input.max || '99', 10);
                    const next = Math.min(max, Math.max(min, (parseInt(input.value, 10) || 1) + parseInt(btn.getAttribute('data-step'), 10)));
                    input.value = String(next);
                    input.dispatchEvent(new Event('change', { bubbles: true }));
                });
            });
        });

        // ------------------------------------------------ variant selection
        const form = document.querySelector('[data-product-form]');
        if (form) {
            let variants = [];
            try { variants = JSON.parse(form.getAttribute('data-variants') || '[]'); } catch (e) { variants = []; }
            const waBase = form.getAttribute('data-whatsapp') || '';
            const priceEl = document.querySelector('[data-price]');
            const regularEl = document.querySelector('[data-regular]');
            const skuEl = document.querySelector('[data-sku]');
            const variantInput = form.querySelector('[data-variant-input]');
            const unavailable = form.querySelector('[data-unavailable]');
            const buyBtn = form.querySelector('[data-buy]');
            const waBtn = form.querySelector('[data-whatsapp-order]');
            const roomArt = document.querySelector('[data-room-art]');

            const value = function (name) {
                const checked = form.querySelector('input[name="' + name + '"]:checked');
                if (checked) return checked.value;
                const hidden = form.querySelector('input[type="hidden"][name="' + name + '"]');
                return hidden ? hidden.value : null;
            };
            const setLabel = function (key, text) {
                const el = form.querySelector('[data-label="' + key + '"]');
                if (el) el.textContent = text;
            };

            const mode = form.getAttribute('data-mode') || 'wall';
            const priceText = function (cents) {
                const neg = cents < 0; const abs = Math.abs(Math.round(cents));
                const str = (neg ? '-' : '') + String(Math.floor(abs / 100)).replace(/\B(?=(\d{3})+(?!\d))/g, '\u202F') + ',' + String(abs % 100).padStart(2, '0');
                const cur = form.getAttribute('data-currency') || 'DH';
                return form.getAttribute('data-currency-before') === '1' ? cur + ' ' + str : str + ' ' + cur;
            };
            // gifts & laser: base price + personalisation extras, then the quantity price break
            const refreshPrice = function (baseCents) {
                if (mode !== 'options' || !priceEl) return;
                let cents = baseCents;
                form.querySelectorAll('[data-perso-field]').forEach(function (box) {
                    const extra = Math.round(parseFloat(box.getAttribute('data-price') || '0') * 100);
                    if (!extra) return;
                    const input = box.querySelector('[name^="perso["]');
                    if (input && String(input.value || '').trim() !== '') cents += extra;
                });
                const tiersEl = form.querySelector('[data-tiers]');
                const qty = parseInt((form.querySelector('input[name="quantity"]') || {}).value || '1', 10) || 1;
                if (tiersEl) {
                    let tiers = [];
                    try { tiers = JSON.parse(tiersEl.getAttribute('data-tiers') || '[]'); } catch (e) { tiers = []; }
                    for (let i = 0; i < tiers.length; i++) {
                        if (qty >= tiers[i][0]) { cents = cents - Math.round(cents * tiers[i][1] / 100); break; }
                    }
                }
                priceEl.textContent = priceText(cents);
            };
            let currentBase = parseInt(form.getAttribute('data-base-cents') || '0', 10);

            const updateOptions = function () {
                const o1 = value('opt1');
                const o2 = value('opt2');
                let match = null;
                if (variants.length) {
                    match = variants.find(function (v) { return (o1 === null || v.o1 === o1) && (o2 === null || v.o2 === o2); }) || null;
                    form.querySelectorAll('input[name="opt2"]').forEach(function (input) {
                        const possible = variants.some(function (v) { return (o1 === null || v.o1 === o1) && v.o2 === input.value; });
                        input.closest('.chip')?.classList.toggle('is-disabled', !possible);
                    });
                    ['opt1', 'opt2'].forEach(function (n) {
                        const c = form.querySelector('input[name="' + n + '"]:checked');
                        if (c) setLabel(n, c.getAttribute('data-name'));
                    });
                    if (unavailable) unavailable.classList.toggle('d-none', !!match);
                    if (buyBtn) buyBtn.disabled = !match || match.out;
                    if (match) {
                        variantInput.value = String(match.id);
                        currentBase = match.cents;
                        if (regularEl) { regularEl.textContent = match.regular; regularEl.classList.toggle('d-none', !match.onSale); }
                        if (skuEl) skuEl.textContent = match.sku;
                        document.dispatchEvent(new CustomEvent('bwa:variant', { detail: match }));
                    }
                }
                refreshPrice(currentBase);
            };

            const update = function () {
                if (mode === 'options') { updateOptions(); return; }
                const size = value('opt_size');
                const material = value('opt_material');
                const frame = value('opt_frame');
                const match = variants.find(function (v) {
                    return (size === null || v.size === size) && (material === null || v.material === material) && (frame === null || v.frame === frame);
                });

                // grey out options that cannot be combined with the current size
                form.querySelectorAll('input[name="opt_material"], input[name="opt_frame"]').forEach(function (input) {
                    const key = input.name === 'opt_material' ? 'material' : 'frame';
                    const possible = variants.some(function (v) { return (size === null || v.size === size) && v[key] === input.value; });
                    input.closest('.chip')?.classList.toggle('is-disabled', !possible);
                });
                if (size !== null) setLabel('size', size);
                const mat = form.querySelector('input[name="opt_material"]:checked');
                if (mat) setLabel('material', mat.getAttribute('data-name'));
                const fr = form.querySelector('input[name="opt_frame"]:checked');
                if (fr) setLabel('frame', fr.getAttribute('data-name'));

                if (unavailable) unavailable.classList.toggle('d-none', !!match);
                if (buyBtn) buyBtn.disabled = !match || match.out;
                if (!match) return;

                variantInput.value = String(match.id);
                document.dispatchEvent(new CustomEvent('bwa:variant', { detail: match }));
                if (priceEl) priceEl.textContent = match.price;
                if (regularEl) {
                    regularEl.textContent = match.regular;
                    regularEl.classList.toggle('d-none', !match.onSale);
                }
                if (skuEl) skuEl.textContent = match.sku;

                // realistic scale on the wall: the wall shown is 300 cm wide
                if (roomArt) {
                    const widthPct = Math.min(80, Math.max(8, (match.width / 300) * 100));
                    roomArt.style.width = widthPct + '%';
                    roomArt.style.aspectRatio = match.width + ' / ' + match.height;
                    if (match.frameColor) roomArt.style.setProperty('--frame-color', match.frameColor);
                }

                if (waBtn && waBase) {
                    const qty = form.querySelector('input[name="quantity"]').value || '1';
                    const url = new URL(waBase);
                    const text = (url.searchParams.get('text') || '') + '\n— ' + match.name + ' (' + match.sku + ') × ' + qty;
                    url.searchParams.set('text', text);
                    waBtn.href = url.toString();
                }
            };

            form.addEventListener('change', update);
            form.addEventListener('input', function (e) { if (mode === 'options' && e.target && (e.target.name === 'quantity' || /^perso\[/.test(e.target.name || ''))) refreshPrice(currentBase); });
            form.addEventListener('submit', function (e) {
                if (form.getAttribute('action') === '#') e.preventDefault();
            });
            if (variants.length || mode === 'options') update();
        }

        // ------------------------------------------------ newsletter (AJAX with graceful fallback)
        document.querySelectorAll('form[data-newsletter]').forEach(function (nf) {
            nf.addEventListener('submit', function (e) {
                if (typeof window.bwaFetch !== 'function') return;
                e.preventDefault();
                const feedback = nf.querySelector('[data-feedback]');
                const button = nf.querySelector('button[type="submit"]');
                button.disabled = true;
                window.bwaFetch(nf.action, { method: 'POST', body: new FormData(nf) })
                    .then(function (data) {
                        feedback.textContent = data.message || '';
                        feedback.classList.remove('text-danger');
                        nf.reset();
                    })
                    .catch(function (err) {
                        feedback.textContent = err.message;
                        feedback.classList.add('text-danger');
                    })
                    .finally(function () { button.disabled = false; });
            });
        });
    });
})();

/* Page builder blocks: countdown, product slider, video on click, gallery light box, promo code copy, reveal animation. */
(function () {
    'use strict';
    var pad = function (n) { return (n < 10 ? '0' : '') + n; };

    document.querySelectorAll('[data-pb-countdown]').forEach(function (box) {
        var end = Date.parse(box.getAttribute('data-pb-countdown'));
        if (isNaN(end)) return;
        var section = box.closest('.pb-block');
        var tick = function () {
            var left = Math.max(0, Math.floor((end - Date.now()) / 1000));
            var parts = { d: Math.floor(left / 86400), h: Math.floor(left % 86400 / 3600), m: Math.floor(left % 3600 / 60), s: left % 60 };
            Object.keys(parts).forEach(function (k) {
                var el = box.querySelector('[data-cd="' + k + '"]');
                if (el) el.textContent = k === 'd' ? String(parts[k]) : pad(parts[k]);
            });
            if (left === 0) {
                clearInterval(timer);
                if (section && !document.body.classList.contains('pb-preview')) section.hidden = true; // the offer is over
            }
        };
        var timer = setInterval(tick, 1000);
        tick();
    });

    document.querySelectorAll('[data-pb-slider]').forEach(function (slider) {
        var track = slider.querySelector('.pb-slider-track');
        var rtl = document.documentElement.dir === 'rtl';
        slider.querySelectorAll('.pb-slider-btn').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var dir = parseInt(btn.getAttribute('data-dir'), 10) * (rtl ? -1 : 1);
                track.scrollBy({ left: dir * track.clientWidth * 0.8, behavior: 'smooth' });
            });
        });
    });

    document.querySelectorAll('[data-pb-video]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var src = btn.getAttribute('data-pb-video');
            if (!/^https:\/\/(www\.youtube-nocookie\.com|player\.vimeo\.com)\//.test(src)) return;
            var frame = document.createElement('iframe');
            frame.src = src;
            frame.title = btn.getAttribute('aria-label') || 'video';
            frame.allow = 'autoplay; fullscreen; picture-in-picture';
            frame.allowFullscreen = true;
            btn.replaceWith(frame);
        });
    });

    document.querySelectorAll('[data-pb-lightbox]').forEach(function (link) {
        link.addEventListener('click', function (ev) {
            ev.preventDefault();
            var box = document.createElement('div');
            box.className = 'pb-lightbox';
            box.setAttribute('role', 'dialog');
            box.setAttribute('aria-modal', 'true');
            var img = document.createElement('img');
            img.src = link.getAttribute('href');
            img.alt = (link.querySelector('img') || {}).alt || '';
            var close = document.createElement('button');
            close.type = 'button';
            close.setAttribute('aria-label', 'Fermer');
            close.innerHTML = '&times;';
            box.appendChild(img);
            box.appendChild(close);
            var done = function () { box.remove(); document.removeEventListener('keydown', onKey); link.focus(); };
            var onKey = function (e) { if (e.key === 'Escape') done(); };
            box.addEventListener('click', function (e) { if (e.target !== img) done(); });
            document.addEventListener('keydown', onKey);
            document.body.appendChild(box);
            close.focus();
        });
    });

    document.querySelectorAll('[data-pb-copy]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var code = btn.getAttribute('data-pb-copy');
            var ok = function () { btn.classList.add('copied'); setTimeout(function () { btn.classList.remove('copied'); }, 1600); };
            if (navigator.clipboard) navigator.clipboard.writeText(code).then(ok, function () {});
        });
    });

    var anim = document.querySelectorAll('.pb-anim');
    if (anim.length && 'IntersectionObserver' in window && !document.body.classList.contains('pb-preview')) {
        var io = new IntersectionObserver(function (entries) {
            entries.forEach(function (en) {
                if (en.isIntersecting) { en.target.classList.remove('pb-pending'); io.unobserve(en.target); }
            });
        }, { rootMargin: '0px 0px -8% 0px' });
        anim.forEach(function (el) {
            if (el.getBoundingClientRect().top > window.innerHeight) { el.classList.add('pb-pending'); io.observe(el); }
        });
    }
})();

/* v1.5 widgets & popups: back to top, sticky add-to-cart, copy link, before / after, map on click, marketing popups. */
(function () {
    'use strict';
    var store = {
        get: function (k) { try { return window.localStorage.getItem(k); } catch (e) { return null; } },
        set: function (k, v) { try { window.localStorage.setItem(k, v); } catch (e) { /* private mode */ } },
        sget: function (k) { try { return window.sessionStorage.getItem(k); } catch (e) { return null; } },
        sset: function (k, v) { try { window.sessionStorage.setItem(k, v); } catch (e) { /* private mode */ } }
    };
    var csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';

    // back to top
    var top = document.querySelector('[data-back-to-top]');
    if (top) {
        var onScroll = function () { top.hidden = window.scrollY < 600; };
        window.addEventListener('scroll', onScroll, { passive: true });
        onScroll();
        top.addEventListener('click', function () { window.scrollTo({ top: 0, behavior: 'smooth' }); });
    }

    // sticky add-to-cart (phones): shown once the real button is out of view; uses the real form
    var sticky = document.querySelector('[data-sticky-cart]');
    var buy = document.querySelector('[data-product-form] [data-buy]');
    if (sticky && buy && 'IntersectionObserver' in window) {
        new IntersectionObserver(function (entries) {
            sticky.hidden = entries[0].isIntersecting || entries[0].boundingClientRect.top > 0;
        }).observe(buy);
        sticky.querySelector('[data-sticky-buy]').addEventListener('click', function () {
            buy.scrollIntoView({ behavior: 'smooth', block: 'center' });
            if (!buy.disabled) buy.click();
        });
        var price = document.querySelector('[data-price]');
        var out = sticky.querySelector('[data-sticky-price]');
        if (price && out && 'MutationObserver' in window) {
            new MutationObserver(function () { out.textContent = price.textContent; }).observe(price, { childList: true, characterData: true, subtree: true });
        }
    }

    // copy product link
    document.querySelectorAll('[data-copy-link]').forEach(function (b) {
        b.addEventListener('click', function () {
            if (!navigator.clipboard) return;
            navigator.clipboard.writeText(b.getAttribute('data-copy-link')).then(function () {
                b.classList.add('copied');
                setTimeout(function () { b.classList.remove('copied'); }, 1500);
            }, function () {});
        });
    });

    // before / after
    document.querySelectorAll('[data-pb-ba]').forEach(function (box) {
        var range = box.querySelector('input[type=range]');
        range.addEventListener('input', function () { box.style.setProperty('--pos', range.value + '%'); });
    });

    // Google map, loaded on click only
    document.querySelectorAll('[data-pb-map]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var src = btn.getAttribute('data-pb-map');
            if (!/^https:\/\/www\.google\.com\/maps\?/.test(src)) return;
            var f = document.createElement('iframe');
            f.src = src;
            f.title = btn.getAttribute('data-title') || 'map';
            f.loading = 'lazy';
            f.referrerPolicy = 'no-referrer-when-downgrade';
            btn.replaceWith(f);
        });
    });

    // ---------------------------------------------------------------- popups
    if (document.body.classList.contains('pb-preview')) return;
    var mobile = window.matchMedia('(max-width: 767.98px)').matches;
    var openModal = null;
    var send = function (el, event) {
        var url = el.getAttribute('data-event-url') + '/' + event;
        try {
            fetch(url, { method: 'POST', credentials: 'same-origin', keepalive: true, headers: { 'X-CSRF-Token': csrf, Accept: 'application/json' } });
        } catch (e) { /* ignore */ }
    };
    document.querySelectorAll('.bwa-popup[data-popup]').forEach(function (el) {
        var cfg;
        try { cfg = JSON.parse(el.getAttribute('data-popup')); } catch (e) { return; }
        if ((cfg.device === 'mobile' && !mobile) || (cfg.device === 'desktop' && mobile)) return;
        var key = 'bwa-popup-' + cfg.id + '-' + cfg.v;
        var seen = store.get(key);
        if (cfg.frequency === 'once' && seen) return;
        if (cfg.frequency === 'days' && seen && Date.now() - parseInt(seen, 10) < cfg.days * 86400000) return;
        if (cfg.frequency === 'session' && store.sget(key)) return;
        var shown = false;
        var lastFocus = null;
        var isModal = el.classList.contains('is-modal');
        var close = function () {
            el.classList.remove('is-open');
            setTimeout(function () { el.hidden = true; }, 250);
            if (isModal) { openModal = null; document.body.classList.remove('popup-open'); if (lastFocus) lastFocus.focus(); }
            send(el, 'close');
        };
        var show = function () {
            if (shown || (isModal && openModal)) return;
            shown = true;
            store.set(key, String(Date.now()));
            store.sset(key, '1');
            lastFocus = document.activeElement;
            el.hidden = false;
            requestAnimationFrame(function () { el.classList.add('is-open'); });
            if (isModal) {
                openModal = el;
                document.body.classList.add('popup-open');
                var first = el.querySelector('.bwa-popup-close');
                if (first) first.focus();
            }
            send(el, 'view');
        };
        el.querySelectorAll('[data-popup-close]').forEach(function (b) { b.addEventListener('click', close); });
        el.querySelectorAll('[data-popup-click]').forEach(function (b) { b.addEventListener('click', function () { send(el, 'click'); }); });
        el.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') close();
            if (e.key === 'Tab' && isModal) {
                var f = el.querySelectorAll('a[href], button:not([disabled]), input, textarea, select');
                if (!f.length) return;
                var a = f[0], z = f[f.length - 1];
                if (e.shiftKey && document.activeElement === a) { e.preventDefault(); z.focus(); }
                else if (!e.shiftKey && document.activeElement === z) { e.preventDefault(); a.focus(); }
            }
        });
        switch (cfg.trigger) {
            case 'load': show(); break;
            case 'delay': setTimeout(show, Math.max(0, cfg.value) * 1000); break;
            case 'scroll':
                var onS = function () {
                    var h = document.documentElement.scrollHeight - window.innerHeight;
                    if (h <= 0 || window.scrollY / h * 100 >= Math.min(100, cfg.value)) { window.removeEventListener('scroll', onS); show(); }
                };
                window.addEventListener('scroll', onS, { passive: true });
                break;
            case 'exit':
                if (mobile) { setTimeout(show, 20000); break; } // no mouse on phones: after 20 s instead
                document.addEventListener('mouseout', function onOut(e) {
                    if (!e.relatedTarget && e.clientY <= 0) { document.removeEventListener('mouseout', onOut); show(); }
                });
                break;
        }
    });
})();
