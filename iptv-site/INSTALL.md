# Streaming subscription website — install on cPanel shared hosting

A complete PHP + MySQL website: home page and SEO pages, customer accounts, crypto checkout, automatic activation on MegaOTT, and an admin dashboard. No WordPress, Composer or Node needed.

**Requirements:** PHP 8.1 or newer with these extensions: pdo_mysql, sodium, curl and mbstring. These are standard on cPanel; choose the version in **MultiPHP Manager**. You also need MySQL 5.7+ or MariaDB 10.3+, and an SSL certificate (cPanel AutoSSL is enough).

## 1. Upload
1. cPanel → **File Manager** → open `public_html` (or the folder of your domain/subdomain).
2. **Upload** `iptv-site.zip`, right-click → **Extract**. Move the *contents* of the extracted `iptv-site/` folder into `public_html` so that `index.php` sits directly in `public_html`.
3. Make sure hidden files are shown (Settings → *Show Hidden Files*) and that `.htaccess` was extracted.

## 2. Database
cPanel → **MySQL® Databases**:
1. Create a database (e.g. `cpuser_stream`).
2. Create a user with a strong password.
3. **Add user to database** → *ALL PRIVILEGES*.

## 3. Run the installer
Open `https://your-domain.com/install/` and fill in:
- Database name, user, password (host is usually `localhost`).
- Site URL (`https://your-domain.com`), **site name** (your brand, e.g. the name you sell under), currency.
- Admin name, email, password (10+ characters).
- Keep “Add demo plans” ticked to start with 1/3/6/12-month plans you can edit.

Then **delete the `install` folder** in File Manager.

If the installer cannot write `app/config.php`, it shows the file content — create `app/config.php` in File Manager and paste it.

## 4. Turn on HTTPS
After SSL is active, edit `.htaccess` and remove the `#` in front of the two *Force HTTPS* lines.

## 5. Cron job (required)
cPanel → **Cron Jobs** → *Once Per Minute* (`* * * * *`):

```
php /home/CPANELUSER/public_html/cron.php >/dev/null 2>&1
```

Replace `CPANELUSER` with your cPanel username (shown in the right sidebar). If `php` is not found, use `/usr/local/bin/php`. The cron retries activations, expires unpaid orders after 48 h and sends expiry reminders.

## 6. Crypto payments (Admin → Settings → Crypto payments)
You can enable one or more methods.

**NOWPayments** — BTC, USDT, ETH, LTC and 100+ coins (card *NOWPayments — connect*):
1. Click **Open NOWPayments**, sign up or sign in, and add your payout wallet.
2. In the NOWPayments dashboard, create an **API key** and generate an **IPN secret key**.
3. Paste both into the card and click **Connect NOWPayments**. The site checks the key live with NOWPayments, saves both keys encrypted, shows your enabled coins and switches the method on.

You don't have to enter a callback URL in NOWPayments: the site sends `https://your-domain.com/webhook/nowpayments` with every invoice. NOWPayments has no "Authorize" page like BTCPay, which is why you copy the two keys once. **Test connection** and **Disconnect** are on the same card.

**BTCPay Server** — Bitcoin / Lightning, on your own server or with a BTCPay host:
1. At the top of **Settings → Crypto payments**, enter your BTCPay address (e.g. `https://btcpay.yourdomain.com`) and click **Connect BTCPay**.
2. BTCPay opens: sign in and click **Authorize**. The site asks only for: view stores, create invoices, view invoices, manage webhooks.
3. You come back to Settings. The API key is saved (encrypted), and the webhook `https://your-domain.com/webhook/btcpay` is created with its secret. BTCPay payments are switched on. If you have several stores, choose one first.

**Disconnect** removes the settings and revokes the key in BTCPay. The manual fields under *BTCPay Server — advanced* still work if you prefer to paste the API key, store ID and webhook secret yourself. Your site must use HTTPS, because BTCPay must be able to reach the webhook URL.

**Direct wallet transfer** — no third party. Add lines like `USDT (TRC20)|Txxxx…`. Customers paste their TXID. Check it on a block explorer, then click **Confirm payment & activate** on the order.

A subscription is activated **only** after a verified payment: a signed webhook that is re-checked with the gateway API, with matching amount and currency, or your manual confirmation. Visiting the “success” page never activates anything.

## 7. MegaOTT automatic activation (Admin → Settings → MegaOTT)
1. In MegaOTT, create an API token with: `user_read, package_read, subscription_read, subscription_create, subscription_extend, subscription_activate, subscription_deactivate`.
2. Paste the token → Save → **Test connection** (shows your credit) → **Load packages**.
3. **Admin → Plans**: choose the MegaOTT package for each plan.
4. Tick the confirmation box, choose **Live**, Save. Place one real test order and check the line in your MegaOTT panel.

In **Manual** mode (the default), each paid order waits in **Activation queue**. Create the line in your panel, then enter the details there. The customer is notified.

How activation stays safe:
- **One job per paid order.** Duplicate webhooks create nothing extra.
- **New lines:** the username is chosen before sending. If MegaOTT times out, the site looks the username up before trying again, so it never creates a duplicate line.
- **Renewals:** extend the exact line the customer selected. The expiry is compared before and after, so a timeout never causes a double extension.
- **Clear errors** (bad token, plan without a package) go to *Needs attention* with the reason.

## 8. Your brand, content and SEO
- **Pages & builder (Admin → Website):** edit the home page visually, like Elementor. Click a section in the preview to edit it, drag sections to reorder them, add new ones (hero, feature cards, app showcase, pricing, comparison table, image + text, reviews, steps, stats, devices, support, FAQ, blog, call to action, video, text, spacer, custom HTML), hide or duplicate them, and switch between desktop, tablet and phone preview. **Save draft** keeps your changes private; **Publish** makes them live. Every publish is kept in **History** so you can go back. You can also create extra pages (for example `/sports`), each with its own SEO title, description and social image.
- **Appearance & menus:** logo upload, colors, font, header style, header and footer menus, social links, announcement bar, chat bubble, custom CSS and code for the head/body.
- **Media library:** upload JPG, PNG, WebP or GIF images (max 8 MB). They are stored in `uploads/`; keep that folder writable (permission 755).
- **Promo codes (Admin → Sales):** percent or fixed discounts, limits per plan, per customer, new customers only, usage cap and expiry dates.
- **Settings → SEO:** home title and description, social image, Google Search Console code, Analytics ID. Submit `https://your-domain.com/sitemap.xml` in Search Console.
- **Settings → Legal:** your Terms, Privacy and Refund texts. Built-in templates are used until you add your own; have them reviewed.
- **Blog (SEO):** guides with their own meta title and description. They are added to the sitemap automatically.

The sample home page text and images are original placeholders. Replace them with your own photos and wording. The "Reviews" section ships hidden with example quotes; only publish real reviews from real customers.

## 8a. Customer portal (what customers see after signing in)
Customers land on a full-page dashboard: status cards, account details with hidden login details they can reveal, a dismissible notice, quick actions, and recent transactions and tickets. The menu has My Accounts, Apps & Guides, Plans & Billing, Transactions, Referrals & Gifts and Support. There is a light/dark switch and a collapsible menu, and it works on phones.
- **Admin → Customer portal:** edit the dashboard notice, the web player link (Start Watching), the sidebar cards, gift-code validity, ticket categories, the Apps & Guides page (release banner, QR code link, one tab per device with downloader code, download/store links and numbered steps, what's new, other players) and the Plans & Billing texts (what's included, secure payment, crypto guides). Only add download links and codes you are allowed to distribute, and never put login details in a QR link.
- **Gift codes (Admin → Sales):** customers buy any plan "as a gift". When the payment is confirmed they get a single-use code (XXXX-XXXX-XXXX) that expires; the recipient redeems it in Referrals & Gifts for a new account or to renew one of theirs, and it is activated through the normal queue. A code can only be used once even with simultaneous attempts. Refunding an unused gift cancels the code; you can also cancel a code with a reason.
- **Support tickets (Admin → Sales):** customers open private tickets with a category and an optional account/order. You reply from the ticket page (the customer sees it in the portal and gets an email) or add internal notes they never see.
- **Referral codes:** besides the link, a customer can enter a friend's code on Plans & Billing before their first purchase. Gift redemptions never earn referral days.

## 8b. Visitor analytics and reports
- **Visitor analytics** is built in and runs on your own server (no third-party tracker): visitors, page views, sessions, visit time, bounce rate, conversion, live visitors, top pages, traffic sources (Google, social, AI assistants, referrals, UTM campaigns), devices, browsers, operating systems, countries, languages, landing pages, busiest hours and a sign-up → checkout → paid funnel. Each order records the traffic source that brought the customer.
- Countries only appear when the site is behind Cloudflare (free plan) or your host sends a GeoIP country header.
- Bots, admins, link prefetches and excluded IPs are not counted. In **Settings → Analytics** you can respect Do-Not-Track, exclude IPs, turn cookies off and set how long data is kept (the cron job deletes older data).
- **Sales reports**: revenue by day, plan, payment method and source, plus CSV exports (orders, customers, subscriptions, visits, pages). Exports never contain passwords or keys and are written to the **Audit log**.
- **System status** shows PHP version, required extensions, folder permissions, the last cron run and the error log.

Every public page has a title, description, canonical URL, Open Graph/Twitter tags and JSON-LD: Organization, WebSite, Product/Offer per plan, FAQPage, BreadcrumbList and BlogPosting. Pages use clean URLs (`/pricing`, `/blog/your-post`), and private pages are `noindex` and disallowed in robots.txt.

## 9. Email
By default the server's `mail()` is used. For better delivery, create a mailbox in cPanel (e.g. `no-reply@your-domain.com`) and enter its SMTP details in **Settings → Email**. Use host `mail.your-domain.com`, port 587 with STARTTLS or 465 with SSL.

## Security notes
- `app/`, `storage/` and dotfiles are blocked by `.htaccess`. Secrets (API keys, SMTP password, customers’ line passwords) are encrypted with the key in `app/config.php`. **Back up `app/config.php`**: without it, stored secrets cannot be decrypted.
- Passwords are hashed. Every form has CSRF protection, logins and forms are rate-limited, and sensitive admin actions are written to the audit log.
- Only sell streams you are licensed to distribute.

## Updating
Upload new files over the old ones, but keep `app/config.php`, `storage/` and `uploads/`. Do not upload the `install/` folder again. Database changes are applied automatically on the next page visit (you will see the new menu items in the admin).
