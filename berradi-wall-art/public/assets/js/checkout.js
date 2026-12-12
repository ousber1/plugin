/* BERRADI WALL ART — cart & checkout interactions (progressive enhancement: every form also works without JS) */
(function () {
    'use strict';
    const debounce = (fn, ms) => { let h; return (...a) => { clearTimeout(h); h = setTimeout(() => fn(...a), ms); }; };

    document.addEventListener('DOMContentLoaded', function () {
        // cart: submit the quantity form shortly after a change
        document.querySelectorAll('form[data-autosubmit-qty]').forEach(function (form) {
            const submit = debounce(() => form.submit(), 600);
            form.querySelector('input[name="quantity"]').addEventListener('change', submit);
        });

        // v3.8 cart gift wrap (and any small form): submit when a box is ticked
        document.querySelectorAll('form[data-autosubmit-change]').forEach(function (form) {
            form.addEventListener('change', () => form.submit());
        });

        // v3.8 checkout: city shortcuts and the step bar that follows the sections
        document.querySelectorAll('[data-city-chip]').forEach(function (chip) {
            chip.addEventListener('click', function () {
                const f = document.querySelector('[data-city]');
                if (!f) return;
                f.value = chip.getAttribute('data-city-chip');
                f.dispatchEvent(new Event('change', { bubbles: true }));
                document.querySelectorAll('[data-city-chip]').forEach(c => c.classList.toggle('active', c === chip));
            });
        });
        const steps = document.querySelectorAll('[data-step-link]');
        if (steps.length && 'IntersectionObserver' in window) {
            const io = new IntersectionObserver(function (entries) {
                entries.forEach(function (en) {
                    if (!en.isIntersecting) return;
                    const id = en.target.id;
                    let reached = true;
                    steps.forEach(function (s) {
                        const on = s.getAttribute('data-step-link') === id;
                        s.classList.toggle('is-current', on);
                        s.classList.toggle('is-done', reached && !on && s.getAttribute('data-step-link') !== '');
                        if (on) reached = false;
                    });
                });
            }, { rootMargin: '-30% 0px -60% 0px' });
            steps.forEach(function (s) { const t = s.getAttribute('data-step-link') && document.getElementById(s.getAttribute('data-step-link')); if (t) io.observe(t); });
        }

        // live shipping / totals for a city (cart estimator and checkout city field)
        function liveTotals(url, city) {
            if (!city || city.length < 2 || typeof window.bwaFetch !== 'function') return;
            window.bwaFetch(url, { method: 'POST', body: { city: city } }).then(function (d) {
                const box = document.querySelector('[data-totals]');
                if (!box) return;
                const set = (sel, v) => { const el = box.querySelector(sel); if (el) el.textContent = v; };
                set('[data-total-shipping]', d.shipping);
                set('[data-total-tax]', d.tax);
                set('[data-total-grand]', d.total);
                if (d.to_pay) set('[data-total-to-pay]', d.to_pay);
                let est = box.querySelector('[data-total-estimate]');
                if (!est && d.estimate) {
                    est = document.createElement('p');
                    est.className = 'small text-muted-bwa mb-0';
                    est.setAttribute('data-total-estimate', '');
                    box.appendChild(est);
                }
                if (est) est.textContent = d.estimate;
                let hint = box.querySelector('[data-free-hint]');
                if (!hint && d.free_hint) {
                    hint = document.createElement('p');
                    hint.className = 'small text-gold mb-0';
                    hint.setAttribute('data-free-hint', '');
                    box.appendChild(hint);
                }
                if (hint) hint.textContent = d.free_hint;
            }).catch(function () { /* the page still shows server totals on submit */ });
        }

        const estimator = document.querySelector('form[data-shipping-estimator]');
        if (estimator) {
            const input = estimator.querySelector('input[name="city"]');
            input.addEventListener('change', () => liveTotals(estimator.getAttribute('data-url'), input.value));
            estimator.addEventListener('submit', function (e) { e.preventDefault(); liveTotals(estimator.getAttribute('data-url'), input.value); });
        }

        const checkout = document.querySelector('form[data-checkout]');
        if (checkout) {
            const url = checkout.getAttribute('data-shipping-url');
            const city = checkout.querySelector('[data-city]');
            const totalsUrl = checkout.getAttribute('data-totals-url');
            // v2.5 totals for the city AND the payment method (charge / discount), methods offered in that city
            function refresh() {
                if (!totalsUrl || typeof window.bwaFetch !== 'function') { if (city) liveTotals(url, city.value); return; }
                const picked = checkout.querySelector('input[name="payment_method"]:checked');
                window.bwaFetch(totalsUrl, { method: 'POST', body: { city: city ? city.value : '', payment_method: picked ? picked.value : '' } }).then(function (d) {
                    const box = document.querySelector('[data-totals]');
                    if (box && d.html) box.innerHTML = d.html;
                    if (!Array.isArray(d.methods)) return;
                    let changed = false;
                    checkout.querySelectorAll('[data-payment-option]').forEach(function (opt) {
                        const on = d.methods.indexOf(opt.getAttribute('data-payment-option')) !== -1;
                        if (opt.classList.contains('d-none') === on) changed = true;
                        opt.classList.toggle('d-none', !on);
                        const radio = opt.querySelector('input');
                        if (radio) { radio.disabled = !on; radio.checked = d.selected === radio.value; }
                    });
                    const none = checkout.querySelector('[data-no-payment]');
                    if (none) none.classList.toggle('d-none', d.methods.length > 0);
                    const note = checkout.querySelector('[data-payment-changed]');
                    if (note && changed) note.classList.remove('d-none');
                }).catch(function () { /* totals are recalculated on the server when the order is placed */ });
            }
            if (city) city.addEventListener('change', refresh);
            checkout.querySelectorAll('input[name="payment_method"]').forEach(r => r.addEventListener('change', refresh));

            // fill the form from a saved address
            checkout.querySelectorAll('[data-fill-address]').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    let a = {};
                    try { a = JSON.parse(btn.getAttribute('data-fill-address')); } catch (e) { return; }
                    Object.entries(a).forEach(([k, v]) => { const f = checkout.querySelector('[name="' + k + '"]'); if (f) f.value = v || ''; });
                    checkout.querySelectorAll('[data-fill-address]').forEach(b => b.classList.toggle('active', b === btn));
                    if (city) refresh();
                });
            });

            // v2.2 gift wrap: saved on the cart, totals refreshed
            const wrap = checkout.querySelector('[data-gift-wrap]');
            if (wrap && typeof window.bwaFetch === 'function') {
                wrap.addEventListener('change', function () {
                    const cityField = checkout.querySelector('[data-city]');
                    window.bwaFetch(wrap.getAttribute('data-url'), { method: 'POST', body: { on: wrap.checked ? 1 : 0, city: cityField ? cityField.value : '' } })
                        .then(function (d) { const box = document.querySelector('[data-totals]'); if (box && d.html) box.innerHTML = d.html; refresh(); })
                        .catch(function () { /* totals are recalculated on the server when the order is placed */ });
                });
                // the gift switch turned off: no gift wrap
                const giftSwitch = checkout.querySelector('#is_gift');
                if (giftSwitch) giftSwitch.addEventListener('change', function () { if (!giftSwitch.checked && wrap.checked) { wrap.checked = false; wrap.dispatchEvent(new Event('change')); } });
            }

            // optional account creation fields
            checkout.querySelectorAll('[data-toggle-target]').forEach(function (cb) {
                const target = document.querySelector(cb.getAttribute('data-toggle-target'));
                cb.addEventListener('change', () => target && target.classList.toggle('d-none', !cb.checked));
            });
        }
    });
})();
