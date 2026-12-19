# Test results

Environment: PHP 8.x built-in server with a router that copies the `.htaccess` rules, MariaDB, and Chromium through Playwright. The site was installed fresh with the web installer.

Payment gateways and MegaOTT were replaced by `tests/mock-server.php`, a fake server built from the documented request and response formats:
- NOWPayments: `POST /invoice`, `GET /payment/{id}`, and the `x-nowpayments-sig` HMAC-SHA512 signature over the body with keys sorted.
- BTCPay Greenfield: `POST /stores/{id}/invoices`, `GET /invoices/{id}`, and the `BTCPay-Sig` header (`sha256=` HMAC).
- MegaOTT v1: `/user`, `/packages`, `/subscriptions`, `/subscriptions/by-username`, `/subscriptions/{id}`, and the `/extend` route.

**Nothing was tested against real NOWPayments, BTCPay or MegaOTT accounts.**

`node tests/e2e.js http://127.0.0.1:8090 http://127.0.0.1:8091 <shots>` → **93 passed, 0 failed** (includes the MegaOTT URL save regression check)

Covered:
- **Registration and referrals:** register, log in, log out; a referral link connects the new customer; 30 days are credited once, on the friend's first paid order only.
- **NOWPayments:** invoice created and the customer redirected; the success URL alone does not activate; an IPN with a bad signature is rejected; a signed IPN and a duplicate IPN produce exactly one job; one MegaOTT line is created; credentials are stored encrypted; the referral is credited.
- **Customer panel:** order page shows activation; credentials are masked, revealed on request, and the M3U link is built.
- **BTCPay renewal:** renews the selected account; a webhook with a bad signature is rejected; a redelivered webhook is ignored; extend is called once; the expiry moves; no extra account is created.
- **Timeouts:**
  - A create that times out (MegaOTT 502 after it created the line) is reconciled by username through cron, with no duplicate line.
  - An extend that times out (504 after it extended) is confirmed by comparing the expiry, with no second extend.
- **Manual wallet:** addresses are shown; submitting a TXID sets *awaiting review*; admin confirmation with a reason activates the order and writes an audit entry.
- **Isolation between customers:** another customer gets 404 on an order page and its status JSON, and on a credential reveal. A reveal without a CSRF token is refused (419). A customer cannot open the admin panel or renew another customer's account.
- **Admin:**
  - All 18 admin screens load with no errors.
  - Secrets never appear in the settings HTML.
  - MegaOTT "Test connection" shows the credit balance.
  - Blog editor: Markdown is rendered and HTML is escaped.
- **SEO:** 11 public pages each have a title, a description longer than 40 characters, a canonical URL and exactly one H1. The sitemap includes the new post; BlogPosting and FAQ schema are present.
- **Contact and mobile:** the contact form works. On iPhone 13 there is no sideways scroll on 3 public and 5 account pages, and the mobile menu opens.
- **Errors:** no JavaScript errors; no PHP warnings, notices or uncaught errors.

Not tested here: real Apache/LiteSpeed with `.htaccess`, real cPanel cron, real email delivery, live gateways and MegaOTT.

## BTCPay one-click connect

`node tests/btcpay-connect.js …` → **14 passed, 0 failed**.

The test follows the authorize redirect and checks that only 4 permissions are requested. The fake BTCPay "Authorize" form posts back to the site. The test then checks that the key is saved encrypted, the store is picked, and the webhook is created with the right URL and events. It also checks:
- the secrets are never shown on the page;
- the callback link works only once, and a forged callback is refused;
- with several stores, the store picker appears;
- Disconnect revokes the key.

The authorize URL, the callback form fields (`apiKey`, `permissions[]`), `GET /api/v1/stores`, `POST /api/v1/stores/{id}/webhooks` and `DELETE /api/v1/api-keys/current` follow BTCPay's published swagger. **They were not tried against a real BTCPay server.**

## NOWPayments connect

`node tests/nowpayments-connect.js …` → **10 passed, 0 failed**.

The test checks:
- the link to the dashboard;
- a wrong key is rejected and nothing is saved;
- a valid key, checked live with `GET /merchant/coins`, saves the key and secret encrypted and enables the method;
- the coin list is shown and the secrets are never printed;
- Test connection and Disconnect work.

This ran against the fake server. **The real NOWPayments API was not called.**

## Page builder, analytics, reports and promo codes

`node tests/site-builder.js http://127.0.0.1:8090 <shots>` → **83 passed, 0 failed**. Covers:
- Database migration from the previous version (new tables created, existing data kept, home page seeded once).
- Builder: open, click-to-edit in the preview, edit text, add/duplicate/hide/delete/drag sections, repeaters, undo/redo, image upload and media library, device preview, draft vs publish, revision restore, per-page SEO, new custom pages, sitemap entries.
- Safety: HTML typed into fields is escaped, `javascript:` links dropped, non-image uploads refused, `uploads/` blocks scripts, customers get 403 on builder and exports, builder save without a CSRF token returns 419.
- Analytics: page views, sessions, new vs returning, UTM/search/social sources, bots and admins not counted, Do-Not-Track respected when turned on, the visit-time beacon signature, live visitors, order attributed to the traffic source, CSV exports with formula injection neutralised.
- Promo codes: percent and fixed, plan limits, once per customer, usage counted only after payment.

After these changes the earlier suites were rerun: e2e **93/93**, BTCPay connect **14/14**, NOWPayments connect **10/10**. Bugs found while testing: CSRF failures on JSON requests redirected instead of returning 419 (fixed), a test-only wallet seed was not restored between runs (fixed), chart date labels could overlap (fixed).

Not tested: real payment gateways, real MegaOTT, Cloudflare country headers, real cPanel hosting.

## Customer portal (dashboard, accounts, apps, billing, gifts, tickets)

`node tests/portal.js http://127.0.0.1:8090 <shots>` → **59 passed, 0 failed**. Covers:
- New customer lands on the dashboard; greeting, 4 status cards, “No active subscription”, action cards, empty states, sidebar cards, dismissible notice (re-shown when the text changes).
- Light/dark theme remembered, collapsible sidebar on desktop, drawer on a phone, no sideways scrolling on any portal page on a phone.
- Plans & Billing: one card per plan, savings with monthly price, no auto-renewal notes, what's included, secure payment, crypto guides; new / renew / gift modes.
- Gifts: no code before payment; one code even with a duplicate payment event; buyer gets no account; receiver redeems for a new account (zero-amount order through the normal queue); code cannot be reused; **8 simultaneous redemptions → exactly one wins**; gift redemption earns no referral days; refunding an unused gift cancels its code; admin list hides full codes.
- Referral code entry: own code refused, friend's code saved before the first purchase.
- Tickets: category, escaped subject, other customers get 404, staff reply → “answered” + “New reply” on the dashboard, internal notes hidden from the customer, customer reply reopens, customer can close.
- Admin → Customer portal: saves version, downloader code and a new device; `javascript:` links dropped; QR code rendered; Start Watching locked without an active account.

After these changes the other suites were rerun: e2e **93/93**, site builder **83/83**, BTCPay connect **14/14**, NOWPayments connect **10/10**. Bug found while testing: a dismissed notice reappeared because CSS overrode `hidden` (fixed).
