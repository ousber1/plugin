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
            const priceEl = document.querySelector('[data-price-box] [data-price]');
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
                if (!priceEl) return;
                let cents = baseCents;
                form.querySelectorAll('[data-perso-field]').forEach(function (box) {
                    const extra = Math.round(parseFloat(box.getAttribute('data-perso-price') || '0') * 100);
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
                currentBase = match.cents;
                if (priceEl) priceEl.textContent = match.price;
                refreshPrice(currentBase); // personalisation extras / price breaks on top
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
            form.addEventListener('input', function (e) { if (e.target && (e.target.name === 'quantity' || /^perso\[/.test(e.target.name || ''))) refreshPrice(currentBase); });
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
        var onScroll = function () { var h = window.scrollY < 600; if (top.hidden !== h) top.hidden = h; }; // write only when it changes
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
        var price = document.querySelector('[data-price-box] [data-price]');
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

/* Compact header (theme layout): search opened from an icon. */
(function () {
    'use strict';
    var btn = document.querySelector('[data-search-toggle]');
    var header = document.querySelector('.shop-header');
    if (!btn || !header) return;
    btn.addEventListener('click', function () {
        var open = header.classList.toggle('search-open');
        btn.setAttribute('aria-expanded', open ? 'true' : 'false');
        if (open) { var i = header.querySelector('.header-search input'); if (i) i.focus(); }
    });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && header.classList.contains('search-open')) { header.classList.remove('search-open'); btn.setAttribute('aria-expanded', 'false'); btn.focus(); }
    });
})();

/* v1.6 product page: gallery navigation, swipe, hover zoom, full-screen light box; savings, stock and buy-now follow the chosen option. */
(function () {
    'use strict';
    var gallery = document.querySelector('[data-gallery]');
    if (gallery) {
        var images = [];
        try { images = JSON.parse(gallery.getAttribute('data-lightbox-images') || '[]'); } catch (e) { images = []; }
        var main = gallery.querySelector('[data-main-image]');
        var stage = gallery.querySelector('[data-stage]');
        var counter = gallery.querySelector('[data-stage-current]');
        var current = 0;
        var rtl = document.documentElement.dir === 'rtl';
        // v2.5 videos of the gallery: shown over the photo, stopped when the visitor goes back to the photos
        var videoBoxes = gallery.querySelectorAll('[data-stage-video]');
        var reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        videoBoxes.forEach(function (box) { box.setAttribute('data-html', box.innerHTML); });
        var hideVideos = function () {
            videoBoxes.forEach(function (box) {
                if (box.hidden) return;
                var el = box.querySelector('video');
                if (el) el.pause();
                if (box.querySelector('iframe')) box.innerHTML = box.getAttribute('data-html'); // stops the player
                box.hidden = true;
            });
            gallery.classList.remove('is-video');
            gallery.querySelectorAll('[data-video-open].thumb').forEach(function (b) { b.classList.remove('active'); });
        };
        var showVideo = function (n) {
            var box = gallery.querySelector('[data-stage-video="' + n + '"]');
            if (!box) return;
            hideVideos();
            box.hidden = false;
            gallery.classList.add('is-video');
            gallery.querySelectorAll('[data-thumb]').forEach(function (b) { b.classList.remove('active'); });
            gallery.querySelectorAll('[data-video-open].thumb').forEach(function (b) { b.classList.toggle('active', b.getAttribute('data-video-open') === String(n)); });
            var el = box.querySelector('video');
            if (el) { var p = el.play(); if (p && p.catch) p.catch(function () { /* the visitor presses play */ }); }
        };
        gallery.querySelectorAll('[data-video-open]').forEach(function (b) {
            b.addEventListener('click', function () { showVideo(b.getAttribute('data-video-open')); });
        });
        gallery.querySelectorAll('[data-video-close]').forEach(function (b) {
            b.addEventListener('click', function () { hideVideos(); gallery.querySelectorAll('[data-thumb]').forEach(function (t) { t.classList.toggle('active', parseInt(t.getAttribute('data-index'), 10) === current); }); });
        });
        gallery.addEventListener('click', function (e) {
            var btn = e.target.closest('[data-gv-play]');
            if (!btn) return;
            var src = btn.getAttribute('data-gv-play');
            if (!/^https:\/\/(www\.youtube-nocookie\.com|player\.vimeo\.com)\//.test(src)) return;
            var frame = document.createElement('iframe');
            frame.src = src;
            frame.title = btn.getAttribute('aria-label') || 'video';
            frame.allow = 'autoplay; fullscreen; picture-in-picture';
            frame.allowFullscreen = true;
            btn.replaceWith(frame);
        });
        if (reduceMotion) {
            gallery.querySelectorAll('video[data-autoplay]').forEach(function (v) { v.removeAttribute('autoplay'); v.pause(); });
        }
        var show = function (i) {
            hideVideos();
            if (!images.length || !main) return;
            current = (i + images.length) % images.length;
            main.src = images[current].src;
            main.alt = images[current].alt;
            main.setAttribute('data-index', String(current));
            if (counter) counter.textContent = String(current + 1);
            gallery.querySelectorAll('[data-thumb]').forEach(function (b) { b.classList.toggle('active', parseInt(b.getAttribute('data-index'), 10) === current); });
        };
        gallery.querySelectorAll('[data-thumb]').forEach(function (b) {
            b.addEventListener('click', function () { show(parseInt(b.getAttribute('data-index'), 10) || 0); });
        });
        gallery.querySelectorAll('[data-stage-nav]').forEach(function (b) {
            b.addEventListener('click', function () { show(current + parseInt(b.getAttribute('data-stage-nav'), 10) * (rtl ? -1 : 1)); });
        });
        // swipe on phones
        if (stage) {
            var x0 = null;
            stage.addEventListener('touchstart', function (e) { x0 = e.touches[0].clientX; }, { passive: true });
            stage.addEventListener('touchend', function (e) {
                if (x0 === null) return;
                var dx = e.changedTouches[0].clientX - x0;
                x0 = null;
                if (Math.abs(dx) > 40 && images.length > 1) show(current + (dx < 0 ? 1 : -1) * (rtl ? -1 : 1));
            }, { passive: true });
        }
        // hover zoom (photos of gifts / laser pieces; wall art keeps its frame preview)
        if (stage && stage.classList.contains('is-zoomable') && main && window.matchMedia('(hover: hover)').matches) {
            stage.addEventListener('mousemove', function (e) {
                var r = main.getBoundingClientRect();
                if (e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom) { stage.classList.remove('zooming'); return; }
                main.style.transformOrigin = ((e.clientX - r.left) / r.width * 100) + '% ' + ((e.clientY - r.top) / r.height * 100) + '%';
                stage.classList.add('zooming');
            });
            stage.addEventListener('mouseleave', function () { stage.classList.remove('zooming'); });
        }
        // full-screen light box
        var openBox = function (start) {
            if (!images.length) return;
            var idx = start;
            var last = document.activeElement;
            var box = document.createElement('div');
            box.className = 'pdp-lightbox';
            box.setAttribute('role', 'dialog');
            box.setAttribute('aria-modal', 'true');
            box.innerHTML = '<button type="button" class="lb-close" aria-label="Fermer"><i class="bi bi-x-lg"></i></button>'
                + (images.length > 1 ? '<button type="button" class="lb-nav prev" aria-label="Précédent"><i class="bi bi-chevron-left"></i></button><button type="button" class="lb-nav next" aria-label="Suivant"><i class="bi bi-chevron-right"></i></button>' : '')
                + '<figure><img alt=""><figcaption></figcaption></figure>';
            var img = box.querySelector('img');
            var cap = box.querySelector('figcaption');
            var paint = function () {
                idx = (idx + images.length) % images.length;
                img.src = images[idx].src;
                img.alt = images[idx].alt;
                cap.textContent = (idx + 1) + ' / ' + images.length;
            };
            var close = function () { box.remove(); document.body.classList.remove('popup-open'); document.removeEventListener('keydown', key); if (last) last.focus(); };
            var key = function (e) {
                if (e.key === 'Escape') close();
                if (e.key === 'ArrowRight') { idx += rtl ? -1 : 1; paint(); }
                if (e.key === 'ArrowLeft') { idx += rtl ? 1 : -1; paint(); }
            };
            box.querySelector('.lb-close').addEventListener('click', close);
            box.querySelectorAll('.lb-nav').forEach(function (b) {
                b.addEventListener('click', function () { idx += (b.classList.contains('next') ? 1 : -1) * (rtl ? -1 : 1); paint(); });
            });
            box.addEventListener('click', function (e) { if (e.target === box) close(); });
            var tx = null;
            box.addEventListener('touchstart', function (e) { tx = e.touches[0].clientX; }, { passive: true });
            box.addEventListener('touchend', function (e) {
                if (tx === null) return;
                var dx = e.changedTouches[0].clientX - tx; tx = null;
                if (Math.abs(dx) > 40) { idx += (dx < 0 ? 1 : -1) * (rtl ? -1 : 1); paint(); }
            }, { passive: true });
            document.addEventListener('keydown', key);
            document.body.appendChild(box);
            document.body.classList.add('popup-open');
            paint();
            box.querySelector('.lb-close').focus();
        };
        gallery.querySelectorAll('[data-lightbox-open]').forEach(function (b) {
            b.addEventListener('click', function () {
                var v = b.getAttribute('data-lightbox-open');
                openBox(v !== null && v !== '' ? parseInt(v, 10) : current);
            });
        });
        if (main && images.length) {
            main.style.cursor = 'zoom-in';
            main.addEventListener('click', function () { openBox(current); });
        }
    }

    // savings, stock line and buy-now follow the chosen option
    var saving = document.querySelector('[data-saving]');
    var stockLine = document.querySelector('[data-stock-line]');
    var buyNow = document.querySelector('[data-buy-now]');
    var form = document.querySelector('[data-product-form]');
    var fmt = function (cents) {
        var cur = form ? form.getAttribute('data-currency') || 'DH' : 'DH';
        var before = form && form.getAttribute('data-currency-before') === '1';
        var n = (cents / 100).toFixed(2).replace('.', ',').replace(/\B(?=(\d{3})+(?!\d))/g, ' ');
        return before ? cur + ' ' + n : n + ' ' + cur;
    };
    document.addEventListener('bwa:variant', function (e) {
        var m = e.detail || {};
        if (saving && typeof m.regularCents === 'number') {
            var diff = m.regularCents - m.cents;
            saving.classList.toggle('d-none', diff <= 0);
            if (diff > 0) {
                saving.querySelector('[data-saving-amount]').textContent = fmt(diff);
                saving.querySelector('[data-saving-pct]').textContent = '-' + Math.round(diff * 100 / m.regularCents) + '%';
            }
        }
        if (stockLine) {
            var text = stockLine.querySelector('[data-stock-text]');
            var cls = 'is-in', label;
            if (m.out) { cls = 'is-out'; label = stockLine.getAttribute('data-out'); }
            else if (m.stock === null || m.stock === undefined) { label = stockLine.getAttribute('data-made'); }
            else if (m.stock <= 5) { cls = 'is-low'; label = stockLine.getAttribute('data-low').replace('__N__', m.stock); }
            else { label = stockLine.getAttribute('data-in'); }
            stockLine.className = 'pdp-stock ' + cls;
            if (text) text.textContent = label;
        }
        if (buyNow) buyNow.disabled = !!m.out;
    });
})();

/* v1.6 blocks: slideshow and "shop the look" points. */
(function () {
    'use strict';
    var still = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    document.querySelectorAll('[data-pb-slides]').forEach(function (box) {
        var slides = box.querySelectorAll('.pb-slide-item');
        var dots = box.querySelectorAll('[data-go]');
        if (slides.length < 2) return;
        var i = 0, timer = null, delay = parseInt(box.getAttribute('data-autoplay'), 10) || 0;
        var rtl = document.documentElement.dir === 'rtl';
        var go = function (n) {
            i = (n + slides.length) % slides.length;
            slides.forEach(function (s, k) {
                s.classList.toggle('is-active', k === i);
                s.setAttribute('aria-hidden', k === i ? 'false' : 'true');
                s.querySelectorAll('a').forEach(function (a) { a.tabIndex = k === i ? 0 : -1; });
            });
            dots.forEach(function (d, k) { d.classList.toggle('active', k === i); });
        };
        var stop = function () { if (timer) { clearInterval(timer); timer = null; } };
        var start = function () { stop(); if (delay > 0 && !still) timer = setInterval(function () { go(i + 1); }, delay); };
        box.querySelectorAll('.pb-slides-nav').forEach(function (b) {
            b.addEventListener('click', function () { go(i + parseInt(b.getAttribute('data-dir'), 10) * (rtl ? -1 : 1)); start(); });
        });
        dots.forEach(function (d) { d.addEventListener('click', function () { go(parseInt(d.getAttribute('data-go'), 10)); start(); }); });
        box.addEventListener('mouseenter', stop);
        box.addEventListener('mouseleave', start);
        box.addEventListener('focusin', stop);
        // v3.7: no autoplay while the slider is off screen or the tab is hidden; arrow keys move the slides
        var seen = true;
        if ('IntersectionObserver' in window) {
            new IntersectionObserver(function (en) { seen = en[0].isIntersecting; if (seen) start(); else stop(); }, { threshold: 0.2 }).observe(box);
        }
        document.addEventListener('visibilitychange', function () { if (document.hidden) stop(); else if (seen) start(); });
        box.addEventListener('keydown', function (e) {
            if (e.key !== 'ArrowLeft' && e.key !== 'ArrowRight') return;
            go(i + (e.key === 'ArrowRight' ? 1 : -1) * (rtl ? -1 : 1)); start();
        });
        var x0 = null;
        box.addEventListener('touchstart', function (e) { x0 = e.touches[0].clientX; stop(); }, { passive: true });
        box.addEventListener('touchend', function (e) {
            if (x0 !== null) { var dx = e.changedTouches[0].clientX - x0; if (Math.abs(dx) > 40) go(i + (dx < 0 ? 1 : -1) * (rtl ? -1 : 1)); }
            x0 = null; start();
        }, { passive: true });
        start();
    });

    document.querySelectorAll('[data-pb-spot]').forEach(function (dot) {
        dot.addEventListener('click', function (e) {
            e.stopPropagation();
            var card = dot.nextElementSibling;
            var open = card.hidden;
            document.querySelectorAll('.pb-spot-card').forEach(function (c) { c.hidden = true; });
            document.querySelectorAll('[data-pb-spot]').forEach(function (d) { d.setAttribute('aria-expanded', 'false'); });
            card.hidden = !open;
            dot.setAttribute('aria-expanded', open ? 'true' : 'false');
        });
    });
    document.addEventListener('click', function (e) {
        if (!e.target.closest('.pb-spot')) document.querySelectorAll('.pb-spot-card').forEach(function (c) { c.hidden = true; });
    });
})();

// ---------------------------------------------------------------- v1.9 favourites (account / visitor cookie) and product comparison (this browser)
(function () {
    'use strict';
    const csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
    document.addEventListener('submit', function (e) {
        const form = e.target.closest('[data-wish-form]');
        if (!form || !window.fetch) return;
        e.preventDefault();
        const btn = form.querySelector('[data-wish-btn]');
        btn.disabled = true;
        fetch(form.action, { method: 'POST', body: new FormData(form), headers: { 'X-CSRF-Token': csrf, 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (res) {
                if (!res || !res.ok) return;
                const id = form.querySelector('[name=product_id]').value;
                document.querySelectorAll('[data-wish-form]').forEach(function (f) {
                    if (f.querySelector('[name=product_id]').value !== id) return;
                    const b = f.querySelector('[data-wish-btn]');
                    b.classList.toggle('is-on', res.in);
                    b.setAttribute('aria-pressed', res.in ? 'true' : 'false');
                    const icon = b.querySelector('i');
                    icon.className = 'bi ' + (res.in ? 'bi-heart-fill' : 'bi-heart');
                    const label = b.querySelector('span[data-on]');
                    if (label) label.textContent = label.getAttribute(res.in ? 'data-on' : 'data-off');
                });
                document.querySelectorAll('[data-wish-count]').forEach(function (c) { c.textContent = String(res.count); c.classList.toggle('d-none', res.count === 0); });
            })
            .catch(function () { form.submit(); })
            .finally(function () { btn.disabled = false; });
    });

    // comparison: up to 4 product ids kept in this browser only
    const bar = document.querySelector('[data-compare-bar]');
    if (!bar) return;
    const KEY = 'bwa_compare';
    const max = parseInt(bar.getAttribute('data-max') || '4', 10);
    const read = function () { try { return (JSON.parse(localStorage.getItem(KEY) || '[]') || []).filter(function (x) { return /^\d+$/.test(String(x)); }).map(String).slice(0, max); } catch (e) { return []; } };
    const write = function (ids) { try { localStorage.setItem(KEY, JSON.stringify(ids)); } catch (e) { /* private mode */ } };
    const url = function (ids) { return bar.getAttribute('data-url') + '?ids=' + ids.join(','); };
    const onCompare = /\/compare$/.test(location.pathname);
    const render = function () {
        const ids = read();
        const text = bar.querySelector('[data-compare-text]');
        text.textContent = (ids.length === 1 ? text.getAttribute('data-one') : text.getAttribute('data-many')).replace(':n', String(ids.length));
        bar.querySelector('[data-compare-go]').href = url(ids);
        bar.hidden = ids.length === 0 || onCompare;
        document.querySelectorAll('[data-compare-add]').forEach(function (b) {
            const on = ids.indexOf(b.getAttribute('data-compare-add')) !== -1;
            b.classList.toggle('is-on', on);
            b.querySelector('span').textContent = b.getAttribute(on ? 'data-on' : 'data-off');
        });
    };
    document.addEventListener('click', function (e) {
        const add = e.target.closest('[data-compare-add]');
        if (add) {
            let ids = read();
            const id = add.getAttribute('data-compare-add');
            if (ids.indexOf(id) !== -1) ids = ids.filter(function (x) { return x !== id; });
            else if (ids.length >= max) { alert(bar.getAttribute('data-full')); return; }
            else ids.push(id);
            write(ids);
            render();
            return;
        }
        const all = e.target.closest('[data-compare-all]');
        if (all) { const ids = all.getAttribute('data-compare-all').split(',').filter(Boolean).slice(0, max); write(ids); location.href = url(ids); return; }
        const rm = e.target.closest('[data-compare-remove]');
        if (rm) { const ids = read().filter(function (x) { return x !== rm.getAttribute('data-compare-remove'); }); write(ids); location.href = url(ids); return; }
        if (e.target.closest('[data-compare-clear]')) { write([]); render(); }
    });
    // the comparison page is the source of truth for its own list (shared links work too)
    if (onCompare) {
        const q = new URLSearchParams(location.search).get('ids');
        if (q !== null) write(q.split(',').filter(function (x) { return /^\d+$/.test(x); }).slice(0, max));
    }
    render();
})();

// ---------------------------------------------------------------- v2.1 animations: scroll reveal, photos fading in
(function () {
    'use strict';
    const body = document.body;
    if (!body || !body.classList.contains('motion-on') || (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches)) return;
    // photos: soft fade-in once loaded (shimmer while waiting)
    document.querySelectorAll('.art-wall img').forEach(function (img) {
        if (img.complete && img.naturalWidth > 0) return;
        img.classList.add('img-wait');
        const done = function () { img.classList.remove('img-wait'); };
        img.addEventListener('load', done, { once: true });
        img.addEventListener('error', done, { once: true });
        setTimeout(done, 6000); // never stay hidden
    });
    if (!('IntersectionObserver' in window)) return;
    // elements appear when they enter the screen (cards in a grid one after the other)
    const targets = document.querySelectorAll('.product-card, .post-card, .category-tile, .section-head, .pb-tile, .insp-tile, .collection-tile, .review-card, .feature-item, .pb-section > .container > h2');
    const io = new IntersectionObserver(function (entries) {
        entries.forEach(function (en) {
            if (en.isIntersecting) { en.target.classList.add('is-in'); io.unobserve(en.target); }
        });
    }, { rootMargin: '0px 0px -8% 0px', threshold: 0.08 });
    const vh = window.innerHeight;
    targets.forEach(function (el) {
        if (el.getBoundingClientRect().top < vh * 0.92) return; // already visible on arrival: no flash
        // never inside horizontal scrollers, sliders, carousels or tabs (they could stay hidden)
        if (el.closest('[class*="scroller"], [class*="carousel"], [class*="slider"], [class*="track"], .tab-pane, .pb-tabs, [data-tabs], [hidden]')) return;
        const item = el.parentElement && /\bcol/.test(el.parentElement.className) ? el.parentElement : el;
        const index = item.parentElement ? Array.prototype.indexOf.call(item.parentElement.children, item) : 0;
        el.style.setProperty('--rv-delay', (Math.min(index % 4, 3) * 0.08) + 's');
        el.classList.add('rv');
        io.observe(el);
    });
})();

/* v2.6 widgets: countdown bar, recent purchases notice, coupon tab, basket reminder in the tab title, reading progress */
(function () {
    'use strict';
    var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var ss = {
        get: function (k) { try { return window.sessionStorage.getItem(k); } catch (e) { return null; } },
        set: function (k, v) { try { window.sessionStorage.setItem(k, v); } catch (e) { /* private mode */ } }
    };

    // countdown: server time as the reference, so a wrong clock on the phone does not change the end
    var bar = document.querySelector('[data-cd-bar]');
    if (bar) {
        var end = parseInt(bar.getAttribute('data-cd-bar'), 10) * 1000;
        var skew = parseInt(bar.getAttribute('data-now'), 10) * 1000 - Date.now();
        var cells = {};
        bar.querySelectorAll('[data-cd]').forEach(function (c) { cells[c.getAttribute('data-cd')] = c; });
        var pad = function (n) { return (n < 10 ? '0' : '') + n; };
        var tick = function () {
            var left = Math.floor((end - (Date.now() + skew)) / 1000);
            if (left <= 0) { bar.remove(); clearInterval(timer); return; }
            var v = { d: Math.floor(left / 86400), h: Math.floor(left % 86400 / 3600), m: Math.floor(left % 3600 / 60), s: left % 60 };
            Object.keys(cells).forEach(function (k) { cells[k].textContent = pad(v[k]); });
        };
        var timer = setInterval(tick, 1000);
        tick();
    }

    // recent purchases (real orders): a few notices per visit, closable for the whole visit
    var toast = document.querySelector('[data-sales]');
    if (toast && ss.get('bwa_sales_off') !== '1') {
        var sales = [];
        try { sales = JSON.parse(toast.getAttribute('data-sales')) || []; } catch (e) { sales = []; }
        var cfg = { first: 9, show: 7, gap: 18, max: 3 };
        try { var c2 = JSON.parse(toast.getAttribute('data-sales-config') || '{}'); Object.keys(cfg).forEach(function (k) { if (typeof c2[k] === 'number') cfg[k] = c2[k]; }); } catch (e) { /* defaults */ }
        var i = parseInt(ss.get('bwa_sales_i') || '0', 10) || 0;
        var shown = 0;
        var link = toast.querySelector('[data-st-link]');
        var img = toast.querySelector('[data-st-img]');
        var hideT = null;
        var next = function () {
            if (!sales.length || shown >= cfg.max || ss.get('bwa_sales_off') === '1') return;
            var s = sales[i % sales.length];
            i++; shown++;
            ss.set('bwa_sales_i', String(i));
            link.href = s.url;
            if (s.image) { img.src = s.image; img.hidden = false; } else { img.hidden = true; }
            var meta = toast.querySelector('[data-st-meta]');
            var parts = [s.ago, s.via].filter(function (x) { return x; });
            meta.hidden = !parts.length;
            toast.querySelector('[data-st-line]').textContent = s.city ? toast.getAttribute('data-tpl-city').replace(':city', s.city) : toast.getAttribute('data-tpl');
            toast.querySelector('[data-st-title]').textContent = s.title;
            toast.querySelector('[data-st-ago]').textContent = parts.join(' · ');
            toast.hidden = false;
            requestAnimationFrame(function () { toast.classList.add('is-in'); });
            hideT = setTimeout(function () {
                toast.classList.remove('is-in');
                setTimeout(function () { toast.hidden = true; setTimeout(next, cfg.gap * 1000); }, reduce ? 0 : 400);
            }, cfg.show * 1000);
        };
        toast.querySelector('[data-st-close]').addEventListener('click', function () {
            clearTimeout(hideT);
            toast.hidden = true;
            ss.set('bwa_sales_off', '1');
        });
        setTimeout(next, cfg.first * 1000);
    }

    // coupon tab
    var tab = document.querySelector('[data-coupon-tab]');
    if (tab) {
        var panel = tab.querySelector('.ct-panel');
        var handle = tab.querySelector('.ct-handle');
        tab.querySelectorAll('[data-coupon-toggle]').forEach(function (b) {
            b.addEventListener('click', function () {
                var open = panel.hidden;
                panel.hidden = !open;
                tab.classList.toggle('is-open', open);
                handle.setAttribute('aria-expanded', open ? 'true' : 'false');
                if (!open) handle.focus();
            });
        });
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && !panel.hidden) { panel.hidden = true; tab.classList.remove('is-open'); handle.setAttribute('aria-expanded', 'false'); handle.focus(); }
        });
    }

    // basket reminder in the browser tab title while the visitor looks at another tab
    var rem = document.querySelector('[data-cart-reminder]');
    if (rem) {
        var original = document.title;
        document.addEventListener('visibilitychange', function () {
            var badge = document.querySelector('[data-cart-count]');
            var n = badge ? parseInt(badge.textContent, 10) || 0 : 0;
            document.title = document.hidden && n > 0 ? rem.getAttribute('data-cart-reminder').replace(':n', String(n)) : original;
        });
    }

    // reading progress (blog articles)
    var prog = document.querySelector('[data-reading-progress]');
    var art = document.querySelector('[data-reading-body]');
    if (prog && art) {
        var upd = function () {
            var r = art.getBoundingClientRect();
            var total = r.height - window.innerHeight;
            var pct = total <= 0 ? (r.top < 0 ? 100 : 0) : Math.min(100, Math.max(0, -r.top / total * 100));
            prog.style.transform = 'scaleX(' + (pct / 100) + ')';
            prog.parentNode.setAttribute('aria-valuenow', String(Math.round(pct)));
        };
        window.addEventListener('scroll', upd, { passive: true });
        window.addEventListener('resize', upd);
        upd();
    }
})();

/* v2.7 live chat (visitor): short polling, every message shown as text */
(function () {
    'use strict';
    var box = document.querySelector('[data-chat]');
    if (!box) return;
    var csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
    var panel = box.querySelector('.chat-panel');
    var fab = box.querySelector('.chat-fab');
    var body = box.querySelector('[data-chat-body]');
    var form = box.querySelector('[data-chat-form]');
    var input = form.querySelector('textarea[name="message"]');
    var badge = box.querySelector('[data-chat-badge]');
    var err = box.querySelector('[data-chat-error]');
    var intro = box.querySelector('[data-chat-intro]');
    var statusEl = box.querySelector('[data-chat-status]');
    var statusText = box.querySelector('[data-chat-status-text]');
    var offline = box.querySelector('[data-chat-offline]');
    var started = box.getAttribute('data-started') === '1';
    var lastId = 0;
    var timer = null;
    var busy = false;
    var isOpen = function () { return !panel.hidden; };

    var add = function (m) {
        if (m.id <= lastId) return;
        lastId = m.id;
        var row = document.createElement('div');
        row.className = 'chat-msg ' + (m.from === 'me' ? 'me' : (m.from === 'system' ? 'system' : 'them'));
        var t = document.createElement('span'); t.className = 'chat-text'; t.textContent = m.text;
        var time = document.createElement('time'); time.textContent = m.time;
        row.appendChild(t); row.appendChild(time);
        body.appendChild(row);
    };
    var setOnline = function (on) {
        statusEl.classList.toggle('is-online', !!on);
        statusText.textContent = box.getAttribute(on ? 'data-t-online' : 'data-t-offline');
        if (offline) offline.hidden = !!on;
    };
    var setUnread = function (n) {
        badge.textContent = String(n);
        badge.hidden = !(n > 0) || isOpen();
    };
    var apply = function (d) {
        if (!d || !d.ok) return;
        setOnline(d.online);
        if (d.started) { started = true; if (intro) intro.hidden = true; }
        var before = body.scrollHeight - body.scrollTop - body.clientHeight < 40;
        (d.messages || []).forEach(add);
        if (before || isOpen()) body.scrollTop = body.scrollHeight;
        setUnread(d.unread || 0);
    };
    var post = function (url, data) {
        data.append('after', String(lastId));
        return fetch(url, { method: 'POST', body: data, credentials: 'same-origin', headers: { 'X-CSRF-Token': csrf, 'Accept': 'application/json' } })
            .then(function (r) { return r.json().then(function (j) { return { status: r.status, data: j }; }); });
    };
    var poll = function () {
        if (busy || document.hidden || (!started && !isOpen())) { schedule(); return; }
        busy = true;
        var fd = new FormData();
        if (isOpen()) fd.append('open', '1');
        post(box.getAttribute('data-state-url'), fd).then(function (r) { apply(r.data); }).catch(function () { /* offline: retry later */ })
            .then(function () { busy = false; schedule(); });
    };
    var schedule = function () {
        clearTimeout(timer);
        timer = setTimeout(poll, isOpen() ? 4000 : 30000);
    };
    var toggle = function () {
        var open = panel.hidden;
        panel.hidden = !open;
        box.classList.toggle('is-open', open);
        fab.setAttribute('aria-expanded', open ? 'true' : 'false');
        if (open) {
            badge.hidden = true;
            setTimeout(function () { input.focus(); }, 50);
            poll();
        } else {
            fab.focus();
            schedule();
        }
    };
    box.querySelectorAll('[data-chat-toggle]').forEach(function (b) { b.addEventListener('click', toggle); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && isOpen()) toggle(); });
    input.addEventListener('keydown', function (e) {
        if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) { e.preventDefault(); form.requestSubmit ? form.requestSubmit() : form.dispatchEvent(new Event('submit', { cancelable: true })); }
    });
    input.addEventListener('input', function () { input.style.height = 'auto'; input.style.height = Math.min(input.scrollHeight, 120) + 'px'; });
    form.addEventListener('submit', function (e) {
        e.preventDefault();
        err.hidden = true;
        if (input.value.trim() === '') return;
        if (intro && !intro.hidden) {
            var missing = Array.prototype.filter.call(intro.querySelectorAll('[data-required]'), function (f) { return f.value.trim() === ''; });
            if (missing.length) { missing[0].focus(); missing[0].classList.add('is-invalid'); return; }
        }
        var fd = new FormData(form);
        fd.append('page', window.location.pathname);
        var btn = form.querySelector('.chat-send');
        btn.disabled = true;
        post(box.getAttribute('data-send-url'), fd).then(function (r) {
            if (r.status >= 400 || !r.data.ok) {
                err.textContent = (r.data && r.data.error) || box.getAttribute('data-t-error');
                err.hidden = false;
                return;
            }
            input.value = ''; input.style.height = 'auto';
            apply(r.data);
            body.scrollTop = body.scrollHeight;
        }).catch(function () {
            err.textContent = box.getAttribute('data-t-error');
            err.hidden = false;
        }).then(function () { btn.disabled = false; input.focus(); });
    });
    document.addEventListener('visibilitychange', function () { if (!document.hidden) poll(); });
    if (started) poll(); else schedule();
})();

/* v2.9 front-end admin bar: hide/show (remembered in this browser) and the "Analyse this page" check */
(function () {
    'use strict';
    var bar = document.querySelector('[data-adminbar]');
    if (!bar) return;
    var pill = document.querySelector('[data-ab-show]');
    function setHidden(h) {
        document.body.classList.toggle('ab-hidden', h);
        if (pill) pill.hidden = !h;
        try { if (h) localStorage.setItem('bwa-ab-hidden', '1'); else localStorage.removeItem('bwa-ab-hidden'); } catch (e) { /* storage blocked */ }
    }
    var startHidden = false;
    try { startHidden = localStorage.getItem('bwa-ab-hidden') === '1'; } catch (e) { startHidden = false; }
    if (startHidden) setHidden(true);
    var hideBtn = bar.querySelector('[data-ab-hide]');
    if (hideBtn) hideBtn.addEventListener('click', function () { setHidden(true); });
    if (pill) pill.addEventListener('click', function () { setHidden(false); });

    var panel = document.querySelector('[data-ab-seo-panel]');
    if (!panel) return;
    var t = function (k) { return panel.getAttribute('data-t-' + k) || ''; };
    function meta(sel, attr) { var el = document.querySelector(sel); return el ? (el.getAttribute(attr || 'content') || '').trim() : ''; }
    function analyse() {
        var checks = [];
        var add = function (key, state, detail) { checks.push({ key: key, state: state, detail: detail }); };
        var title = document.title.trim();
        add('title', title === '' ? 'bad' : (title.length >= 30 && title.length <= 65 ? 'good' : 'warn'), title === '' ? t('missing') : '« ' + title + ' » · ' + title.length + ' ' + t('chars'));
        var desc = meta('meta[name="description"]');
        add('desc', desc === '' ? 'bad' : (desc.length >= 70 && desc.length <= 160 ? 'good' : 'warn'), desc === '' ? t('missing') : desc.length + ' ' + t('chars'));
        var main = document.getElementById('main') || document.body;
        var h1 = main.querySelectorAll('h1').length;
        add('h1', h1 === 1 ? 'good' : (h1 === 0 ? 'bad' : 'warn'), String(h1));
        var imgs = Array.prototype.filter.call(main.querySelectorAll('img'), function (i) { return !i.closest('[aria-hidden="true"]'); });
        var noAlt = imgs.filter(function (i) { return !i.hasAttribute('alt'); }).length;
        add('alt', noAlt === 0 ? 'good' : (noAlt <= 2 ? 'warn' : 'bad'), noAlt + ' / ' + imgs.length);
        var canonical = meta('link[rel="canonical"]', 'href');
        add('canonical', canonical ? 'good' : 'warn', canonical || t('missing'));
        add('og', meta('meta[property="og:image"]') ? 'good' : 'warn', meta('meta[property="og:image"]') || t('missing'));
        var robots = meta('meta[name="robots"]').toLowerCase();
        add('noindex', robots.indexOf('noindex') === -1 ? 'good' : 'warn', robots || 'index, follow');
        var words = (main.innerText || '').trim().split(/\s+/).filter(Boolean).length;
        add('words', words >= 250 ? 'good' : (words >= 80 ? 'warn' : 'bad'), String(words));
        var lazy = imgs.slice(4).filter(function (i) { return i.getAttribute('loading') !== 'lazy'; }).length;
        add('lazy', lazy === 0 ? 'good' : 'warn', String(lazy));
        var internal = Array.prototype.filter.call(main.querySelectorAll('a[href]'), function (a) { return a.host === location.host; }).length;
        add('links', internal >= 3 ? 'good' : 'warn', String(internal));
        var nav = performance.getEntriesByType ? performance.getEntriesByType('navigation')[0] : null;
        if (nav && nav.domContentLoadedEventEnd > 0) {
            var ms = Math.round(nav.domContentLoadedEventEnd);
            add('load', ms < 1500 ? 'good' : (ms < 3000 ? 'warn' : 'bad'), (ms / 1000).toFixed(2) + ' s');
        }
        var dom = document.getElementsByTagName('*').length;
        add('dom', dom < 1500 ? 'good' : (dom < 3000 ? 'warn' : 'bad'), String(dom));
        return checks;
    }
    function render() {
        var list = panel.querySelector('[data-ab-list]');
        var checks = analyse();
        var pts = 0;
        list.innerHTML = '';
        checks.forEach(function (c) {
            pts += c.state === 'good' ? 1 : (c.state === 'warn' ? 0.5 : 0);
            var li = document.createElement('li');
            li.className = 'is-' + c.state;
            var icon = document.createElement('i');
            icon.className = 'bi ' + (c.state === 'good' ? 'bi-check-circle-fill' : (c.state === 'warn' ? 'bi-exclamation-circle-fill' : 'bi-x-circle-fill'));
            icon.setAttribute('aria-label', t(c.state));
            var box = document.createElement('div');
            var strong = document.createElement('strong'); strong.textContent = t(c.key);
            var small = document.createElement('small'); small.textContent = c.detail;
            box.appendChild(strong); box.appendChild(small);
            li.appendChild(icon); li.appendChild(box);
            list.appendChild(li);
        });
        var score = Math.round(pts / checks.length * 100);
        var sc = panel.querySelector('.ab-seo-score');
        sc.className = 'ab-seo-score ' + (score >= 80 ? 'is-good' : (score >= 50 ? 'is-warn' : 'is-bad'));
        panel.querySelector('[data-ab-score]').textContent = score;
    }
    document.querySelectorAll('[data-ab-seo]').forEach(function (b) {
        b.addEventListener('click', function () { render(); panel.hidden = false; });
    });
    var close = panel.querySelector('[data-ab-seo-close]');
    if (close) close.addEventListener('click', function () { panel.hidden = true; });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') panel.hidden = true; });
})();

/* v2.9 blocks: background video pause / play (paused from the start when the visitor prefers reduced motion) */
(function () {
    'use strict';
    var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    document.querySelectorAll('[data-pb-vtoggle]').forEach(function (btn) {
        var video = btn.parentNode.querySelector('video');
        if (!video) return;
        var icon = btn.querySelector('i');
        var sync = function () {
            var paused = video.paused;
            icon.className = 'bi ' + (paused ? 'bi-play-fill' : 'bi-pause-fill');
            btn.setAttribute('aria-label', btn.getAttribute(paused ? 'data-play' : 'data-pause'));
        };
        if (reduce) { video.removeAttribute('autoplay'); video.pause(); }
        video.addEventListener('play', sync);
        video.addEventListener('pause', sync);
        btn.addEventListener('click', function () { if (video.paused) video.play(); else video.pause(); });
        sync();
    });
})();

/* v2.9 widgets: accessibility menu, newsletter bar, smart header, image protection */
(function () {
    'use strict';
    var store = {
        get: function (k) { try { return localStorage.getItem(k); } catch (e) { return null; } },
        set: function (k, v) { try { if (v === null) localStorage.removeItem(k); else localStorage.setItem(k, v); } catch (e) { /* blocked */ } }
    };
    var root = document.documentElement;

    // accessibility (choices remembered in this browser)
    var panel = document.querySelector('[data-a11y-panel]');
    var a11y = { size: 0, contrast: false, links: false, still: false, readable: false };
    try { a11y = Object.assign(a11y, JSON.parse(store.get('bwa-a11y') || '{}')); } catch (e) { /* default */ }
    function applyA11y() {
        a11y.size = Math.max(-1, Math.min(3, a11y.size | 0));
        root.style.fontSize = a11y.size === 0 ? '' : (100 + a11y.size * 12.5) + '%';
        ['contrast', 'links', 'still', 'readable'].forEach(function (k) { root.classList.toggle('a11y-' + k, !!a11y[k]); });
        if (panel) {
            var out = panel.querySelector('[data-a11y-size]');
            if (out) out.textContent = (100 + a11y.size * 12.5) + ' %';
            panel.querySelectorAll('.a11y-opt').forEach(function (b) { b.setAttribute('aria-pressed', a11y[b.getAttribute('data-a11y')] ? 'true' : 'false'); });
        }
    }
    if (panel) {
        applyA11y();
        panel.addEventListener('click', function (e) {
            var b = e.target.closest('[data-a11y]');
            if (!b) return;
            e.stopPropagation();
            var k = b.getAttribute('data-a11y');
            if (k === 'bigger') a11y.size++;
            else if (k === 'smaller') a11y.size--;
            else if (k === 'reset') a11y = { size: 0, contrast: false, links: false, still: false, readable: false };
            else a11y[k] = !a11y[k];
            applyA11y();
            store.set('bwa-a11y', JSON.stringify(a11y));
        });
    }

    // newsletter bar: after 35 % of the page, not again for 30 days once closed or subscribed
    var bar = document.querySelector('[data-nl-bar]');
    if (bar) {
        var until = parseInt(store.get('bwa-nl-bar') || '0', 10);
        if (!until || Date.now() > until) {
            var shown = false;
            var onScroll = function () {
                var max = document.documentElement.scrollHeight - window.innerHeight;
                if (!shown && max > 0 && window.scrollY / max > 0.35) {
                    shown = true; bar.hidden = false;
                    window.removeEventListener('scroll', onScroll);
                }
            };
            window.addEventListener('scroll', onScroll, { passive: true });
            var dismiss = function () { bar.hidden = true; store.set('bwa-nl-bar', String(Date.now() + 30 * 86400000)); };
            bar.querySelector('[data-nl-close]').addEventListener('click', dismiss);
            var fb = bar.querySelector('[data-feedback]');
            if (fb && 'MutationObserver' in window) {
                new MutationObserver(function () {
                    if (fb.textContent.trim() !== '' && !fb.classList.contains('text-danger')) setTimeout(dismiss, 2500);
                }).observe(fb, { childList: true, characterData: true, subtree: true });
            }
        }
    }

    // smart header: hides while scrolling down, comes back when scrolling up
    if (document.body.classList.contains('smart-header')) {
        var header = document.querySelector('.site-header');
        var last = window.scrollY, ticking = false;
        if (header) {
            window.addEventListener('scroll', function () {
                if (ticking) return;
                ticking = true;
                requestAnimationFrame(function () {
                    var y = window.scrollY;
                    var open = header.querySelector('.show, [aria-expanded="true"]');
                    header.classList.toggle('hdr-hidden', !open && y > 220 && y > last + 4);
                    if (y < last - 4 || y <= 220) header.classList.remove('hdr-hidden');
                    last = y; ticking = false;
                });
            }, { passive: true });
        }
    }

    // image protection (discourages right-click / drag on catalogue images)
    if (document.body.classList.contains('img-protect')) {
        var guard = function (e) { if (e.target.tagName === 'IMG' && !e.target.closest('.bwa-adminbar')) e.preventDefault(); };
        document.addEventListener('contextmenu', guard);
        document.addEventListener('dragstart', guard);
    }
})();

// v3.0: product slider arrows, scroll reveal, floating basket
(function () {
    'use strict';
    document.querySelectorAll('[data-pslider]').forEach(function (s) {
        var track = s.querySelector('[data-pslider-track]');
        if (!track) { return; }
        var rtl = document.documentElement.dir === 'rtl';
        var step = function (dir) {
            var item = track.firstElementChild;
            var w = item ? item.getBoundingClientRect().width + 20 : track.clientWidth;
            track.scrollBy({ left: dir * w * (rtl ? -1 : 1), behavior: 'smooth' });
        };
        var prev = s.querySelector('[data-pslider-prev]');
        var next = s.querySelector('[data-pslider-next]');
        if (prev) { prev.addEventListener('click', function () { step(-1); }); }
        if (next) { next.addEventListener('click', function () { step(1); }); }
    });

    if (document.body.classList.contains('scroll-reveal') && 'IntersectionObserver' in window
        && !(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches)) {
        var targets = document.querySelectorAll('.theme-home > .pb-block:not(:first-child), main .section');
        var io = new IntersectionObserver(function (entries) {
            entries.forEach(function (en) {
                if (en.isIntersecting) { en.target.classList.add('sr-in'); io.unobserve(en.target); }
            });
        }, { rootMargin: '0px 0px -8% 0px' });
        targets.forEach(function (t) {
            if (t.getBoundingClientRect().top < window.innerHeight) { t.classList.add('sr-in'); } else { io.observe(t); }
        });
        document.documentElement.classList.add('sr-ready');
    }

    var fc = document.querySelector('[data-floating-cart]');
    if (fc) {
        var onScroll = function () { fc.hidden = window.scrollY < 600; };
        window.addEventListener('scroll', onScroll, { passive: true });
        onScroll();
    }
})();

// v3.1 widgets: page progress, WhatsApp greeting, help button, language suggestion
(function () {
    'use strict';
    var store = {
        get: function (k) { try { return window.localStorage.getItem(k); } catch (e) { return null; } },
        set: function (k, v) { try { window.localStorage.setItem(k, v); } catch (e) { /* storage blocked */ } },
        sget: function (k) { try { return window.sessionStorage.getItem(k); } catch (e) { return null; } },
        sset: function (k, v) { try { window.sessionStorage.setItem(k, v); } catch (e) { /* storage blocked */ } }
    };

    var bar = document.querySelector('[data-page-progress]');
    if (bar) {
        var tick = false;
        var paint = function () {
            tick = false;
            var h = document.documentElement.scrollHeight - window.innerHeight;
            var p = h > 0 ? Math.min(1, Math.max(0, window.scrollY / h)) : 0;
            bar.style.transform = 'scaleX(' + p + ')';
        };
        var ask = function () { if (!tick) { tick = true; window.requestAnimationFrame(paint); } };
        window.addEventListener('scroll', ask, { passive: true });
        window.addEventListener('resize', ask);
        paint();
    }

    var greet = document.querySelector('[data-wa-greeting]');
    if (greet && store.sget('bwa_wa_greet') !== '1') {
        window.setTimeout(function () {
            if (document.querySelector('#chat-panel:not([hidden])')) { return; }
            greet.hidden = false;
        }, 6000);
        var close = function () { greet.hidden = true; store.sset('bwa_wa_greet', '1'); };
        var btn = greet.querySelector('[data-wa-greeting-close]');
        if (btn) { btn.addEventListener('click', close); }
        var link = greet.querySelector('a');
        if (link) { link.addEventListener('click', function () { store.sset('bwa_wa_greet', '1'); window.setTimeout(function () { greet.hidden = true; }, 50); }); }
    }

    var help = document.querySelector('[data-help]');
    if (help) {
        var toggle = help.querySelector('[data-help-toggle]');
        var panel = help.querySelector('.help-panel');
        var setOpen = function (open) {
            panel.hidden = !open;
            toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
            toggle.innerHTML = open ? '<i class="bi bi-x-lg"></i>' : '<i class="bi bi-question-lg"></i>';
        };
        toggle.addEventListener('click', function (e) { e.stopPropagation(); setOpen(panel.hidden); });
        document.addEventListener('click', function (e) { if (!panel.hidden && !help.contains(e.target)) { setOpen(false); } });
        document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !panel.hidden) { setOpen(false); toggle.focus(); } });
    }

    var sug = document.querySelector('[data-lang-suggest]');
    if (sug && store.get('bwa_lang_suggest') !== '1') {
        var want = sug.getAttribute('data-lang-suggest');
        var langs = (navigator.languages && navigator.languages.length ? navigator.languages : [navigator.language || '']);
        var first = String(langs[0] || '').toLowerCase().slice(0, 2);
        if (first === want) {
            sug.hidden = false;
            var x = sug.querySelector('[data-lang-suggest-close]');
            if (x) { x.addEventListener('click', function () { sug.hidden = true; store.set('bwa_lang_suggest', '1'); }); }
        }
    }
})();

/* v3.2 live search suggestions under the header search box (keyboard: ↑ ↓ Enter Esc) */
(function () {
    'use strict';
    var form = document.querySelector('form.header-search[data-suggest]');
    if (!form || !window.fetch) return;
    var input = form.querySelector('input[name="q"]');
    if (!input) return;
    var box = document.createElement('div');
    box.className = 'search-suggest';
    box.id = 'search-suggest';
    box.setAttribute('role', 'listbox');
    box.hidden = true;
    document.body.appendChild(box);
    var timer = null, ctrl = null, active = -1, last = '', cache = {};

    function esc(s) { var d = document.createElement('div'); d.textContent = s == null ? '' : String(s); return d.innerHTML; }
    function place() {
        var r = form.getBoundingClientRect();
        box.style.top = (r.bottom + 6) + 'px';
        box.style.left = Math.max(8, r.left) + 'px';
        box.style.width = Math.min(r.width, window.innerWidth - 16) + 'px';
    }
    function options() { return box.querySelectorAll('[role="option"]'); }
    function close() { box.hidden = true; active = -1; input.setAttribute('aria-expanded', 'false'); input.removeAttribute('aria-activedescendant'); }
    function open() { place(); box.hidden = false; input.setAttribute('aria-expanded', 'true'); }
    function highlight(i) {
        var o = options();
        if (!o.length) return;
        active = (i + o.length) % o.length;
        o.forEach(function (el, k) { el.classList.toggle('is-active', k === active); el.setAttribute('aria-selected', k === active ? 'true' : 'false'); });
        input.setAttribute('aria-activedescendant', o[active].id);
        o[active].scrollIntoView({ block: 'nearest' });
    }
    function render(d) {
        var h = '', n = 0;
        if (d.categories && d.categories.length) {
            h += '<div class="ss-head">' + esc(form.getAttribute('data-l-categories')) + '</div>';
            d.categories.forEach(function (c) {
                h += '<a class="ss-cat" role="option" id="ss-o' + (n++) + '" href="' + esc(c.url) + '"><i class="bi bi-grid"></i><span>' + esc(c.name) + '</span><small>' + c.count + '</small></a>';
            });
        }
        if (d.products && d.products.length) {
            h += '<div class="ss-head">' + esc(form.getAttribute('data-l-products')) + '</div>';
            d.products.forEach(function (p) {
                h += '<a class="ss-item" role="option" id="ss-o' + (n++) + '" href="' + esc(p.url) + '">'
                    + (p.image ? '<img src="' + esc(p.image) + '" alt="" loading="lazy">' : '<span class="ss-ph">' + esc(p.title.charAt(0)) + '</span>')
                    + '<span class="ss-text"><span class="ss-title">' + esc(p.title) + '</span>' + (p.category ? '<small>' + esc(p.category) + '</small>' : '') + '</span>'
                    + '<span class="ss-price">' + (p.from ? '<small>' + esc(form.getAttribute('data-l-from')) + '</small> ' : '') + esc(p.price) + (p.was ? ' <del>' + esc(p.was) + '</del>' : '') + '</span></a>';
            });
            h += '<a class="ss-all" role="option" id="ss-o' + (n++) + '" href="' + esc(d.all_url) + '">' + esc(form.getAttribute('data-l-all').replace('%q%', d.q)) + ' (' + d.total + ') <i class="bi bi-arrow-right"></i></a>';
        } else {
            h += '<div class="ss-none">' + esc(form.getAttribute('data-l-none')) + '</div>';
        }
        box.innerHTML = h;
        active = -1;
        open();
    }
    function fetchFor(q) {
        if (cache[q]) { render(cache[q]); return; }
        if (ctrl && ctrl.abort) ctrl.abort();
        ctrl = window.AbortController ? new AbortController() : null;
        fetch(form.getAttribute('data-suggest') + '?q=' + encodeURIComponent(q), { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin', signal: ctrl ? ctrl.signal : undefined })
            .then(function (r) { return r.ok ? r.json() : null; })
            .then(function (d) { if (!d) return; cache[q] = d; if (input.value.trim() === q) render(d); })
            .catch(function () {});
    }
    input.addEventListener('input', function () {
        var q = input.value.trim();
        clearTimeout(timer);
        if (q.length < 2) { close(); last = q; return; }
        if (q === last && !box.hidden) return;
        last = q;
        timer = setTimeout(function () { fetchFor(q); }, 180);
    });
    input.addEventListener('focus', function () { var q = input.value.trim(); if (q.length >= 2 && cache[q]) render(cache[q]); });
    input.addEventListener('keydown', function (e) {
        if (box.hidden) { if (e.key === 'ArrowDown' && input.value.trim().length >= 2) { fetchFor(input.value.trim()); e.preventDefault(); } return; }
        if (e.key === 'ArrowDown') { highlight(active + 1); e.preventDefault(); }
        else if (e.key === 'ArrowUp') { highlight(active - 1); e.preventDefault(); }
        else if (e.key === 'Escape') { close(); }
        else if (e.key === 'Enter' && active >= 0) { var o = options()[active]; if (o) { e.preventDefault(); window.location.href = o.getAttribute('href'); } }
    });
    document.addEventListener('click', function (e) { if (!box.hidden && !box.contains(e.target) && !form.contains(e.target)) close(); });
    window.addEventListener('resize', function () { if (!box.hidden) place(); });
    window.addEventListener('scroll', function () { if (!box.hidden) place(); }, { passive: true });
})();

/* v3.3 checkout: Moroccan phone formatting + "remember my details on this device" (opt-in, stays in this browser only) */
(function () {
    'use strict';
    var form = document.querySelector('form[data-checkout]');
    if (!form) return;
    var phone = form.querySelector('input[name="phone"]');
    function fmt(v) {
        var d = v.replace(/[^\d+]/g, '');
        var m = d.match(/^(?:\+212|00212|212)?0?([5-7]\d{8})$/);
        return m ? ('0' + m[1]).replace(/^(\d{2})(\d{2})(\d{2})(\d{2})(\d{2})$/, '$1 $2 $3 $4 $5') : null;
    }
    if (phone) {
        phone.addEventListener('blur', function () {
            var f = fmt(phone.value);
            if (f) { phone.value = f; phone.classList.remove('is-warning'); }
            else if (phone.value.trim() !== '') { phone.classList.add('is-warning'); }
        });
    }
    var box = form.querySelector('[data-remember-box]');
    if (!box) return;
    var KEY = 'bwa_checkout_details';
    var FIELDS = ['full_name', 'phone', 'email', 'city', 'address', 'postal_code'];
    var cb = box.querySelector('[data-remember-details]');
    var store = { get: function () { try { return JSON.parse(localStorage.getItem(KEY) || 'null'); } catch (e) { return null; } },
        set: function (v) { try { localStorage.setItem(KEY, JSON.stringify(v)); } catch (e) {} },
        del: function () { try { localStorage.removeItem(KEY); } catch (e) {} } };
    var saved = store.get();
    if (saved && typeof saved === 'object') {
        var filled = false;
        FIELDS.forEach(function (n) {
            var el = form.querySelector('[name="' + n + '"]');
            if (el && !el.readOnly && el.value.trim() === '' && typeof saved[n] === 'string' && saved[n] !== '') { el.value = saved[n].slice(0, 255); filled = true; }
        });
        cb.checked = true;
        if (filled) {
            var note = document.createElement('div');
            note.className = 'alert alert-info small py-2 d-flex justify-content-between align-items-center gap-2';
            note.setAttribute('data-remember-note', '');
            var t = document.createElement('span'); t.textContent = box.getAttribute('data-l-filled');
            var b = document.createElement('button'); b.type = 'button'; b.className = 'btn btn-link btn-sm p-0'; b.textContent = box.getAttribute('data-l-forget');
            b.addEventListener('click', function () {
                store.del(); cb.checked = false;
                FIELDS.forEach(function (n) { var el = form.querySelector('[name="' + n + '"]'); if (el && !el.readOnly) el.value = ''; });
                note.remove();
            });
            note.appendChild(t); note.appendChild(b);
            form.insertBefore(note, form.firstElementChild);
            var city = form.querySelector('[name="city"]');
            if (city) city.dispatchEvent(new Event('change', { bubbles: true }));
        }
    }
    form.addEventListener('submit', function () {
        if (cb.checked) {
            var v = {};
            FIELDS.forEach(function (n) { var el = form.querySelector('[name="' + n + '"]'); if (el) v[n] = el.value.trim().slice(0, 255); });
            store.set(v);
        } else { store.del(); }
    });
})();

/* v3.3 back-in-stock form without page reload */
(function () {
    'use strict';
    document.addEventListener('submit', function (e) {
        var form = e.target.closest('[data-stock-alert]');
        if (!form || !window.fetch || !window.FormData) return;
        e.preventDefault();
        var btn = form.querySelector('button[type="submit"]');
        if (btn) btn.disabled = true;
        fetch(form.action, { method: 'POST', body: new FormData(form), headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }, credentials: 'same-origin' })
            .then(function (r) { return r.json().catch(function () { return { ok: false }; }); })
            .then(function (d) {
                var msg = form.querySelector('[data-stock-msg]');
                if (!msg) { msg = document.createElement('div'); msg.setAttribute('data-stock-msg', ''); msg.setAttribute('role', 'status'); form.appendChild(msg); }
                msg.className = 'small mt-2 ' + (d.ok ? 'text-success' : 'text-danger');
                msg.textContent = d.message || '';
                if (d.ok) { var g = form.querySelector('.input-group'); if (g) g.hidden = true; }
            })
            .catch(function () {})
            .then(function () { if (btn) btn.disabled = false; });
    });
})();
