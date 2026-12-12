# Changelog

All notable changes to BERRADI WALL ART. Versions follow [semantic versioning](https://semver.org/).
Database changes are applied by *Maintenance → Update* (or `php bin/console migrate`); they only add tables,
columns and indexes.

## [4.0.0] — 2026-12-12

### Added — theme "Signature Business" for personalised corporate gifts
- New theme in *Apparence → Thème*: ink navy, brass and ivory, Fraunces + Work Sans (Readex Pro in Arabic).
- **Header "Entreprise"**: business points on top (*Cadeaux d’affaires · Devis gratuit · Facture entreprise ·
  Livraison*), your phone, a brass **Demander un devis** button on every page, *Entreprises* in the menu.
- **Hero "Entreprise"**: business title and texts (used until you write your own in *Hero d’accueil*), quote button
  first, three check points, collage of three real product photos with a *Votre logo ici* mark, the real number of
  products and your real review score (only when you have reviews).
- **Home page "Cadeaux d’affaires"**: business trust strip, your client logos (hidden until you add them),
  six occasions for companies, best sellers carousel, 4-step process, *Votre marque sur chaque cadeau* banner with
  the quote button, catalogue tiles, reviews, business FAQ and contact cards. Every text is editable.
- Each part also works on its own: header *Entreprise*, hero *Entreprise* and home *Cadeaux d’affaires* can be
  picked in any theme. New icons for page-builder blocks (invoice, logo, upload…).

## [3.9.0] — 2026-12-10

### Changed — "Émeraude & or" home page laid out like the full mock-up
- **Top bar**: four trust points with thin dividers (*Livraison partout au Maroc · Paiement à la livraison ·
  Personnalisation sur mesure · Qualité premium et finitions soignées*), a language menu and *DH (MAD)*.
- **Header and menu**: *Mon compte · Favoris · Panier* (order tracking stays in the footer and the phone menu);
  menu *Toutes les catégories · Accueil · each universe with its categories in a drop-down · Occasions · Boutique ·
  Offres spéciales · | · À propos*.
- **Hero**: green text side and the photo filling the right side behind a gold arch; gift icon on the main button;
  dots only. The first slide uses your hero image (*Apparence → Hero d'accueil*) when you set one.
- Trust strip and *Pourquoi choisir* with thin vertical dividers; one trust strip only (the second one is removed).
- **Nos idées cadeaux**: carousel of 8 products with round arrows; product card text aligned left.
- **Green banner**: gift badge on the left, three small points (*Ajoutez vos photos · Vos textes et prénoms ·
  Choisissez le design*; new *Petits points* field on the *Bannière* block), gold button with an arrow.
- Reviews with the customer's initial; **Inspirez-vous sur Instagram**: 7 photos of your products, the Instagram
  icon and your @account when your Instagram link is set.
- **Newsletter**: rounded green card with an envelope icon.
- **Footer**: new *Nos garanties* column, your payment methods in the bottom row, *Conçu & imprimé au Maroc*.

## [3.8.0] — 2026-12-10

### Changed — cart, checkout and administration in the boutique style
- **Cart**: breadcrumb, title with a gold line and "N articles dans votre panier", larger product photos with the
  price, quantity and *Supprimer* on the right, a gift-wrap row for the whole order (when gift wrap is on), cards
  for the promo code and the delivery estimate, *Récapitulatif de la commande* with a beige total bar, and an
  *Achetez en toute confiance* card. Empty cart: round icon, title and buttons.
- **Checkout**: steps *Panier ✓ · Informations · Livraison · Paiement* that follow the page as you scroll; separate
  cards with an icon for contact details, delivery address (with one-click buttons for the main cities) and payment;
  order summary with photos, beige total bar and an information card (delivery, cash on delivery, WhatsApp,
  tracking). Gift wrap chosen in the cart opens the gift options at checkout. Every field and rule is unchanged.
- **Administration "Studio"** (new default; *Apparence → Thème → Apparence de l’administration* to go back to
  *Classique*): navy menu with a violet highlight, *Voir la boutique* button, greeting banner, quick-action tiles,
  figures with coloured icon tiles, violet charts. All figures stay your real figures.

## [3.7.0] — 2026-12-09

### Changed — "Émeraude & or" home page, closer to the mock-up
- Dark green hero with white title, gold script word, gold button, outline button and 3 icon points.
- Section titles centred between two thin gold lines, with a short subtitle (new *Sous-titre* field on the
  *Catégories* block).
- **Nos catégories**: picture tiles with the name below (8 on one row on desktop).
- **Nos idées cadeaux**: centred title, big price and a square green cart button on each product (new card style
  **Boutique**; the button text stays readable by screen readers).
- Green banner **Créez un cadeau unique *qui vient du cœur*** with a gift icon and a gold button.
- **Pourquoi choisir {votre boutique} ?** with 4 icon points (`{brand}` in a block title is replaced by your shop
  name; `*mot*` puts a word in gold).
- Light occasions band: title on the left, round icons and *Autres occasions*.
- Reviews ("Ils nous font confiance", real approved reviews only), second trust strip, green newsletter band; the
  footer newsletter is hidden on the home page so the form appears only once.
- Menu: gold underline under the current page, promotions link in orange.

### Performance
- The release ZIP now ships minified CSS and JavaScript (`tools/minify`, run by `bin/build-release.sh` when Node is
  available): about 28 % smaller in total. The source files in the repository stay readable.
- Home slider: autoplay pauses when the slider is off screen or the tab is hidden; arrow keys change slides.
- "Back to top" button: no page change on every scroll event.

## [3.6.0] — 2026-12-09

### Added — "Émeraude & or" theme (home page and product page)
- New theme **Émeraude & or** (deep green, gold, cream, Playfair titles, rounded buttons). Apply it in
  *Apparence → Thème*. Every part can also be picked on its own with another theme.
- Header style **Boutique**: green trust bar (delivery, personalised, quality) with phone and social links, rounded
  search, green **Toutes les catégories** button listing every universe and its categories, then Accueil, Boutique,
  Cadeau pour qui ?, Occasions, Personnalisation, Promotions, À propos, Contact.
- Hero style **Diaporama boutique**: light background, large title on the left, product photo on the right; the first
  slide carries your hero texts, the next ones your best sellers (arrows, dots, swipe).
- Home page **Boutique**: trust card, *Nos catégories populaires* with *Voir toutes les catégories*, best-seller
  carousel, *Comment ça marche ?* (4 steps), reviews, product photo strip with your Instagram link, dark occasions
  band with round icons. Only real content is shown.
- Product page style **Atelier 3 colonnes**: photos | title, price, discount badge, key points | card *Personnalisez
  votre cadeau* with numbered choices, quantity and buttons; pill tabs and a *Besoin d'aide ?* card (WhatsApp, phone,
  hours) below.
- Footer style **Boutique**: *Restez connectés* newsletter and trust icons in the bottom bar.
- Block options: *Catégories* → "Voir toutes les catégories" link; *Mur de photos* → photos of your products;
  *Pour qui / Occasions* → dark band look.

## [3.5.0] — 2026-12-08

> Run *Système → Maintenance → Mettre à jour maintenant* once: it adds the new occasions (no table change).

### Added — occasions menu like the big gift shops
- **"Cadeau pour qui ?" and "Occasions" open a compact drop-down list** in two columns (Cadeaux de Noël, Cadeaux
  d'anniversaire, Cadeaux de Saint-Valentin, de mariage, de naissance, de baptême, de crémaillère, fête des mères /
  pères / grands-mères / grands-pères, Relation à distance…) with **Voir toute la sélection** at the bottom.
- New pages **/occasions** and **/gifts-for**: every occasion (or person) that has products, as picture cards.
- **5 new occasions** (FR/AR): Noël (25 December, countdown 21 days before), Baptême, Fête des grands-mères, Fête des
  grands-pères, Relation à distance. The 12 linen & LED products are tagged with them.
- Menu wording "Cadeaux de Noël", "Cadeau pour maman"… in French and Arabic for the known occasions and people; an
  occasion you create yourself keeps the name you gave it. Occasion pages use the same title.

### Added — "Marketplace" product page (Etsy-like layout)
- New product page style **Marketplace**: photos with thumbnails on the left that stay in view while scrolling,
  price first in large type, then the title and the shop line (shop name + average of the shop's real approved
  reviews), rounded black **Ajouter au panier** button, outlined *Acheter maintenant*, then panels **Détails de
  l'article**, Caractéristiques, Livraison & retours and **Découvrez la boutique** (logo, city, made to order, ask a
  question on WhatsApp). Reviews below.
- Choose it for the whole shop (*Apparence → Thème → Page produit: Marketplace*) or per product (product form →
  *Style de la page*). The *Artisan* theme now uses it.

## [3.4.1] — 2026-12-08

> No database update needed.

### Changed — realistic product pictures for the linen & LED pack
- The 30 pictures of the 12 pack products are now **photorealistic 3D renders** (folded terry, waffle and satin
  bathrobes with the embroidered name, towel stack, spa box, engraved acrylic lamps lit on wooden bases, moon lamp,
  neon name, light box, laser crystal) instead of flat drawings. They ship in `resources/template-media/images`
  (1000 px JPEG) and are copied into the product when it is created; the GD drawing stays as a fallback.
- The presentation clips are remade from the renders (9 seconds: slow push-in and cross-fade, caption at the end).
- Everything is made from scratch: Blender scenes in `tools/renders` (development only, not needed on the server),
  the script font is Dancing Script (SIL Open Font License, licence in `tools/renders/fonts`). No picture from
  another shop or photo bank. They are renders, not photos of your production: replace them with your own photos
  when you have them.
- Products already created keep their pictures; delete and re-create them from the library to get the new ones.

## [3.4.0] — 2026-12-07

> No database update needed. The pack only adds product templates; nothing is created until you click.

### Added — embroidered linen & LED lamps pack (12 product templates)
- *Produits → Créer depuis un modèle*: two new groups, created one by one or all at once with the new
  **Linge brodé & lampes LED (12)** choice of the one-click set-up (products already in the catalogue are skipped).
  - **Peignoirs & linge brodé**: couple set of 2 embroidered bathrobes (one name and one size each, optional date),
    hooded terry bathrobe (name on the chest, text on the back + 40 DH), kids' hooded bathrobe (2–13 years, hood
    motif), satin robe for the bride & henna (price breaks for the bridesmaids), embroidered towel set, spa gift box.
  - **Lampes & veilleuses LED**: engraved photo night-light on a wooden base, 3D moon lamp with photo, heart LED
    lamp "pour elle", LED first-name night-light, photo light box, 3D engraved crystal with LED base.
- Each product comes complete and **hidden**: FR / AR title, description and key points, options and variants
  (sizes, colours, materials, LED base), personalisation fields (names, thread colour from a list, photo, date,
  message), price breaks, recipients & occasions, and **suggested prices in dirhams for Morocco** (from 219 DH to
  799 DH) to check against your own costs before activating.
- **Pictures included**: 2 or 3 original illustrations per product (main view, other colour / LED colour, close-up
  of the embroidery), drawn by the server when the product is created (GD, no external pictures), with list
  thumbnails and the product card cover. Replace them with photos of your own production when you have them.
- **Presentation video included**: a 6-second MP4 clip per product (embroidery written letter by letter, LED
  colours changing, caption), copied into the product gallery with the first picture as cover. The clips ship in
  `resources/template-media` (1.4 MB in total); `php bin/console templates:videos` remakes them (needs ffmpeg,
  development only).
- **Live preview** on the product page for the new shapes: bathrobe and couple bathrobes (name in the chosen thread
  colour and on the chosen fabric colour), embroidered towels, heart LED lamp; LED name night-light uses the neon
  preview. The shapes can also be chosen on any product (*Aperçu en direct*).

## [3.3.0] — 2026-12-07

> **Database update required**: run *Maintenance → Update* (or `php bin/console migrate`) once after copying the
> files. Migration `024` adds three tables (`order_calls`, `blocked_phones`, `stock_alerts`). Nothing is removed.

### Added — fewer refused parcels (cash on delivery)
- *Ventes → Confirmation*: every new order to confirm, oldest first, call-backs that are due on top. One click per
  call result: **Confirmée** (order confirmed, customer notified), **Pas de réponse**, **À rappeler** (date and time),
  **Refusée** or **Faux numéro** (order cancelled, number can be blocked). Phone and pre-written WhatsApp
  confirmation links, a note per call, and the history of calls on the order page.
- **Risk of each order**, from your own shop history only: blocked number, earlier cancelled / returned orders of
  the same phone (whatever the way it is written), another open order of the same phone within 48 h, invalid Moroccan
  number, high first order, 3+ unanswered calls; customers already delivered are marked trusted. Score out of 100
  with the reasons shown. Filters: all, to call now, risky.
- **Blocked numbers**: block from a call or by hand; at checkout a blocked number can no longer choose cash on
  delivery (online payment / bank transfer still possible), or cannot order at all (setting). Unblock any time.
- **Performance**: confirmation rate, delivery rate (delivered ÷ delivered + returned), days to delivery and calls
  per order, overall and **by city** (cities under 70 % are highlighted), for 7 / 30 / 90 / 365 days or your dates.
- Settings (*Boutique & commande*): high first-order amount, automatic cancellation after X unanswered calls
  (off by default), what a blocked number may still do.

### Added — customer experience
- **Commander à nouveau** in the customer account: the catalogue items of a past order go back into the cart at
  today's prices; photo / personalised items are listed instead (they need the photo or text again).
- **Prévenez-moi quand il revient** on out-of-stock products: one e-mail when the product can be bought again
  (sent when the product is saved in the back office and by the daily cron), then the address is deleted.
- Checkout: Moroccan phone numbers are formatted automatically (06 61 23 45 67) and flagged when they look wrong;
  guests can tick **Mémoriser mes coordonnées sur cet appareil** (kept only in their browser, with an *Effacer* link).
- Each of these can be switched off in *Paramètres → Boutique & commande*.

## [3.2.0] — 2026-12-07

> **Database update required**: run *Maintenance → Update* (or `php bin/console migrate`) once after copying the
> files. Migration `023` adds four tables (`campaign_visits`, `ad_spend`, `search_terms`, `seo_keywords`) and four
> columns on `orders` (`utm_source`, `utm_medium`, `utm_campaign`, `landing_page`). Nothing is removed.

### Added — more settings (*Paramètres → Boutique & commande*)
- **Products per page** in the shop (12 to 60) and the **default sort** of the shop.
- **Show the reference (SKU)** on the product page, or hide it.
- **Minimum order amount**: the cart shows how much is missing and the checkout stays closed below the minimum
  (calculated on available items, before delivery).
- **E-mail required to order** (otherwise the phone number is enough) and **order notes field** on or off.
- **Thank-you message** on the confirmation page, in French and Arabic.
- *SEO & maintenance* tab: your own **maintenance message** (French and Arabic) on the "shop closed" page.

### Added — *Marketing → Analyse marketing* (ads & SEO tools)
- **Campaigns & ads**: visits, orders, conversion rate, revenue, average basket, ad spend, **ROAS** and **cost per
  order** by channel (paid search, paid social, organic search, social, e-mail, referral, direct), by source /
  medium and by campaign, plus the landing pages that sell. 7 / 30 / 90 / 365 days or your own dates; CSV export.
  Sources are read from `utm_*` tags, Google / Meta / TikTok / Microsoft click ids and the referring site, counted
  once per browsing session and source (bots and your team excluded), and copied on the order. No new cookie and no
  personal data. A figure that cannot be calculated shows "—", never an estimate.
- **Ad spend**: enter what you paid to Facebook / Instagram, Google, TikTok… per day and campaign; it feeds ROAS and
  cost per order. Future dates and negative amounts are refused.
- **Campaign links**: builds a tagged link (`utm_source`, `utm_medium`, `utm_campaign`, `utm_content`, `utm_term`)
  for your ads, posts, e-mails or QR codes, shows the channel it will count in, with copy and test buttons.
- **Customer searches**: what visitors type in the shop search (terms only), how often, and the searches that
  found **nothing**, to know which products or words to add. Your team's searches and bots are not counted.
- **SEO keywords**: a focus keyword per product in French and Arabic, checked against the real product texts
  (Google title and its start, meta description, address, product name, beginning and length of the description,
  keyword density, image alt texts, title and description lengths) with a score out of 100 and the list of fixes.

### Added — professional user experience
- **Live search suggestions** under the header search box: products with photo and price, matching categories and
  "see all results"; works with the keyboard (↑ ↓ Enter Esc) and screen readers (combobox / listbox).
- **Quick search in the back office** (**Ctrl + K**, **⌘ K** or **/**, or the *Recherche rapide* button): jump to any
  page of the menu, an order (number, name, phone), a product (name, reference) or a customer (name, e-mail,
  phone). Only what the user is allowed to open is listed.

## [3.1.0] — 2026-12-07

> No database change: no migration to run. Copy the new files and empty the browser cache if styles look old.

### Added — 7 more home pages (15 in total)
- New ready-made home pages: **Cadeaux photo** (send your photo, steps, photo gifts), **Atelier gravure** (laser
  engraving, materials, quote button, contact), **Promotions** (offers, banner + discounted products, budgets, gift
  card), **Notre histoire** (big marquee, story, real shop figures, collections, quote, blog), **Entreprises (B2B)**
  (corporate gifts, steps, figures, contact), **Lookbook** (side-by-side banners, new arrivals, inspirations) and
  **Express (mobile)** (quick buttons, round categories, tabbed products, contact). Every section uses the real
  catalogue and hides itself when empty.
- *Apparence → Thème*: a **visual picker** of the 15 home pages, each card listing its sections, with an
  **Aperçu** link that opens it on your site with your real products (staff only, via `?home_preview=`).
- Admin bar on the home page: new **Pages d'accueil** menu to preview each one and jump to the picker.
- Seven themes now use the new home pages: Corporate → Entreprises, Studio → Lookbook, Kraft → Notre histoire,
  Boutique → Cadeaux photo, Neo → Atelier gravure, Sunset → Promotions, Ocean → Express.

### Added — 8 page-builder blocks
- **Cartes de contact** (WhatsApp, phone, e-mail, address with a map link — from *Paramètres → Entreprise*),
  **Bannière + produits** (your image or a tinted panel next to 4 real products: best sellers, new, promotions,
  family or category), **Mur d'images (mosaïque)**, **Chiffres de la boutique** (real number of products, categories,
  average rating and reviews; zero values are not shown), **Grille de vidéos** (YouTube / Vimeo, nothing loaded
  before the click), **Carte cadeau**, **Groupe de boutons**, **Tableau** (sizes, prices, delivery times…).
- A page can now hold up to 120 sections (was 80).

### Added — 5 widgets (*Apparence → Widgets*, all off by default)
- **Suggestion de langue**: offers Arabic or French according to the visitor's phone language, until they choose.
- **Barre de défilement**: thin reading-progress bar on every page.
- **Message d'accueil WhatsApp**: bubble above the WhatsApp button after a few seconds, once per visit (text FR/AR
  editable; not during checkout).
- **Catégories rapides (mobile)**: scrollable row of the real categories under the header on phones.
- **Bouton d'aide**: "?" button with order tracking, FAQ, contact and WhatsApp.

## [3.0.0] — 2026-12-06

> No database change: no migration to run. Copy the new files and empty the browser cache if styles look old.

### Changed — real themes, not just colours
- Every theme is now a complete design of the site: its own **home page** (which sections, in which order),
  its own **hero**, **header**, **product cards**, **footer**, **menu style**, **section look** and **site width**.
  Switching theme visibly changes the structure of the whole site, not only its colours and fonts.
- 8 home page designs: full store (Classique, unchanged), marketplace, art gallery, magazine / workshop, luxury,
  modern, gift shop, calm. Each section uses the real catalogue and hides itself when empty.
- The theme's home page is shown until you publish your own home page in the page builder (*Page d'accueil
  affichée: celle du thème, jusqu'à ce que je publie la mienne*), or always (*Toujours celle du thème*). Your own
  page is never deleted. A new home page in the builder starts from the active theme's home page.
- The hero can follow the theme (*Le hero suit le thème*, design and colours); your hero texts and images are always
  used. The hero page has a new first choice: **Suivre le thème**.
- The admin bar theme switcher shows each theme's home design and header; the preview banner offers **Appliquer ce
  thème** (theme + its home page + its hero) or **Appliquer sans changer ma page d'accueil**.
- New structure options in *Apparence → Thème* (each one can also be set on its own): header **one row** (logo,
  menu, icons), **minimal** (menu in a button), **floating rounded**, **bold band**; product cards **polaroid**,
  **picture frame**, **gallery** (text over the photo); footers **big with contact band** and **brand panel**; menu
  style (background, animated underline, pills, spaced capitals); home sections (flat, alternating backgrounds,
  rounded cards, separated by a line); home page design; hero design; hero colours (dark, soft, accent); site width
  (normal, wide). The main hero button text adapts to the accent for readability.

### Added — 8 page-builder blocks
Announcement strip, side-by-side banners, product slider (arrows / swipe, real products), large scrolling text,
photo wall (e.g. your Instagram posts; hidden without photos), shop by budget (links to the shop filtered by price),
category grid (real categories with their product count; cards, overlay or list), image + text rows that alternate.

### Added — 4 widgets
Mobile bottom navigation bar (home, shop, wishlist, basket, WhatsApp), sections appearing on scroll (off for visitors
who prefer less motion), floating basket button, seasonal decoration (snow, hearts, stars, confetti or crescent
moons; does not block clicks).

## [2.9.0] — 2026-12-06

> No database change: no migration to run. Copy the new files and empty the browser cache if styles look old.

### Added — website admin bar (like WordPress)
- When a team member is logged in to the back office, a dark bar appears at the top of the website (visitors and
  customers never see it). Every link follows the member's permissions.
- **Modifier la page d'accueil** on the home page; on other pages **Modifier ce produit / cet article / cette
  collection / cette catégorie / cette page** opens the right editor.
- **Personnaliser**: theme and styles, page builder, widgets, home banner, pop-ups, settings.
- **Thèmes**: preview any theme on the page you are looking at; a banner then offers **Appliquer ce thème** (applied
  as designed, back to the same page) or **Quitter l'aperçu**.
- **Optimiser → Analyser cette page**: checks run in your browser on the page as shown (title and meta-description
  length, one H1, images without alt text, canonical URL, sharing image, noindex, word count, lazy images, internal
  links, load time, page size) with a score out of 100; links to the SEO of this page, the site SEO audit and the
  speed page.
- **Nouveau** (product, page, article, order), pending orders and unread chats counters, profile and logout.
- The bar can be hidden in your browser (eye icon) and switched off in *Apparence → Widgets*.

### Added — 12 page-builder blocks
Steps (line / cards / circles), latest blog articles (real published articles), trust badges (strip / pills /
boxes), team (hidden until you add a person), image cards (text below / over / framed), decorative divider (line,
dots, wave, zigzag, icon, gradient), video banner (uploaded MP4, silent loop, pause button, paused for visitors who
prefer less motion), flip cards, parallax image, shop details (address, phone, WhatsApp, e-mail, opening hours, map
on click, networks — taken from the settings), progress bars, promo code to copy (shown only while the coupon is
active and public).

### Added — 5 site widgets (*Apparence → Widgets*)
Website admin bar (on by default), accessibility menu (text size, stronger contrast, underlined links, no
animations, more readable font — remembered in the visitor's browser), newsletter bar (after 35 % of scrolling, with
consent, not on basket / checkout, own FR/AR text), smart header (hides when scrolling down), image protection
(discourages right-click and drag; a screenshot remains possible).

### Added — 10 themes and new style options (*Apparence → Thème*)
- Professional: Corporate, Prestige, Scandinave, Studio, Riad. Creative: Pop, Coucher de soleil, Océan, Kraft, Néo
  (21 themes in total, all checked for text contrast).
- New options: background texture (paper, grain, dots, grid, zellige), section title style (underline, side bar,
  highlighter, ornament), product hover (3D tilt, glow), "soft" buttons, 6 new font pairs (Fraunces, Space Grotesk,
  Syne, Marcellus, Outfit, Bodoni Moda) and 3 Arabic fonts (Readex Pro, Changa, Amiri).

## [2.8.0] — 2026-12-05

> **Update required:** run *Maintenance → Update* (or `php bin/console migrate`). It applies migration
> `2026_01_01_000022_youcan_ship` (YouCan Ship columns on `shipments`) and adds the inactive payment method
> "Carte bancaire (YouCan Pay)".

### Added — YouCan Pay card payments (*Finance → Moyens de paiement*)
- Hosted YouCan Pay payment form (card data never touches the site): the order is tokenized server-to-server with the
  private key (amount in centimes, MAD, order number, customer IP, return URLs), then the customer is sent to the
  YouCan Pay form in French or Arabic.
- The payment is recorded only when YouCan Pay confirms it: signed webhook `transaction.paid`
  (`X-YouCanPay-Signature`, HMAC-SHA256 with the private key), or, on the return page, a server-to-server check of the
  transaction with the private key. Retries are recorded once; other amounts or currencies are flagged to the team.
- Test mode uses the sandbox (`pri_sandbox_` keys); live mode refuses sandbox keys and vice versa. Keys are encrypted
  and never shown again. Refunds are made from the YouCan Pay dashboard.

### Added — YouCan Ship delivery (*Livraison → YouCan Ship*)
- Connect the YouCan Ship seller account (e-mail + password, stored encrypted), test the connection and load your
  pickup addresses, delivery companies (with their prices) and cities.
- On an order "ready for shipping": **Créer le colis YouCan Ship** sends the parcel (customer, phone, address, city
  matched with the YouCan Ship list, package value, cash to collect = balance due, or prepaid when already paid,
  note) and records the shipment with its YouCan Ship number and delivery price.
- Status followed automatically by the cron (every 30 minutes per parcel) or with "Actualiser le statut": picked up →
  order shipped, delivered → order delivered, cash return → returned, canceled → failed; never moves backwards.
- Labels are printed from the YouCan Ship dashboard (their API has no label endpoint).

## [2.7.0] — 2026-12-04

> **Update required:** run *Maintenance → Update* (or `php bin/console migrate`) to apply migration
> `2026_01_01_000021_social_proof_live_chat` (new tables `social_proof_entries`, `chat_conversations`,
> `chat_messages`). The update also adds the permission `chat.manage` (given to Support and Sales manager roles;
> Super Admin and Administrator have every permission).

### Added — "Achats récents" settings page (*Marketing → Achats récents*)
- Turn the notice on or off, choose the sales used (website orders, sales added by hand, or both), the period
  (1 to 30 days), the pages (whole site, shop and product pages, product pages only) and the corner.
- French and Arabic texts (with or without the city), timing (delay before the first notice, display time, pause,
  maximum per visit), and what is shown (product photo, city, "il y a…", sales channel, on phones).
- Live preview of the notices your visitors will see.
- **Sales made outside the website**: add a real sale concluded by WhatsApp, in the shop, by phone, on Instagram,
  Facebook, at a fair… with its product, the customer's city (optional), its real date and an internal reference.
  The date can't be in the future or more than 90 days old, a box "I confirm this sale really happened" must be
  ticked, and the notice says where it was made ("via WhatsApp"). Each entry can be hidden or deleted; the author
  is recorded. Showing sales that never happened is misleading advertising, which is why these rules exist.

### Added — live chat on the website (*Ventes → Chat en direct*)
- A chat bubble on every page (except the checkout): the visitor writes, the team answers from the back office.
  Runs on your own hosting, no outside service; the bubble checks for answers every few seconds while open.
- Inbox with open / finished / all conversations, unread counter in the menu and in the tab title, page the visitor
  was on, link to the customer account and recent orders when signed in, quick replies, finish / reopen / delete.
- "En ligne" is shown while someone has the inbox open (otherwise your offline message); the bell notifies the team
  of each new conversation, and of new messages when nobody is online.
- Settings: on/off, title, welcome and offline messages (FR/AR), ask for name and e-mail/phone (no, optional,
  required), quick replies, how long conversations are kept (30 to 730 days, deleted by the daily cron).
- Messages are plain text (never HTML), limited in length and rate; the visitor is recognised by a random cookie of
  which only a hash is stored; conversations are included in the customer data export.

## [2.6.0] — 2026-12-04

### Added — seven new site widgets (*Apparence → Widgets*)
No database update needed: the settings are stored with the other widget settings.
- **Compte à rebours**: a bar at the top of the site with the time left before the end of an offer (days, hours,
  minutes, seconds), French / Arabic text and an optional link. It counts down from the server's time and disappears
  by itself at the end date.
- **Achats récents**: a small notice "Quelqu'un à Casablanca a commandé…" built only from your real orders of the
  chosen period (1 to 30 days): product (if online, with its public photo), delivery city and time. Never a name,
  e-mail, phone or customer photo; cancelled and returned orders left out; at most 3 notices per page, closable for
  the visit; never on the basket, checkout, account or order pages.
- **Onglet code promo**: a side tab showing one of your coupons (copy in one click, minimum order and end date).
  Shown only while the code can really be used (active, started, not ended, uses left, not reserved to one customer);
  hidden on the checkout.
- **Horaires d'ouverture**: "Ouvert · jusqu'à 19:00" or "Fermé · ouvre lun. à 09:00" in the top bar (opening and
  closing time, opening days).
- **Bouton d'appel**: floating phone button on phones and tablets (company phone number).
- **Rappel du panier dans l'onglet**: when the visitor switches tab with items in the basket, the tab title reminds them.
- **Barre de lecture**: thin progress bar at the top of blog articles (on by default).

## [2.5.0] — 2026-12-04

> **Update required:** run *Maintenance → Update* (or `php bin/console migrate`) to apply migration
> `2026_01_01_000020_payment_rules_product_media` (new payment method columns, `orders.payment_fee`,
> `products.highlights` / `video_position`, table `product_videos`).

### Added — payment settings
- **Paiement → Paramètres généraux**: default method selected at checkout and a short message shown above the
  payment choices (French and Arabic).
- Per method: **charge or discount** (fixed amount or percentage; a charge is limited to 20 %, a discount to 50 %),
  a short **label** (FR/AR, e.g. "Le plus choisi") and a **logo** (stored with a random name).
- **When the method is offered**: shipping zones, customer type (all, retail, approved business customers only) and
  "not for personalised orders".
- Checkout: the charge or discount is shown next to each method and the totals update live when the city or the
  method changes; methods not offered for the city are hidden. The server computes everything again when the order
  is placed: a charge is saved as its own order line ("Frais de paiement") and in `orders.payment_fee` (VAT included),
  a discount appears with the other discounts. Nothing is charged online by these settings.

### Added — product videos and product images
- **Produits → modifier → Vidéos**: up to 4 videos per product, uploaded as MP4 / WebM (checked by its content, not
  only its name; size limit `VIDEO_MAX_MB`, default 40, and the server's PHP limit is shown when lower) or as a
  YouTube / Vimeo link; optional cover image, title, muted autoplay loop for files, order, and place in the gallery
  (before the photos, after the first photo, after all photos).
- Product page: videos in the gallery with a play badge on their thumbnails; YouTube / Vimeo load only after a
  click, through the privacy-friendly player (youtube-nocookie), allowed by the page's security policy only on
  products that have one; "reduce motion" disables autoplay. Videos are added to the product's structured data
  (`VideoObject`).
- Image **alt text** editable under each product photo (better for accessibility and Google Images).

### Added — professional product page
- New product page style **Vitrine pro** (*showcase*): large sticky gallery with vertical thumbnails and a summary card.
- **Key points** (up to 6 short lines, FR/AR) shown under the short description.
- Payment methods shown on the product page with their logo and discount; the cash on delivery line appears only
  when that method is really offered.

### Changed
- The **Bohème** theme preset now uses the *Vitrine pro* product page style (shops using this preset will see the new
  product page; choose another style in *Apparence* to change it).

## [2.4.0] — 2026-12-04

### Added — home page hero studio
- **Apparence → Hero d'accueil**: choose the design of the big banner at the top of the home page and personalise
  it without code. Six new designs plus the original one:
  - **Galerie**: three framed products floating, with the price tag of the first;
  - **Mur vivant**: a living-room wall whose frame changes artwork every 4.5 seconds;
  - **Éditorial**: large centred title and an endless ribbon of products (pauses on hover);
  - **Plein écran**: your photo full width with a slow zoom and the text on frosted glass (without your photo: a
    large framed artwork);
  - **Mosaïque**: your featured categories as clickable tiles;
  - **Cadeaux**: search bar and product photos floating around;
  - **Classique**: the original hero / banners carousel (default, nothing changes until you choose).
- Personalisation: small title, title (a word between *stars* is shown in italic and colour), subtitle, two
  buttons with their links, up to 3 highlights, all in French and Arabic (empty = default text); photos from best
  sellers, new products, featured, promotions, chosen products (in order) or a category; background image for
  desktop and mobile with darkness control; background tone (dark, light, gold, custom colour), accent colour,
  height, text alignment, customer rating (only when there are reviews), search bar, animations.
- **Live preview** in the back office (desktop / phone) of each design before publishing; only logged-in staff can
  preview a design that is not saved.
- Animations respect "reduce motion" on the visitor's device; right-to-left layout for Arabic; links limited to
  pages of the site, https, mailto and tel.

## [2.3.0] — 2026-12-04

### Added — sell more
- **Packs** (Marketing → Packs & suggestions): 2 to 6 products sold together with a discount (%), optional dates.
  The discount applies automatically in the cart as soon as every product of the pack is in it, even when they
  were added one by one; each cart unit counts in one pack only and the cheapest matching units are used. The pack
  is shown on the product pages of its products with "Ajouter le pack" (one click when no product needs a
  personalisation). The pack discount comes first, before promotions, coupons, referral and points.
- **Souvent achetés ensemble** on product pages (products often ordered together in the last 12 months, otherwise
  related products), with check boxes and a live total.
- **Cart suggestions**: "complete your pack" when a pack is started, plus up to 6 small add-ons you choose
  (cards, wrapping, accessories) added in one click.

### Added — occasions & seasons
- **Date of each occasion** (Marketing → Occasions & saisons): Fête des mères, Saint-Valentin, Ramadan, Aïd… with
  "every year" for fixed dates. Religious holidays move every year: enter their date each year. Saint-Valentin is
  set to 14 February by the update when it had no date.
- During the countdown (21 days by default): a **countdown strip** at the top of the shop, a countdown and the
  **last day to order** on the occasion page, and "commandez avant le …" on the products of the occasion.
  Last day to order = date − (production days + longest delivery time).

### Added — business customers
- **Espace entreprises** page (`/business`), **quote request** form (`/business/quote`, reference DQ-…, e-mail
  confirmation, staff notification) and **bulk order form** (`/business/order`, several products and quantities at
  once with the price breaks).
- **Pro accounts**: the customer asks from their account (company, ICE, sector); you approve with a discount
  (max 50 %) in Ventes → Comptes pros. The discount applies to every order while they are logged in and is shown as
  a line in the totals and on the order. E-mail on approval / refusal.
- **Quote requests** list in Ventes → Demandes de devis, with status, internal notes, WhatsApp reply and a button
  that opens a pre-filled quotation.

### Added — returns & support
- **SAV & retours** in the customer account: return, exchange, reprint or question, linked to an order line, with
  up to 3 photos (re-encoded, stored privately, never public). Rules: only delivered orders within the return
  window (14 days by default); personalised items are not taken back or exchanged for a change of mind, but are
  remade when damaged or defective; a photo is required for damage / print defects (can be turned off).
- **Back office** (Ventes → SAV & retours): conversation with the customer, internal notes, status, solution
  (refund, reprint, exchange, credit), counters, most frequent reasons, settings. The customer gets an e-mail for
  each visible answer. New permission `support.manage` (given to sales manager and customer support roles).
- "Un problème avec cette commande ?" card on the customer's order page.

### Added — WhatsApp messages
- Ready-made **WhatsApp message for each step** (confirmation, production, shipped, delivered, review request) with
  the customer's name, order number, total, address, carrier, tracking number and link. One click opens WhatsApp
  with the message filled in; you press "Send". No paid WhatsApp API is used and nothing is sent automatically.
- **Messages to send** list (Ventes → WhatsApp): orders whose current step has not been messaged yet. Templates in
  French and Arabic are editable. The WhatsApp menu is also on each order page.

### Added — speed & SEO
- **WebP copies** of the photos (Maintenance → Optimisation → Créer les copies WebP): a lighter copy is created
  next to each photo when it is smaller, and served instead; the original is kept. New uploads get their copy
  automatically once it is on; can be turned off at any time.
- **Product feed** for Google Merchant Center / Facebook catalogue (`/feed/products.xml`, off by default, SEO →
  Général).
- Product structured data now includes delivery details and the return policy (no returns for personalised
  products).
- **SEO check of the product** shown in the product form (score and what to complete).

### Added — profit reports
- **Bénéfice par commande** report: sales excluding tax − production cost (real cost of completed production jobs,
  otherwise the cost known at order time) − delivery cost paid to the carrier, with the margin %.
- **Liste d'achats** report: materials at or under their minimum stock, with the consumption of the last 30 days,
  days of stock left, suggested quantity and estimated amount. Both export to CSV.

### Database
- Migration `000019_packs_b2b_support`: `bundles`, `bundle_items`, `quote_requests`, `support_tickets`,
  `support_messages`, `whatsapp_log`; date columns on `product_tags`; business columns on `customers`.
  Seeder `13_packs_b2b_support`: settings and the Saint-Valentin date.

## [2.2.0] — 2026-12-03

### Added — personalised gifts
- **Gift designer** on the live preview: the customer zooms, moves (drag on the preview) and rotates their photo, and
  chooses the colour, size and position of the text. The settings are saved with the order and shown to the workshop.
- **Gift options at checkout** ("C'est un cadeau"): gift wrap (price set by you, added as an order line so it is on
  the invoice), printed message card, prices hidden in the parcel, recipient name and phone, requested delivery
  date (from the earliest possible day). Shown on the order, the work order and a printable **delivery slip + message
  card** (Commandes → Bon de livraison & carte). Settings in Marketing → Fidélité, parrainage & cadeaux.

### Added — wall art
- **Passe-partout** (white, ivory, black, wide) for framed posters and photo prints in the photo builder, drawn in the
  preview and priced; manageable in Produits → Options.
- **Three more frames**: silver, white floating frame, oak floating frame.
- **Compare the finishes** panel on wall art pages (canvas, poster, framed, photo paper).
- **Gallery wall composer** (`/gallery-wall`, "Composer mon mur"): 5 compositions (2 to 7 frames), an artwork per
  frame (closest size chosen automatically), wall preview, indicative total, everything added to the cart at once.

### Added — workshop
- **Print-ready files**: from the customer's original photo, framed as they chose, at the print size of the field,
  300 DPI with bleed (3 mm by default), downloadable from the customer visual and from the batch view.
- **Work order** shows the customer photos and the designer settings for each item.
- **To produce (by batch)** (Production → À produire): open jobs grouped by material / frame, by gift or by laser
  piece, with the requested delivery dates first; printable checklist.

### Database
- Migration `000018_gifts_wall_workshop`: gift columns on orders and carts, `mat` option group, `design` on
  customisations. Seeder `12_gifts_wall`: frames, passe-partout options, gift settings.

## [2.1.0] — 2026-12-03

### Changed — product view
- **Square, full-image product photos** in the shop, the home page and every product list (instead of the small
  artwork on a grey wall). Three more choices in Apparence → Thème → *Photos des produits*: portrait 4:5,
  landscape 4:3, or the artwork presented on a wall.
- **Hover effects** (*Effet au survol*): the second photo of the product appears (default), soft zoom, card that
  lifts, or none. Title underline animation; the favourites heart appears on hover.
- **Animations** (*Animations*, on by default): cards, categories, blog posts and section titles appear smoothly while
  scrolling (one after the other), photos fade in with a light shimmer while loading, buttons react, and pages
  change with a soft fade (browsers that support it). Turned off automatically for visitors who ask their device to
  reduce motion; can be turned off for everyone.
- Each theme has its own defaults (Galerie keeps the artwork-on-a-wall look).

## [2.0.2] — 2026-12-03

### Changed
- **The trade name (Paramètres → Société → Nom commercial) is now used everywhere**: text logo of the site, e-mail
  header, sender name and subjects, every French / Arabic text (WhatsApp messages, newsletter consent, gift card,
  referral, installer…), invoices and quotes (PDF), work orders, gift card visual, Google titles and structured data,
  admin footer. Nothing shows a fixed "BERRADI WALL ART" any more.
- **Changing the name replaces the old one in your saved texts too**: e-mail sender name, Google title / description,
  announcement bar and other settings, Arabic translations, pages made with the page builder, popups, FAQ, banners,
  blog, products, categories, collections, payment methods. The legal name (raison sociale) is never changed.
  A logo uploaded as an image must be replaced by you (Paramètres → Logo).

## [2.0.1] — 2026-12-03

### Fixed
- **"500 Erreur du serveur" after uploading a new version** when the database update (Maintenance → Mise à jour)
  had not been run yet: pages using the new tables (blog, inspiration, product pages…) failed. The update now runs
  by itself on the first visit after new files are uploaded, with a database backup taken just before (in
  Système → Sauvegardes). Normal visits only read one small file to check this. If the automatic update cannot run,
  the reason is written in the log and it is tried again 10 minutes later; Maintenance → Mise à jour still works.

## [2.0.0] — 2026-12-03

### Added — sales & marketing
- **Automatic promotions** (Marketing → Promotions): percent or fixed amount off, "buy X get Y free", free shipping;
  on the whole shop, a category, a product or a universe (wall art / gifts / laser); minimum amount or quantity;
  start and end dates; optional badge on product cards. The best promotion applies by itself (one at a time);
  a coupon can be added on top. Shown on the product page and as a separate line in the cart, checkout and orders.
- **Gift cards** (Marketing → Cartes cadeaux): readable codes (BWA-XXXX-XXXX-XXXX), amount, recipient, message,
  expiry, printable card, e-mail to the recipient, balance corrections and full history. The customer types the
  code in the cart; it is recorded as a **payment** on the order ("Carte cadeau"), so the order total and its VAT do
  not change and the courier only collects the rest. Cancelling the order gives the amount back to the card.
  Public page `/gift-card` to check a balance.
- **Abandoned carts** (Marketing → Paniers abandonnés): carts with an e-mail or phone left without ordering; e-mail
  reminder with a private link that restores the cart, WhatsApp button with a ready message; optional automatic
  reminder (once per cart, by the scheduled task).

### Added — loyalty & referral (all off until turned on in Marketing → Fidélité & parrainage)
- **Loyalty points**: earned when an order is delivered (customers with an account), spent in the cart as a discount
  (minimum, maximum % per order), taken back / given back when an order is cancelled or returned; history in the
  customer account and in the back office (manual adjustments).
- **Referral**: each customer has a code and a link `/r/CODE`; the new customer gets a discount on the first order,
  the referrer gets points when it is delivered.
- **Birthday coupon**: personal one-time code sent on the customer's birthday (only to customers who accepted e-mails).
- One cart field for coupon, gift card and referral codes.

### Added — admin productivity
- **CSV import / export** of products and variants (Excel friendly), with a preview (to create / to update / refused
  lines with the reason) before anything is written; new SKUs are created hidden.
- **More bulk actions**: change prices (+/− %, rounded to the dirham, or a new price, variants included), put on
  promotion (−X %), remove the promotion, set the stock, change the collection.
- **Dashboard card** "Marketing & ventes": live promotions, carts to follow up, gift card balance, loyalty points,
  best sellers of the month.

### Added — blog & inspiration
- **Blog** (Contenu → Blog): articles with categories, cover image, French and Arabic versions, simple formatting
  (rendered safely: HTML is never executed), linked products shown under the article, SEO fields, drafts and
  scheduled publication, preview, sitemap and article structured data.
- **Inspiration** page: photos customers sent with their (approved) reviews, linked to the products.
- Footer links: blog, inspiration, gift card.

### Database
- Migration `000017_marketing_loyalty_blog`: tables `promotions`, `gift_cards`, `gift_card_transactions`,
  `loyalty_ledger`, `referrals`, `posts`, `post_products`; columns for referral code / birthday (customers), personal
  coupons, cart codes and recovery link, order discount details / points / gift card amount.
- Seeder `11_marketing`: the internal "gift card" payment method (never offered at checkout) and default settings.

## [1.9.0] — 2026-11-30

### Added
- **Live photo preview** on personalised product pages: as soon as the customer picks a photo and types a name,
  they see it on a mock-up of the object — mug, bottle, T-shirt, cushion, puzzle, notebook, keychain (rectangle,
  heart or round, following the chosen option), phone case, mouse pad, magnets, snow globe, LED lamp, acrylic block,
  music plaque, engraved wood, cut-out name, neon (in the chosen colour), gift box, framed poster and canvas.
  Drawn in the browser (the photo is not sent anywhere for this). Found automatically from the product; the owner
  can choose another mock-up or turn it off (Produits → modifier → *Aperçu photo en direct*).
- **Favourites** ("Mes favoris"): heart on every product card and product page, counter in the header, page
  `/wishlist`. Visitors keep them on their device (random cookie, only its hash is stored); they join the
  customer's account at login. Included in the customer data export, deleted when a customer is anonymised.
- **Product comparison**: "Comparer" on product pages (up to 4), floating bar, page `/compare` with price, type,
  rating, sizes / options, personalisation, price breaks, mock-up before production and lead time (mobile friendly).
- **Order tracking**: progress bar, an icon and the date of every step reached, and a plain explanation of what
  happens next (including "a mock-up is waiting for your approval"); WhatsApp help button with the order number.
- **Photo reviews**: customers can add a photo to their review. Stored outside the web root, re-encoded (camera
  and location data removed) with a thumbnail, shown only after the review is approved ("Photos de nos clients"
  on the product page); staff can view it while moderating and remove only the photo.

### Database
- Migration `000016_mockups_wishlist`: `products.mockup`, table `wishlist_items`.

## [1.8.0] — 2026-11-29

### Added
- **Photo-gift catalogue (28 new product templates)** following the shop plan:
  - *Cadeaux photo*: acrylic photo keychain, double-sided metal keychain, phone case (brand / model / photo), mouse
    pad, photo snow globe, photo magnets (packs of 4 / 9 / 12, one photo per magnet);
  - *Art mural*: family portrait, couple line-art portrait, baby birth poster (name, date, time, weight, size, city),
    pet portrait, family name canvas, wedding canvas, city map, star map (date + place), anime-style portrait, car poster;
  - *Créations*: round LED photo lamp, music plaque with scannable code, wooden name plaque, acrylic photo block,
    custom neon, 3D name decoration;
  - *Coffrets*: anniversary, wedding, mother, graduation, baby and birthday gift boxes.
  Each has French/Arabic texts, sizes with dimensions, personalisation fields (photo, text, date, list), price
  breaks, "proof before production" where relevant, recipient / occasion tags and its category.
- **7 categories**: Magnets photo, Coques personnalisées, Bureau & tapis de souris, Néons & créations lumineuses,
  Coffrets cadeaux (under Cadeaux personnalisés), Portraits personnalisés and Affiches personnalisées (FR/AR).
- **One-click set-up** (Produits → Créer depuis un modèle): install the 15 priority products, the 28 new products or
  the whole library (46); products already in the catalogue are skipped. Products are created hidden, without
  photos, with indicative prices.
- **"Boutique cadeaux photo" home layout** in the page builder (slider, categories, products in tabs, "pour qui ?",
  portrait / poster / box tiles, gift finder, steps, reviews, FAQ, newsletter), prepared as a draft — as the home
  page if there is none, otherwise as a separate page so the current home page is never changed.

### Database
- No migration. Seeder `10_photo_gift_categories` adds the categories (idempotent).

## [1.7.3] — 2026-11-29

### Fixed
- **Photo upload disappearing on personalised products without variants** (e.g. "Mug magique personnalisé"):
  the live-price script looked for the first element marked as a price; on products without variants the real price
  was not marked, so it picked the personalisation field and replaced the upload button with the price text
  ("99,00 DH"). The price is now always marked, personalisation fields use their own marker, and the script only
  updates the price inside the price block.

## [1.7.2] — 2026-11-29

### Fixed
- **Turning on "Le client envoie sa photo" could silently fail.** If the printed area or the extra price was typed
  with a unit or a decimal ("20 cm", "20.25", "5 DH"), the whole product was refused with only "Veuillez corriger
  les champs indiqués" and no field highlighted — so the switch was not saved and no upload button appeared.
  These settings now accept what is typed naturally and keep the number.
- The error message now lists each problem (every form of the site).
- After saving, a confirmation says what the customer will see ("Ajouter ma photo" button, or "Personnaliser").

## [1.7.1] — 2026-11-29

### Fixed
- **"Le client envoie sa photo" now shows on the product page for wall art too.** Before, on a tableau the switch
  only enabled the photo builder, so no upload button appeared. Wall art now has a choice: "Ajouter ma photo" button
  on the product page (default: the photo is checked for quality, kept private and attached to the order line, the
  wall preview stays available) or the photo builder.
- Personalisation extras and price breaks update the displayed price on wall-art products as well.
- No database change.

## [1.7.0] — 2026-11-29

Database update: migration `000015` (product page style per product) — run *Maintenance → Update*.

### Wall preview for wall art only
- "Sur mon mur" and the wall mock-up (frame, shadow, wall background) are now kept for wall art (canvas, frame,
  poster, photo print, multi-panel, limited edition). Gifts and laser products show their real photo, in the shop
  and on the product page.

### Products: everything in one step
- **"Le client envoie sa photo"** switch on the product form: wall art → photo builder; gifts & laser → an
  "add my photo" upload on the product page (printed area, extra price, required or not). Switch off to remove it.
- **"Le client écrit un texte"** switch (label, max characters, extra price, required).
- When adding a product: option variants (e.g. Blanc, Noir × S, M, L) and quantity price breaks are created
  together with the product.
- **Product page style per product** (or the theme's).

### Product page styles
- Three more layouts: stacked photos (details stay in view), full-width gallery, centred boutique page; buy box
  styles (plain, framed card, card with shadow).
- Three more themes using them: **Galerie**, **Éditorial**, **Boutique** (11 themes in total).

### Optimisation (*Système → Optimisation*)
- Health score; server & speed checks (PHP, OPcache, GD / WebP, intl, debug, HTTPS, database up to date, recent
  backup, folders, memory, upload size) with how to fix each one.
- Catalogue quality: products without photo / with one photo, short descriptions, missing Google descriptions,
  images without description, products without category or Arabic title, categories without image, heavy images.
- One-click actions: compress images (batches, never larger), clear caches, optimise the database, clean old data,
  fill image descriptions, fill Google descriptions.

### Checked
- Crawl of 427 pages (back office, shop on mobile, shop in Arabic): no server error, PHP warning, JavaScript error
  or horizontal overflow.

## [1.6.0] — 2026-11-29

Themes now change the structure of the shop, a professional product page, and 8 more page-builder blocks.
No database change (just upload the files; *Maintenance → Update* is still recommended to clear caches).

### Themes = layouts, not only colours (*Apparence → Thème → Mise en page*)
- **Header**: classic (logo + large search), centred logo, or compact with the search behind an icon.
- **Product cards**: classic, button on the image, framed cards, marketplace (rounded photo, two-line title,
  rating first), minimal gallery.
- **Product page**: large photo + thumbnails, thumbnails on the side, or photo grid with the details beside.
- **Product details**: tabs under the page, or accordion next to the buy button.
- **Footer**: columns, centred, or minimal. **Spacing**: compact, normal, airy.
- Each of the 8 themes has its own combination (e.g. Atelier artisan: marketplace cards, side thumbnails,
  accordion; Luxe: centred logo, cards with button on the image, photo grid); every option can be changed.
  Theme cards show a small layout preview.

### Professional product page
- Gallery with arrows, counter, swipe on phones, hover zoom on photos, full-screen light box (keyboard, swipe).
- Badges on the photo (sale, new, best seller, personalisable).
- "You save X DH (−Y %)" that follows the chosen option.
- Real stock status (in stock / only N left / out of stock) or "made to order (N days)".
- Estimated delivery dates (production time + shipping delay), free-shipping threshold, WhatsApp question link.
- **Buy now** button (straight to checkout) next to Add to cart.
- Customer reviews with average and 5 → 1 star breakdown (approved, verified reviews only).

### Page builder: 8 new blocks (59 on a landing page in total)
- Slideshow, shop the look (photo with product points), products in tabs, reviews carousel, collections,
  photo mosaic, comparison table, gift finder (recipient + occasion + budget → filtered shop).

## [1.5.0] — 2026-11-29

Themes, popups, widgets and 16 more page-builder blocks. Database update: migration `000014` (popups)
(run *Maintenance → Update*). The shop keeps its current look until another theme is chosen.

### Themes (*Apparence → Thème*)
- 8 ready-made themes: **Classique BERRADI**, **Atelier artisan** (marketplace-style: white, warm orange, rounded
  buttons and cards, friendly fonts), **Minimal**, **Bohème**, **Luxe**, **Pastel cadeaux**, **Moderne**, **Nature**.
- Each theme sets colours, fonts (Latin and Arabic), button shape, card corners, light or dark menu and footer.
- Customisation on top of a theme: main colour, dark colour, background, fonts, Arabic font, buttons, cards, menu,
  footer; live contrast check; staff-only preview of any theme before saving; one click to go back to the theme.
- Every theme is tested for readable text (contrast ≥ 4.5:1 on body text, ≥ 3:1 on buttons).

### Popups (*Apparence → Popups*)
- Promotion (image, button, promo code to copy), newsletter sign-up (with consent), announcement, WhatsApp.
- Centred window, corner box, top or bottom bar; on opening, after a delay, after scrolling, on exit intent.
- Targeting by page (all, home, product pages, shop, landing pages, an address) and device; frequency (every page,
  once per visit, every X days, once); start / end dates; priority.
- Anonymous statistics: views, clicks, click-through rate, closes. Never shown on cart, checkout, customer area or
  payment pages; keyboard accessible (Escape, focus kept in the window).

### Widgets (*Apparence → Widgets*)
- Back-to-top button, sticky add-to-cart bar on phones, WhatsApp button (side, label), floating social bar,
  recently viewed products, payment methods under the buy button, free-shipping progress bar in the cart,
  share buttons (WhatsApp, Facebook, Pinterest, copy link — plain links, no external script). YouTube and Pinterest links.

### Page builder: 16 new blocks
- Tabs, columns, icon list, quotation, notice, scrolling band, promo tiles, offers & prices, steps, contact form,
  WhatsApp, social networks, before / after slider, map (loaded on click), featured product, recently viewed.

## [1.4.0] — 2026-11-29

Professional page builder (*Marketing → Éditeur de pages*), in the spirit of Elementor. Database update:
migration `000013` + new permission `pages.manage` (run *Maintenance → Update*). Until a page is published,
the site looks exactly as before.

### Visual editor
- Full-screen editor: block library, page structure with drag & drop, settings panel with **Content / Style /
  Advanced** tabs, live preview of the draft (click a block in the preview to edit it).
- Desktop / tablet / mobile preview, **French / Arabic** editing and preview (Arabic falls back to French).
- Automatic draft saving, **undo / redo** (Ctrl+Z / Ctrl+Y), Ctrl+S, copy / paste blocks between pages,
  duplicate, hide, move.
- **Publish** with a named version; **version history** (last 30) with restore into the draft.
- 20 blocks: banner (background or side image, mobile image, 2 buttons), heading, formatted text (bold, italic,
  links, lists), image + text, image, gallery with light box, video (YouTube / Vimeo loaded only on click),
  button (incl. WhatsApp), space, call to action with promo code to copy, countdown (hidden when the offer ends),
  icon boxes / cards / steps, key figures, client logos, Q&A (own or site FAQ), newsletter, products (best sellers,
  new, on sale, category, universe, recipient, occasion or hand-picked; grid or slider), categories, real
  customer reviews, recipients & occasions.
- Style on every block: background (colours of the brand, custom colour, image with darkening), text colour,
  accent colour, width (centred, narrow, wide, full), alignment, spacing, card effect; advanced: anchor,
  hide on mobile / desktop, appearance animation, **start / end dates**.

### Pages
- **Home page**: the 15 existing sections become movable blocks (hide, reorder, schedule), mixed with new blocks.
- **Product page templates** for all products, a universe, a category or one product (most specific wins);
  the buy box is always kept; `{product}` inserts the product name.
- **Landing pages** `/p/{slug}` with FR / AR title, Google title & description, noindex option, footer link,
  sitemap, canonical / hreflang. Starters: blank, promotions, corporate gifts, celebration.
- Safety: every layout is re-checked on the server (allowed blocks and options, local or https links only,
  images from the site's upload folder, existing products), texts are always escaped, previews are never indexed
  or tracked.

## [1.3.0] — 2026-11-28

Gift-shop storefront: a header and navigation built like the big personalised-gift shops, in BERRADI's own
colours and wording. Database update: migration `000012` + seed data (run *Maintenance → Update*). Products,
orders and prices are unchanged.

### Header & navigation
- New header: large search bar, account / order tracking / basket (with count) icons, and a category bar.
- **Mega menus** for each universe (wall art, personalised gifts, laser): "Je cherche…" picture tiles, all
  categories, "Pour qui ?" and "Par occasion" columns. Built automatically from categories that have products and
  photos — nothing to maintain. On phones it becomes an accordion menu.
- **Announcement strip** (two messages under the menu, FR / AR, optional link): *Contenu boutique → Bandeau d'annonces*.

### Recipients & occasions
- 12 recipients (Maman, Papa, Femme, Mari, Couple, Grands-parents, Enfants, Bébé, Amis, Collègues, Enseignants)
  and 12 occasions (Anniversaire, Mariage, Naissance, Fête des mères / pères, Aïd, Ramadan, Saint-Valentin,
  Diplôme, Entreprise, Crémaillère, Merci), in French and Arabic.
- Tick them on each product (*Produits → produit → « Pour qui ? / Occasions »*); the gift templates are tagged already.
- Pages `/gifts-for/{slug}` and `/occasion/{slug}`, "Pour qui ?" and "Occasion" filters in the shop. A recipient
  or occasion only appears once at least one active product has it.

### Landing pages & product cards
- Universe pages: hero with photo collage and "add a photo / add a text" bubbles, recipient pills, categories as
  round icons, occasions grid, information tabs, FAQ and real customer reviews; 4 products per row.
- Product cards: "Photo" / "Texte" badges and a direct button — *Ajouter au panier* (simple product),
  *Choisir* (variants), *Personnaliser* (personalised product).
- Home page: "Pour qui ?" and occasions section. Footer: accepted payment methods.
- Duplicating a product now also copies variants' Arabic texts, personalisation fields, price breaks, bill of
  materials and recipient / occasion tags.

## [1.2.0] — 2026-11-28

From a wall-art shop to a complete print shop. Database update: migration `000011` + seed data (run
*Maintenance → Update*). Existing products, orders and the photo builder are unchanged.

### Personalised gifts & CO2 laser
- New product families: printed gifts (sublimation / DTF), textiles, stationery, other gifts, laser engraving,
  laser cutting — next to the six wall-art types. Storefront universes `/wall-art`, `/personalized-gifts`,
  `/laser-engraving` (menu, home page, sitemap, SEO pages).
- **Option variants** (up to two dimensions, e.g. Colour × Size) with colour swatches, Arabic values and a generator.
- **Personalisation fields** per product: short text, message, photo, font, choice list, date — required or not,
  length limits, extra price, printed area for photos (resolution check); FR/AR labels.
- Private photo upload on the product page (same protected storage as the photo builder); someone else's photo is refused.
- **Quantity price breaks** (corporate gifts, weddings), minimum / maximum quantity, lead time, **proof (BAT)** before production.
- Personalised lines are never merged in the cart; the personalisation follows the order everywhere: cart,
  confirmation, e-mails, customer area, admin order, work order, production job, artwork review, invoice line.
- **Template library** (19 products): photo mug, magic mug, steel bottle, t-shirt, cushion, puzzle, A5 notebook,
  wooden keychain, engraved cutting board, wooden box, acrylic LED lamp, engraved photo frame, cut-out name sign,
  wall decoration, coasters, leather keychain, bookmark, acrylic office sign — created hidden with indicative prices.

### Production & stock
- Production route per family: sublimation `print → press`, laser `engrave → assemble`, stationery
  `print → cut → assemble`, wall art unchanged; the laser (or press / printer) is pre-selected on the stage.
- **Bill of materials** per product or variant (blank mug, plywood sheet fraction, LED base…), consumed when the
  object is made (print for printed goods, engraving for laser).
- Machines record their work area: the **Laser CO2 4040** (40 × 40 cm) is seeded; laser variants larger than the
  bed show a warning. Common blanks and laser sheets are seeded as stock items at zero quantity and zero cost.

## [1.1.0] — 2026-11-27

Database update: migration `000010` (run *Maintenance → Update*). Nothing changes on the storefront until you
configure it: no tracking ID is set and card payment stays off until CMI credentials are entered.

### Payment methods (back office)
- New page *Finance → Payment methods*: names, descriptions and instructions in French and Arabic, order, active
  state, minimum / maximum order amount per method (e.g. cash on delivery up to 3 000 DH), new offline methods
  (Cash Plus, cheque…); methods already used are deactivated, never deleted; one offline method always stays active.
- **Card payment with CMI** (3-D Secure hosted page, hash v3): credentials encrypted, test / live mode, notification
  URL shown; the order is marked paid only by CMI's signed server callback (tampering, other merchant, other currency
  and replays refused); team alert; "Pay by card" from the order tracking page if the payment failed.
- PayPal explained as unavailable (it does not accept MAD). Arabic texts for the default payment methods.

### "Sur mon mur" studio (product pages)
- Full-screen studio with three modes: **Creative** (5 rooms drawn to real scale, wall colours incl. a custom one,
  floors, day / evening light), **My photo** and **Camera (pro)** (live rear camera, level indicator, capture).
- Real size everywhere: sizes switch live (in sync with the product form), multi-panel artworks, frames; on photos,
  visible-wall-width slider or **calibration with a reference object** (A4 sheet, door).
- Drag with finger, mouse or keyboard; download or share the composed image with the size caption.
- Everything stays on the visitor's device; `camera=(self)` only on product pages.

### SEO tools
- *Marketing → SEO tools*: default title/description with live Google preview and length counters; verification
  codes (Google, Bing, Yandex, Pinterest, Facebook domain), X/Twitter account; local-business schema (type,
  opening hours, GPS, price range); extra robots.txt rules.
- Per-page titles, descriptions and noindex in French and Arabic for the fixed pages (noindex pages leave the sitemap).
- 301/302 redirects (only for URLs that would be 404, query string kept, no chains) and a **404 monitor** with
  one-click redirect.
- Catalogue **SEO audit** with score and fixes per product / category / collection; Google preview on the product form.

### Tracking & pixels
- *Marketing → Tracking & pixels*: Google Analytics 4, Google Tag Manager, Google Ads (purchase conversion),
  Meta Pixel, TikTok, Snapchat, Pinterest, Microsoft Clarity — IDs validated.
- **Consent banner** (analytics / advertising, law 09-08 / CNDP); nothing loads before consent; no inline script.
- E-commerce events for every provider: view_item, add_to_cart, begin_checkout, purchase (once per order),
  search, generate_lead, sign_up, WhatsApp/phone contact.
- **Meta Conversions API** (server side, consent required, hashed customer data, same event id as the pixel),
  sent by the cron with retries; test button.
- Content-Security-Policy now built per response: only the hosts of the enabled tags are allowed.

### Fixes
- Validation rules may contain `|` inside a regular expression when written as an array (used by the new forms).

## [1.0.0] — 2026-11-27

First production release. Built in nine phases; each phase below was tested end to end before the next one.

### Phase 9: optimization, back-office completion, release
- **Performance**: dashboard monthly figures and finance cash flow computed with grouped queries
  (dashboard 90 → 33 SQL queries, finance 189 → 25); products report aggregated before joining.
  All back-office pages under ~200 ms on 20 000 orders.
- Debug profiling headers (`X-Debug-Time`, `X-Debug-Queries`, `X-Debug-Repeated`, `X-Debug-Slow`) when `APP_DEBUG=true`.
- Long-lived cache headers for versioned assets, 30 days for images, gzip for text, WOFF2/WebP types.
- New back-office screens: **Shipping** zones and city rates (accent-insensitive duplicate check),
  **Coupons** (percent/fixed/free shipping, conditions, used codes deactivated instead of deleted),
  **Reviews** moderation (publish, feature, remove), **Store content** (banners, customer gallery with
  consent, FAQ — French and Arabic), **Newsletter** (subscribers, CSV export, unsubscribe).
- Customers can review products of delivered orders (verified purchase, moderated before publication).
- *Maintenance → Update* resets OPcache; security check warns about a leftover static `robots.txt`.
- Fixed: a validation rule containing `|` inside a regular expression was split into two rules (banner links).
- Fixed: newsletter toolbar and shipping rate form overflowing at phone width; user text in the other
  language now uses `dir="auto"` (punctuation on the correct side in RTL).
- Documentation: user guide (French), cPanel deployment with update procedure and troubleshooting,
  architecture notes on performance, `bin/build-release.sh`.

### Phase 8: reports, SEO, notifications, retention, backups, security
- `hreflang` alternates, localized canonical, dynamic `sitemap.xml` and `robots.txt`, `X-Robots-Tag` on private areas.
- Ten reports with Excel-safe CSV export; team notifications (bell); e-mail log with retry.
- Data retention purges, customer data export, pure-PHP database backups (manual + daily), security self-check.
- Fixed an open redirect through look-alike referrers.

### Phase 7: quotations, invoices, PDF, finance
- Quotations accepted online and converted to orders; invoices numbered at issue with frozen company identity and
  integrity hash; credit notes; French/Arabic PDF (Arabic shaping); payments, refunds, expenses, finance overview.

### Phase 6: orders, artwork, production, stock
- Order workflow with history, phone/WhatsApp orders, shipments; single-use artwork proof links; production jobs
  with ordered stages; materials with weighted average cost, purchases and suppliers.

### Phase 5: back office
- Dashboard, products and variants, categories, collections, customers, print options, team and roles, maintenance.

### Phase 4: cart and checkout
- Guest or account checkout, coupons, shipping by city, cash on delivery / bank transfer, customer area.

### Phase 3: custom wall-art builder
- Private photo upload, per-panel cropping (1–5 panels), supports, frames, live server-side pricing, DPI warnings.

### Phase 2: storefront
- Home, shop with filters, categories, collections, product pages, FAQ, contact, newsletter, schema.org.

### Phase 1: foundation
- MVC core, database schema and migrations, web installer, authentication, roles and permissions, settings, FR/AR.

## Updating from a pre-release build
Follow *docs/DEPLOYMENT_CPANEL.md → Updating*. Delete `public/robots.txt` (it is generated since Phase 8).
