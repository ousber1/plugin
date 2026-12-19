<?php defined('APP') || exit;
$tabs = ['general' => 'General', 'appearance' => 'Appearance & menus', 'home' => 'Content lists', 'seo' => 'SEO', 'analytics' => 'Analytics', 'legal' => 'Legal pages', 'payments' => 'Crypto payments', 'provisioning' => 'MegaOTT', 'email' => 'Email'];
$tab = isset($tabs[$tab]) ? $tab : 'general';
$v = static fn(string $k) => e(App\Settings::get($k, ''));
$secret = static function (string $k, string $label) {
    $has = (string) App\Settings::get($k, '') !== '';
    return '<label>' . e($label) . '<input type="password" name="' . e($k) . '" autocomplete="new-password" placeholder="' . ($has ? 'Saved — leave blank to keep' : 'Not set') . '"></label>';
};
$chk = static fn(string $k, string $label) => '<label class="check"><input type="checkbox" name="' . e($k) . '" value="1"' . (App\Settings::get($k) === '1' ? ' checked' : '') . '> ' . e($label) . '</label>';
?>
<div class="a-title"><div><h1>Settings</h1><p>Branding, content, SEO, payments and activation.</p></div></div>
<nav class="a-tabs"><?php foreach ($tabs as $k => $l) : ?><a href="<?= e(url('admin/settings?tab=' . $k)) ?>"<?= $tab === $k ? ' aria-current="page"' : '' ?>><?= e($l) ?></a><?php endforeach; ?></nav>
<?php if ($tab === 'payments') :
    $npConnected = (string) App\Settings::get('nowp_api_key', '') !== '' && (string) App\Settings::get('nowp_ipn_secret', '') !== '';
    $coins = array_filter(explode(',', (string) App\Settings::get('nowp_coins', ''))); ?>
<section class="a-card connect-card np">
    <div class="connect-head"><span class="k-ic violet"><?= icon('globe', 22) ?></span><div><h2>NOWPayments — connect</h2><p class="muted small">BTC, USDT, ETH, LTC and 100+ coins. Paste two keys from your NOWPayments account; the site checks them live and turns the method on.</p></div>
        <?php if ($npConnected) : ?><span class="pill pill-ok">Connected</span><?php endif; ?></div>
    <?php if ($npConnected) : ?>
        <dl class="dl">
            <div><dt>API key</dt><dd class="mono"><?= e(App\Crypt::mask((string) App\Settings::get('nowp_api_key'))) ?></dd></div>
            <div><dt>Coins enabled</dt><dd><?= $coins ? e(strtoupper(implode(', ', array_slice($coins, 0, 12)))) . (count($coins) > 12 ? ' +' . (count($coins) - 12) . ' more' : '') : 'All coins in your NOWPayments settings' ?></dd></div>
            <div><dt>Payment notifications</dt><dd>Sent automatically to <code><?= e(abs_url('webhook/nowpayments')) ?></code> with every invoice</dd></div>
            <?php if ($t = App\Settings::get('nowp_checked_at')) : ?><div><dt>Last checked</dt><dd><?= e(fmt_date((string) $t, true)) ?></dd></div><?php endif; ?>
        </dl>
        <div class="connect-actions">
            <form method="post" action="<?= e(url('admin/nowpayments/test')) ?>"><?= App\Csrf::field() ?><button class="btn btn-ghost btn-sm"><?= icon('refresh', 16) ?> Test connection</button></form>
            <form method="post" action="<?= e(url('admin/nowpayments/disconnect')) ?>"><?= App\Csrf::field() ?><button class="btn btn-ghost btn-sm" data-confirm="Disconnect NOWPayments?">Disconnect</button></form>
        </div>
    <?php else : ?>
        <ol class="np-steps">
            <li><span>1</span><div><strong>Open your NOWPayments account</strong><small>Sign up or sign in, and add the wallet where you want to receive payouts.</small><a class="btn btn-ghost btn-sm" href="https://account.nowpayments.io/" target="_blank" rel="noopener noreferrer"><?= icon('external', 16) ?> Open NOWPayments</a></div></li>
            <li><span>2</span><div><strong>Copy your keys</strong><small>In the NOWPayments dashboard settings, create an <b>API key</b> and generate an <b>IPN secret key</b> (instant payment notifications). You don't need to enter a callback URL there — the site sends it with every invoice.</small></div></li>
            <li><span>3</span><div><strong>Paste them here and connect</strong>
                <form class="form" method="post" action="<?= e(url('admin/nowpayments/connect')) ?>"><?= App\Csrf::field() ?>
                    <div class="row2"><label>API key<input name="nowp_api_key" autocomplete="off" required placeholder="XXXXXXX-XXXXXXX-XXXXXXX-XXXXXXX"></label><label>IPN secret<input type="password" name="nowp_ipn_secret" autocomplete="new-password" required></label></div>
                    <div class="btn-row"><button class="btn btn-primary"><?= icon('bolt', 18) ?> Connect NOWPayments</button></div>
                </form></div></li>
        </ol>
    <?php endif; ?>
</section>
<?php endif; ?>
<?php if ($tab === 'payments') :
    $btConnected = (string) App\Settings::get('btcpay_api_key', '') !== '' && (string) App\Settings::get('btcpay_webhook_secret', '') !== '';
    $pending = json_decode((string) App\Settings::get('btcpay_pending_stores', ''), true) ?: []; ?>
<section class="a-card connect-card">
    <div class="connect-head"><span class="k-ic amber"><?= icon('bolt', 22) ?></span><div><h2>BTCPay Server — one-click connect</h2><p class="muted small">Sign in to your BTCPay, click <strong>Authorize</strong>, and the API key, store and webhook are set up for you.</p></div>
        <?php if ($btConnected) : ?><span class="pill pill-ok">Connected</span><?php endif; ?></div>
    <?php if ($pending) : ?>
        <form class="form" method="post" action="<?= e(url('admin/btcpay/store')) ?>"><?= App\Csrf::field() ?>
            <label>Which store should receive payments?<select name="store"><?php foreach ($pending as $id => $name) : ?><option value="<?= e($id) ?>"><?= e($name) ?></option><?php endforeach; ?></select></label>
            <div class="btn-row"><button class="btn btn-primary">Use this store</button></div>
        </form>
    <?php elseif ($btConnected) : ?>
        <dl class="dl"><div><dt>Server</dt><dd><?= $v('btcpay_url') ?></dd></div><div><dt>Store ID</dt><dd class="mono"><?= $v('btcpay_store') ?></dd></div><div><dt>Webhook</dt><dd><?= App\Settings::get('btcpay_webhook_id') ? 'Created automatically (#' . $v('btcpay_webhook_id') . ')' : 'Entered manually' ?> → <code><?= e(abs_url('webhook/btcpay')) ?></code></dd></div></dl>
        <div class="connect-actions"><form method="post" action="<?= e(url('admin/btcpay/disconnect')) ?>"><?= App\Csrf::field() ?><button class="btn btn-ghost btn-sm" data-confirm="Disconnect BTCPay and revoke its API key?">Disconnect</button></form>
        <form method="post" action="<?= e(url('admin/btcpay/connect')) ?>"><?= App\Csrf::field() ?><input type="hidden" name="btcpay_url" value="<?= $v('btcpay_url') ?>"><button class="btn btn-ghost btn-sm"><?= icon('refresh', 16) ?> Reconnect</button></form></div>
    <?php else : ?>
        <form class="connect-row" method="post" action="<?= e(url('admin/btcpay/connect')) ?>"><?= App\Csrf::field() ?>
            <input name="btcpay_url" value="<?= $v('btcpay_url') ?>" placeholder="https://btcpay.yourdomain.com" required aria-label="BTCPay Server address">
            <button class="btn btn-primary"><?= icon('bolt', 18) ?> Connect BTCPay</button>
        </form>
        <p class="muted small">Don't have a server? Use a BTCPay host, or install it with BTCPay's one-click deployment. You need a store with a wallet set up.</p>
    <?php endif; ?>
</section>
<?php endif; ?>
<form class="a-card form settings" method="post" action="<?= e(url('admin/settings')) ?>" enctype="multipart/form-data"><?= App\Csrf::field() ?><input type="hidden" name="tab" value="<?= e($tab) ?>">
<?php if ($tab === 'general') : ?>
    <div class="row2"><label>Site name<input name="site_name" value="<?= $v('site_name') ?>" required></label><label>Tagline<input name="tagline" value="<?= $v('tagline') ?>"></label></div>
    <label>Currency (ISO code)<input name="currency" value="<?= $v('currency') ?>" maxlength="3"></label>
    <div class="row3"><label>Support email<input type="email" name="support_email" value="<?= $v('support_email') ?>"></label><label>WhatsApp number<input name="support_whatsapp" value="<?= $v('support_whatsapp') ?>" placeholder="+1 555 000 0000"></label><label>Telegram link<input name="telegram_url" value="<?= $v('telegram_url') ?>" placeholder="https://t.me/…"></label></div>
    <label>Referral reward (days per friend's first purchase, 0 = off)<input type="number" min="0" name="referral_days" value="<?= $v('referral_days') ?>"></label>
<?php elseif ($tab === 'appearance') : $logo = (string) App\Settings::get('logo_path'); $fontsList = ['Plus Jakarta Sans', 'Inter', 'Poppins', 'Manrope', 'Outfit', 'Montserrat', 'Cairo', 'Tajawal', 'System']; ?>
    <p class="hint">Change the look of the public site. The home page sections are edited visually in <a href="<?= e(url('admin/pages')) ?>">Pages & builder</a>.</p>
    <fieldset><legend>Logo & colors</legend>
        <div class="logo-row"><?php if ($logo !== '') : ?><img src="<?= e(url($logo)) ?>" alt="Current logo" class="logo-pv"><?php else : ?><span class="logo-pv empty">Text logo</span><?php endif; ?>
            <label>Upload logo <small class="muted">(PNG/WebP with transparent background, about 280×72)</small><input type="file" name="logo_file" accept="image/png,image/webp,image/jpeg,image/gif"></label>
            <?php if ($logo !== '') : ?><label class="check"><input type="checkbox" name="logo_remove" value="1"> Use text logo instead</label><?php endif; ?></div>
        <div class="row4"><label>Accent (buttons, links)<input type="color" name="accent" value="<?= $v('accent') ?>"></label><label>Highlight (badges)<input type="color" name="gold" value="<?= $v('gold') ?>"></label><label>Page background<input type="color" name="theme_bg" value="<?= $v('theme_bg') ?>"></label><label>Card background<input type="color" name="theme_card" value="<?= $v('theme_card') ?>"></label></div>
        <div class="row3"><label>Font<select name="theme_font"><?php foreach ($fontsList as $fo) : ?><option<?= App\Settings::get('theme_font') === $fo ? ' selected' : '' ?>><?= e($fo) ?></option><?php endforeach; ?></select></label>
            <label>Corner roundness (px)<input type="number" name="theme_radius" min="0" max="28" value="<?= $v('theme_radius') ?>"></label>
            <label>Header style<select name="header_style"><option value="floating"<?= App\Settings::get('header_style') === 'floating' ? ' selected' : '' ?>>Floating glass bar</option><option value="solid"<?= App\Settings::get('header_style') === 'solid' ? ' selected' : '' ?>>Solid full width</option></select></label></div>
        <p class="muted small">Cairo and Tajawal support Arabic text.</p>
    </fieldset>
    <fieldset><legend>Header menu</legend>
        <label>Menu links <small class="muted">one per line: Label|Link (e.g. Plans|/#plans, Blog|/blog, Setup|/firestick-setup)</small><textarea name="nav_menu" rows="6"><?= $v('nav_menu') ?></textarea></label>
        <div class="row2"><label>Header button text<input name="header_cta_text" value="<?= $v('header_cta_text') ?>"></label><label>Header button link<input name="header_cta_url" value="<?= $v('header_cta_url') ?>"></label></div>
    </fieldset>
    <fieldset><legend>Footer</legend>
        <label>Footer text<textarea name="footer_about" rows="2" placeholder="Defaults to your tagline"><?= $v('footer_about') ?></textarea></label>
        <label>Footer links <small class="muted">one per line: Column|Label|Link</small><textarea name="footer_menu" rows="8"><?= $v('footer_menu') ?></textarea></label>
        <div class="row3"><label>Facebook<input name="social_facebook" value="<?= $v('social_facebook') ?>" placeholder="https://"></label><label>Instagram<input name="social_instagram" value="<?= $v('social_instagram') ?>" placeholder="https://"></label><label>X / Twitter<input name="social_x" value="<?= $v('social_x') ?>" placeholder="https://"></label></div>
        <div class="row2"><label>YouTube<input name="social_youtube" value="<?= $v('social_youtube') ?>" placeholder="https://"></label><label>TikTok<input name="social_tiktok" value="<?= $v('social_tiktok') ?>" placeholder="https://"></label></div>
    </fieldset>
    <fieldset><legend>Announcement bar</legend>
        <?= $chk('announce_on', 'Show a bar at the top of every public page') ?>
        <div class="row3"><label>Text<input name="announce_text" value="<?= $v('announce_text') ?>" maxlength="200" placeholder="e.g. 20% off yearly plans this week — code YEAR20"></label><label>Link (optional)<input name="announce_url" value="<?= $v('announce_url') ?>" placeholder="/#plans"></label><label>Color<input type="color" name="announce_color" value="<?= $v('announce_color') ?>"></label></div>
    </fieldset>
    <fieldset><legend>Floating support button</legend>
        <?= $chk('chat_on', 'Show the round chat button in the bottom corner') ?>
        <div class="row2"><label>Bubble text<input name="chat_text" value="<?= $v('chat_text') ?>" maxlength="80"></label><label>Opens<input name="chat_url" value="<?= $v('chat_url') ?>" placeholder="/contact, https://wa.me/15550000000 or https://t.me/yourname"></label></div>
    </fieldset>
    <fieldset><legend>Advanced</legend>
        <label>Custom CSS<textarea name="custom_css" rows="5" class="mono" spellcheck="false" placeholder=".hero2 h1 { letter-spacing: -0.05em; }"><?= $v('custom_css') ?></textarea></label>
        <label>Code in &lt;head&gt; <small class="muted">(pixels, live chat, verification tags — paste only code you trust)</small><textarea name="head_code" rows="4" class="mono" spellcheck="false"><?= $v('head_code') ?></textarea></label>
        <label>Code before &lt;/body&gt;<textarea name="body_code" rows="4" class="mono" spellcheck="false"><?= $v('body_code') ?></textarea></label>
    </fieldset>
<?php elseif ($tab === 'analytics') : ?>
    <p class="hint">Visitor statistics are stored in your own database. See them in <a href="<?= e(url('admin/analytics')) ?>">Visitor analytics</a>. Administrators and search-engine bots are never counted.</p>
    <?= $chk('analytics_enabled', 'Record visitor statistics') ?>
    <?= $chk('analytics_cookies', 'Use a first-party cookie to recognise returning visitors (random ID, no personal data). Off = daily anonymous counting.') ?>
    <?= $chk('analytics_dnt', 'Respect “Do Not Track” and Global Privacy Control browser signals') ?>
    <?= $chk('analytics_ip', 'Store the anonymised IP address (last part removed) in the visitor log') ?>
    <?= $chk('heatmap_on', 'Record clicks and scroll depth for heatmaps (positions only, never what is typed)') ?>
    <div class="row2"><label>Keep raw visit data for (days)<input type="number" name="analytics_retention" min="30" max="3650" value="<?= $v('analytics_retention') ?>"></label><label>Your current IP address<input readonly value="<?= e(client_ip()) ?>"></label></div>
    <label>Exclude IP addresses <small class="muted">(your own, your staff — separated by spaces or commas)</small><textarea name="analytics_exclude_ips" rows="2"><?= $v('analytics_exclude_ips') ?></textarea></label>
    <p class="muted small">Tip: mention analytics cookies in your Privacy Policy. Google Analytics can still be added in the SEO tab if you want both.</p>
<?php elseif ($tab === 'home') : ?>
    <p class="hint">The home page layout is now built in <a href="<?= e(url('admin/pages')) ?>">Pages & builder</a>. The lists below are still used by the FAQ, Devices and Features pages, and by builder sections that read from Settings.</p>
    <label>Hero title (H1)<input name="hero_title" value="<?= $v('hero_title') ?>"></label>
    <label>Hero subtitle<textarea name="hero_subtitle" rows="2"><?= $v('hero_subtitle') ?></textarea></label>
    <p class="muted small">Stats are shown only when filled. Only state numbers you can back up.</p>
    <div class="row4"><label>Live channels<input name="stat_channels" value="<?= $v('stat_channels') ?>" placeholder="e.g. 10,000+"></label><label>Movies & series<input name="stat_vod" value="<?= $v('stat_vod') ?>"></label><label>Quality<input name="stat_quality" value="<?= $v('stat_quality') ?>"></label><label>Devices<input name="stat_devices" value="<?= $v('stat_devices') ?>"></label></div>
    <label>Features <small class="muted">one per line: Title|Text</small><textarea name="features" rows="6"><?= $v('features') ?></textarea></label>
    <label>FAQ <small class="muted">one per line: Question|Answer (also published as FAQ schema)</small><textarea name="faq" rows="7"><?= $v('faq') ?></textarea></label>
    <label>Devices & guides <small class="muted">one per line: Name|icon (tv, android, phone, monitor)|Instructions</small><textarea name="devices" rows="5"><?= $v('devices') ?></textarea></label>
    <label>About us text<textarea name="about_text" rows="5"><?= $v('about_text') ?></textarea></label>
<?php elseif ($tab === 'seo') : ?>
    <label>Home page title <small class="muted">(empty = site name; ≤ 60 chars)</small><input name="seo_title" value="<?= $v('seo_title') ?>" data-count="60"></label>
    <label>Home meta description <small class="muted">(≤ 160 chars)</small><textarea name="seo_description" rows="3" data-count="160"><?= $v('seo_description') ?></textarea></label>
    <label>Keywords <small class="muted">(optional)</small><input name="seo_keywords" value="<?= $v('seo_keywords') ?>"></label>
    <label>Social share image (1200×630)<input name="og_image" value="<?= $v('og_image') ?>"></label>
    <div class="row2"><label>Google Search Console verification code<input name="google_verify" value="<?= $v('google_verify') ?>"></label><label>Google Analytics ID<input name="analytics_id" value="<?= $v('analytics_id') ?>" placeholder="G-XXXXXXX"></label></div>
    <p class="muted small">Sitemap: <a href="<?= e(abs_url('sitemap.xml')) ?>" target="_blank"><?= e(abs_url('sitemap.xml')) ?></a> — submit it in Google Search Console. Robots: <a href="<?= e(abs_url('robots.txt')) ?>" target="_blank">robots.txt</a></p>
<?php elseif ($tab === 'legal') : ?>
    <p class="muted small">Leave empty to use the built-in template. Blank line = new paragraph; **bold** allowed.</p>
    <label>Terms of Service<textarea name="terms_text" rows="8"><?= $v('terms_text') ?></textarea></label>
    <label>Privacy Policy<textarea name="privacy_text" rows="8"><?= $v('privacy_text') ?></textarea></label>
    <label>Refund Policy<textarea name="refund_text" rows="6"><?= $v('refund_text') ?></textarea></label>
<?php elseif ($tab === 'payments') : ?>
    <fieldset><legend>NOWPayments — advanced (manual setup)</legend>
        <p class="hint">Easiest: use <strong>Connect NOWPayments</strong> above.</p>
        <?= $chk('pay_nowpayments', 'Enable NOWPayments') ?>
        <div class="row2"><?= $secret('nowp_api_key', 'API key') ?><?= $secret('nowp_ipn_secret', 'IPN secret key') ?></div>
        <label>Activate when status is<select name="nowp_accept"><option value="finished"<?= App\Settings::get('nowp_accept') === 'finished' ? ' selected' : '' ?>>finished (recommended)</option><option value="confirmed"<?= App\Settings::get('nowp_accept') === 'confirmed' ? ' selected' : '' ?>>confirmed or finished</option></select></label>
        <p class="hint">In NOWPayments → Store settings, set the <strong>IPN callback URL</strong> to <code><?= e(abs_url('webhook/nowpayments')) ?></code> and copy the IPN secret here.</p>
    </fieldset>
    <fieldset><legend>BTCPay Server — advanced (manual setup)</legend>
        <p class="hint">Easiest: use <strong>Connect BTCPay</strong> above. These fields are filled in automatically.</p>
        <?= $chk('pay_btcpay', 'Enable BTCPay') ?>
        <div class="row2"><label>Server URL<input name="btcpay_url" value="<?= $v('btcpay_url') ?>" placeholder="https://btcpay.example.com"></label><label>Store ID<input name="btcpay_store" value="<?= $v('btcpay_store') ?>"></label></div>
        <div class="row2"><?= $secret('btcpay_api_key', 'API key (btcpay.store.cancreateinvoice + canviewinvoices)') ?><?= $secret('btcpay_webhook_secret', 'Webhook secret') ?></div>
        <p class="hint">In BTCPay → Store → Webhooks, add <code><?= e(abs_url('webhook/btcpay')) ?></code> with “Invoice settled”, “Invoice processing”, “Invoice expired” and “Invoice invalid” events.</p>
    </fieldset>
    <fieldset><legend>Direct wallet transfer (manual confirmation)</legend>
        <?= $chk('pay_manual', 'Enable direct wallet transfer') ?>
        <label>Wallets <small class="muted">one per line: Coin (network)|address</small><textarea name="manual_wallets" rows="4"><?= $v('manual_wallets') ?></textarea></label>
        <label>Instructions shown to the customer<textarea name="manual_note" rows="2"><?= $v('manual_note') ?></textarea></label>
        <p class="hint">Customers submit a TXID. Verify it on a block explorer, then confirm the order in Orders.</p>
    </fieldset>
<?php elseif ($tab === 'provisioning') : ?>
    <label>Mode<select name="prov_mode"><option value="manual"<?= App\Settings::get('prov_mode') !== 'live' ? ' selected' : '' ?>>Manual — staff create lines and complete each job</option><option value="live"<?= App\Settings::get('prov_mode') === 'live' ? ' selected' : '' ?>>Live — create and renew lines automatically via MegaOTT</option></select></label>
    <div class="row2"><label>API base URL<input name="megaott_base" value="<?= $v('megaott_base') ?>"></label><?= $secret('megaott_token', 'API token') ?></div>
    <div class="row3"><label>Country filter<input name="megaott_country" value="<?= $v('megaott_country') ?>"></label><label>Contact (optional)<input name="megaott_contact" value="<?= $v('megaott_contact') ?>"></label><?= $chk('megaott_adult', 'Include adult content') ?></div>
    <?= $chk('megaott_verified', 'I tested the connection, loaded packages and mapped every plan (required for Live mode)') ?>
    <p class="hint">Token permissions needed: user_read, package_read, subscription_read, subscription_create, subscription_extend, subscription_activate, subscription_deactivate.</p>
<?php elseif ($tab === 'email') : ?>
    <p class="muted small">Leave SMTP empty to use the server's mail(). On cPanel, create a mailbox (e.g. no-reply@yourdomain) and use its SMTP details for better delivery.</p>
    <label>From address<input type="email" name="mail_from" value="<?= $v('mail_from') ?>"></label>
    <div class="row4"><label>SMTP host<input name="smtp_host" value="<?= $v('smtp_host') ?>" placeholder="mail.yourdomain.com"></label><label>Port<input name="smtp_port" value="<?= $v('smtp_port') ?>"></label><label>Security<select name="smtp_secure"><?php foreach (['tls' => 'STARTTLS (587)', 'ssl' => 'SSL (465)', '' => 'None'] as $k => $l) : ?><option value="<?= $k ?>"<?= App\Settings::get('smtp_secure') === $k ? ' selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></label><label>Username<input name="smtp_user" value="<?= $v('smtp_user') ?>" autocomplete="off"></label></div>
    <?= $secret('smtp_pass', 'SMTP password') ?>
    <label>Expiry reminders (days before expiry)<input name="reminder_days" value="<?= $v('reminder_days') ?>"></label>
<?php endif; ?>
    <div class="btn-row"><button class="btn btn-primary">Save settings</button></div>
</form>
<?php if ($tab === 'provisioning') : ?>
<section class="a-card mt"><h2>Connection</h2><form class="btn-row" method="post" action="<?= e(url('admin/provider')) ?>"><?= App\Csrf::field() ?><button class="btn btn-ghost btn-sm" name="do" value="test">Test connection</button><button class="btn btn-ghost btn-sm" name="do" value="packages">Load packages</button><button class="btn btn-ghost btn-sm" name="do" value="run_queue">Run queue</button></form></section>
<?php endif; ?>
