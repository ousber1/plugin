# BERRADI WALL ART

E-commerce and business management system for a Moroccan printing workshop: decorative wall art (canvas,
framed photos, posters, multi-panel), personalised gifts (mugs, bottles, t-shirts, cushions, puzzles, notebooks…)
and CO2-laser products (engraving and cutting: wood, acrylic, leather) — from the online shop, the photo builder
and gift personalisation to artwork proofs, production, stock, invoices, payments and reports.

Built for **ordinary cPanel shared hosting**: PHP 8.2–8.4, MySQL 5.7+/MariaDB 10.4+, Apache.
No Node, Docker, Redis, queue workers or SSH required — a cron job every 15 minutes is enough.

* **Stack**: PHP (custom lightweight MVC), PDO, Bootstrap 5 (LTR + RTL), vanilla ES6, Chart.js, Cropper.js, Dompdf, PHPMailer
* **Languages**: French (LTR) and Arabic (RTL), storefront, back office, e-mails and PDFs · **Currency**: MAD / DH
* **Brand palette**: `#171717` · `#C6A66B` · `#F8F7F4` · `#FFFFFF` · `#292929`

## Features

| Area | What it does |
|---|---|
| Storefront | Home, shop with filters/sorting/search, categories, collections, best sellers, new arrivals, offers, product pages with variants and the **“Sur mon mur” studio** (room scenes, own photo, live camera with real-scale calibration), FAQ, contact, newsletter, order tracking — SEO (hreflang, sitemap, schema.org, Open Graph) |
| Photo builder | Private photo upload, cropping per panel (1–5 panels), supports, frames, borders, finishes, live server-side pricing, print-quality (DPI) warnings, saved designs |
| Checkout | Cart (guest or account), coupons, shipping by city/zone with free-shipping thresholds, VAT included or added, payment methods configured in the back office (cash on delivery, bank transfer, custom offline methods, **CMI card payment** with signed callbacks), account creation, confirmation and tracking e-mails |
| Customer area | Orders, invoices (PDF), designs, photos (delete now), addresses, profile |
| Gifts & laser (v1.2) | Three universes (wall art / personalised gifts / laser); option variants (Colour × Size…); personalisation fields (text, message, photo, font, choice, date) with extra prices and private photo upload with resolution check; quantity price breaks; min / max quantities; proof before production; bill of materials consumed at the right stage; laser bed check (Laser CO2 4040); library of 19 ready-made gift & laser products |
| Gift-shop storefront (v1.3) | Big search header, mega menus built from the catalogue, “Pour qui ?” (12 recipients) and occasions (12) pages and filters, announcement strip FR/AR, landing pages with collage hero, pills, FAQ and reviews, direct “Add to basket” on cards |
| Page builder (v1.4) | Elementor-style visual editor for the home page, product page templates and landing pages: 20 blocks + the existing site sections, drag & drop, Content / Style / Advanced settings, live desktop / tablet / mobile and FR / AR preview, autosave, undo / redo, copy / paste, publish with version history, scheduling |
| Themes, popups & widgets (v1.5) | 8 storefront themes (incl. a marketplace-style “Atelier artisan”) with colour / font / shape customisation and contrast check; marketing popups (promo, newsletter, announcement, WhatsApp) with triggers, targeting, frequency and statistics; 8 site widgets; 16 more page-builder blocks (36 in total + site sections) |
| Layouts & product page (v1.6) | Themes set the structure (3 headers, 5 product-card styles, 3 product-page galleries, tabs or accordion, 3 footers, spacing); professional product page (zoom, light box, savings, real stock, delivery dates, buy now, review breakdown); 8 more blocks (59 in total) |
| One-step products & optimisation (v1.7) | Customer photo / text switches, variants and price breaks at creation, 6 product page styles (per product or per theme), 11 themes; wall preview kept for wall art only; optimisation dashboard (health score, server and catalogue checks, image compression, caches, database, clean-up) |
| Photo-gift catalogue (v1.8) | 28 new product templates (photo gifts, portraits & posters, lights, gift boxes), 7 categories, one-click install of the 15 priority products, "cadeaux photo" home layout as a page-builder draft |
| Customer experience (v1.9) | Live photo preview on 20 product mock-ups, favourites (visitor or account), product comparison, order tracking with dated steps and next step, customer photo reviews (moderated, metadata removed) |
| Marketing & loyalty (v2.0) | Automatic promotions, gift cards (paid as a payment), abandoned-cart reminders, loyalty points, referral links, birthday coupons, CSV import / export with preview, more bulk edits, marketing dashboard, blog (FR/AR, linked products) and customer inspiration gallery |
| Gifts, wall art & workshop (v2.2) | Gift designer (zoom, move, rotate, text style), gift wrap / message card / no prices / delivery date, passe-partout and more frames, gallery wall composer, 300 DPI print files with bleed, production batches |
| Sell more (v2.3) | Packs with automatic discount, "bought together", cart suggestions, occasion countdowns with last day to order, business page / quote requests / pro accounts / bulk order, returns & support with photos, WhatsApp message per order step, WebP copies, Google product feed, profit and purchase-list reports |
| Hero studio (v2.4) | Six home page hero designs (gallery, living wall, editorial, full screen, mosaic, gifts) personalised from the back office: texts FR/AR, buttons, photos, colours, height, live preview |
| Payments & videos (v2.5) | Payment charge / discount, label, logo, zones, customer type and default method; product videos (MP4 / WebM or YouTube / Vimeo) in the gallery; image alt text; key points; *Vitrine pro* product page style |
| More widgets (v2.6) | Countdown bar, recent purchases from real orders (no names), coupon tab, opening hours, call button, basket reminder in the tab title, blog reading progress |
| Recent purchases & live chat (v2.7) | "Achats récents" settings page with real offline sales (WhatsApp, shop, phone…), self-hosted live chat with a team inbox |
| Website admin bar, more blocks, widgets & themes (v2.9) | WordPress-like bar for the team on the website (edit this page / home, theme preview & apply, page SEO analysis), 12 new page-builder blocks, 5 widgets, 21 themes with textures and title styles |
| COD confirmation & customer experience (v3.3) | Confirmation desk (call results, WhatsApp links, call-backs, auto-cancel option), order risk score from the shop history, blocked numbers (no cash on delivery), confirmation / delivery rates by city; reorder from the account, back-in-stock e-mails, phone formatting and "remember my details" at checkout |
| Embroidered linen & LED lamps pack (v3.4) | 12 ready-made personalised products (couple / hooded / kids / satin bathrobes, embroidered towels, spa box, LED photo night-light, moon lamp, heart lamp, name night-light, light box, 3D crystal) with FR/AR texts, variants, personalisation, suggested DH prices, photorealistic 3D pictures (v3.4.1), a presentation clip each and live previews; one-click install |
| Boutique cart, checkout & Studio admin (v3.8) | Cart with summary bar and trust card, checkout with step bar and city shortcuts, violet "Studio" administration (Classique still available) |
| Full mock-up home (v3.9) | Top bar with language menu, universe drop-downs, arch hero, product carousel, Instagram strip, newsletter card, footer guarantees |
| Signature Business theme (v4.0) | Corporate gifts: quote button in the header, business hero with photo collage, occasions for companies, 4-step process, business FAQ |
| Home refresh & lighter files (v3.7) | "Émeraude & or" home page closer to the mock-up (dark hero, gold-line titles, gift cards with cart button, CTA banner, occasions band, newsletter) and minified CSS/JS in the release ZIP |
| "Émeraude & or" theme (v3.6) | Green & gold boutique: trust bar, "Toutes les catégories" button, slide hero, popular categories, best sellers, steps, occasions band, and a 3-column product page with a numbered personalisation card |
| Occasions menu & marketplace product page (v3.5) | "Cadeau pour qui ?" / "Occasions" drop-down lists (Cadeaux de Noël, d'anniversaire, de naissance…) with "Voir toute la sélection" pages, 5 new occasions, and an Etsy-like product page style (price first, sticky photos, pill buttons, details and shop panels) |
| Settings, marketing analytics & UX (v3.2) | Store & checkout settings (products per page, default sort, SKU, minimum order, e-mail required, notes, thank-you and maintenance messages); campaign & ad analytics (UTM / click ids, channels, ROAS, cost per order, CSV), ad spend, campaign link builder, customer search terms, SEO focus keywords FR/AR with score; live search suggestions and Ctrl+K quick search in the admin |
| 15 home pages, more blocks & widgets (v3.1) | 7 new ready-made home pages (photo gifts, laser workshop, promotions, our story, business, lookbook, express) with a visual picker and live preview; 8 new blocks (contact cards, banner + products, masonry, shop figures, video grid, gift card, buttons, table); 5 widgets (language suggestion, scroll bar, WhatsApp greeting, mobile categories, help button) |
| Real structural themes, more blocks & widgets (v3.0) | Each theme has its own home page, hero, header, product cards, footer, menu and section style (8 home designs); theme home until you publish yours; 8 new blocks, 4 widgets, more structure options |
| YouCan Pay & YouCan Ship (v2.8) | Card payments on the YouCan Pay hosted form (signed webhook, server-side check), parcels created and followed with YouCan Ship from the order page |
| Orders | Status workflow with history and customer e-mails, phone/WhatsApp orders, shipments with tracking and cash on delivery, offline payments and refunds, printable work order |
| Artwork | Review of customer photos (DPI, crop, original), single-use proof links for the customer, print-ready files |
| Production | One job per order line with a route per family (print → press for sublimation, engrave → finish for laser, print → cut → frame for wall art), kanban board, operators, machines (laser pre-selected), real costs; stock consumed where the object is made |
| Stock & purchasing | Materials with weighted average cost, movements, physical counts, low-stock alerts, suppliers, purchases and supplier payments |
| Documents & finance | Quotations (customer accepts online, converted to order), invoices and credit notes (numbered at issue, integrity hash, FR/AR PDF), expenses with receipts, finance overview, VAT position |
| Marketing & content | Shipping zones and city rates, coupons, review moderation (verified purchases), banners, customer gallery (with consent), FAQ, newsletter list and export — all in French and Arabic. **SEO tools** (per-page meta FR/AR, verification codes, local business schema, redirects, 404 monitor, catalogue audit) and **tracking** (GA4, GTM, Google Ads, Meta Pixel + Conversions API, TikTok, Snapchat, Pinterest, Clarity) behind a consent banner |
| Management | Dashboard KPIs and charts, 10 reports with CSV export, team notifications, e-mail log, roles & permissions, activity log |
| Operations | Web installer, one-click database updates, daily backups, data retention, security self-check, demo catalogue |

## Installation (cPanel)

Download the release ZIP (it already contains the `vendor/` libraries) and follow
**[docs/DEPLOYMENT_CPANEL.md](docs/DEPLOYMENT_CPANEL.md)**: create a MySQL database, extract outside `public_html`,
point the document root to `public/` (or use `app_path.php`), open `https://your-domain/install`, add the cron job.

Updating an existing installation is described in the same guide (replace code, keep `.env`, `storage/`,
`public/uploads/`, then *Maintenance → Update*).

## Documentation

| Document | For |
|---|---|
| [docs/USER_GUIDE.md](docs/USER_GUIDE.md) | The team (French): daily work in the back office |
| [docs/DEPLOYMENT_CPANEL.md](docs/DEPLOYMENT_CPANEL.md) | Installing, updating, cron, backups, troubleshooting |
| [docs/SECURITY.md](docs/SECURITY.md) | Protections, data retention, operator checklist |
| [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) | Developers: request lifecycle, folders, design decisions |
| [docs/DATABASE.md](docs/DATABASE.md) | Schema (70 tables), statuses, seed data |
| [docs/CHECKLIST.md](docs/CHECKLIST.md) | What was built and how each item was verified |
| [CHANGELOG.md](CHANGELOG.md) | Versions |

## Command line (optional — everything is also available in the back office)

```bash
php bin/console migrate | migrate:status | migrate:rollback | seed
php bin/console make:admin email@example.ma "Full Name" 'StrongPass1'
php bin/console cron:run         # every 15 min: e-mails, alerts, retention, backups, quotation expiry
php bin/console schema:dump      # regenerates database/schema.sql (phpMyAdmin import)
php bin/console demo:install     # optional demo catalogue (also offered by the installer)
php bin/console demo:remove      # removes everything the demo created
php bin/console lint             # php -l on every file
```

## Development

```bash
composer install
php -S 127.0.0.1:8000 -t public tests/server-router.php     # then open http://127.0.0.1:8000/install

# unit + database integration tests (the test database is WIPED)
BWA_TEST_DB_DATABASE=bwa_test BWA_TEST_DB_USERNAME=user BWA_TEST_DB_PASSWORD=pass php tests/run.php

# HTTP end-to-end: installs a throw-away copy on a fresh database and drives it over HTTP
MYSQL_ADMIN_CMD="mysql -uroot" DB_NAME=bwa_install DB_USER=user DB_PASS=pass tests/e2e.sh

# release ZIP for cPanel (git archive + composer --no-dev + trimmed vendor)
bin/build-release.sh             # → dist/berradi-wall-art-<version>-cpanel.zip (committed code only)
```

With `APP_DEBUG=true`, every response carries `X-Debug-Time`, `X-Debug-Queries`, `X-Debug-Repeated` and `X-Debug-Slow`
headers (see [docs/ARCHITECTURE.md → Performance](docs/ARCHITECTURE.md)). Never leave debug on in production.

## Default addresses after installation

* Storefront: `/`, `/shop`, `/custom-wall-art`, `/collections`, `/cart`, `/track`, `/account`
* Back office: `/admin` — change it with `ADMIN_PATH` in `.env` (recommended); the Super Admin is created by the installer

## License

Proprietary — BERRADI WALL ART. All rights reserved.
