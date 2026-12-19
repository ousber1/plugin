<?php defined('APP') || exit;
$tabs = ['general' => 'Titles & defaults', 'social' => 'Social & schema', 'verify' => 'Verification codes', 'sitemap' => 'Sitemap & robots', 'indexnow' => 'IndexNow'];
$v = static fn(string $k, string $d = '') => e((string) setting($k, $d));
$c = static fn(string $k, string $d = '0') => setting($k, $d) === '1' ? ' checked' : ''; ?>
<div class="a-title"><div><h1>SEO settings</h1><p>Site-wide titles, social sharing, search-engine verification, sitemap and robots.txt.</p></div></div>
<nav class="a-tabs"><?php foreach ($tabs as $k => $l) : ?><a href="<?= e(url('admin/seo/settings?tab=' . $k)) ?>"<?= $tab === $k ? ' aria-current="page"' : '' ?>><?= e($l) ?></a><?php endforeach; ?></nav>
<form class="a-card form settings" method="post" action="<?= e(url('admin/seo/settings')) ?>"><?= App\Csrf::field() ?><input type="hidden" name="tab" value="<?= e($tab) ?>">
<?php if ($tab === 'general') : ?>
    <div class="row2"><label>Title template<input name="seo_title_tpl" value="<?= $v('seo_title_tpl', '%title% %sep% %site%') ?>" maxlength="120"><small class="hint">Variables: <code>%title%</code> <code>%sep%</code> <code>%site%</code></small></label>
        <label>Separator<select name="seo_sep"><?php foreach (['|', '-', '–', '—', '·', '•', '»', '/'] as $s) : ?><option<?= setting('seo_sep', '|') === $s ? ' selected' : '' ?>><?= e($s) ?></option><?php endforeach; ?></select></label></div>
    <label>Home page title<input name="seo_title" value="<?= $v('seo_title') ?>" maxlength="190" placeholder="<?= e(setting('site_name') . ' — ' . setting('tagline')) ?>"></label>
    <label>Default meta description<textarea name="seo_description" rows="3" maxlength="300"><?= $v('seo_description') ?></textarea></label>
    <div class="row2"><label>Keywords <small class="muted">(ignored by Google; some other engines read it)</small><input name="seo_keywords" value="<?= $v('seo_keywords') ?>" maxlength="300"></label>
        <label>Language & region (og:locale)<input name="seo_locale" value="<?= $v('seo_locale', 'en_US') ?>" pattern="[a-z]{2}_[A-Z]{2}" maxlength="5"></label></div>
<?php elseif ($tab === 'social') : ?>
    <label>Default sharing image <small class="muted">— 1200×630 (uploads/… or assets/…)</small><input name="og_image" value="<?= $v('og_image', 'assets/img/og-image.png') ?>" maxlength="255"></label>
    <label>X (Twitter) username<input name="seo_twitter" value="<?= $v('seo_twitter') ?>" maxlength="16" placeholder="@yourbrand"></label>
    <p class="hint">Your social profiles are added to Google's knowledge panel data (Organization schema, "sameAs").</p>
    <div class="row2"><?php foreach (['social_facebook' => 'Facebook', 'social_instagram' => 'Instagram', 'social_x' => 'X / Twitter', 'social_youtube' => 'YouTube', 'social_tiktok' => 'TikTok'] as $k => $l) : ?><label><?= e($l) ?> URL<input type="url" name="<?= $k ?>" value="<?= $v($k) ?>" placeholder="https://"></label><?php endforeach; ?></div>
    <p class="hint small">Structured data added automatically: Organization, WebSite, BreadcrumbList, Product/Offer (plans), FAQPage, BlogPosting.</p>
<?php elseif ($tab === 'verify') : ?>
    <p class="hint">Connecting Google and Bing under <a href="<?= e(url('admin/seo/search')) ?>">Search Console</a> fills these automatically. Paste a code only to verify by hand — the whole <code>&lt;meta&gt;</code> tag or just its content value.</p>
    <?php foreach (['google_verify' => 'Google Search Console', 'bing_verify' => 'Bing Webmaster Tools', 'yandex_verify' => 'Yandex Webmaster', 'pinterest_verify' => 'Pinterest', 'baidu_verify' => 'Baidu'] as $k => $l) : ?>
        <label><?= e($l) ?><input name="<?= $k ?>" value="<?= $v($k) ?>" maxlength="200" class="mono"></label>
    <?php endforeach; ?>
    <?php if (setting('bing_auth_code')) : ?><p class="hint small">Bing code from the automatic connection: <code><?= $v('bing_auth_code') ?></code> (also served at <a href="<?= e(url('BingSiteAuth.xml')) ?>" target="_blank">/BingSiteAuth.xml</a>).</p><?php endif; ?>
<?php elseif ($tab === 'sitemap') : ?>
    <p>Your sitemap: <a href="<?= e(url('sitemap.xml')) ?>" target="_blank" rel="noopener" class="mono"><?= e(abs_url('sitemap.xml')) ?></a></p>
    <label class="check"><input type="checkbox" name="sitemap_pages" value="1"<?= $c('sitemap_pages', '1') ?>> Include builder pages</label>
    <label class="check"><input type="checkbox" name="sitemap_posts" value="1"<?= $c('sitemap_posts', '1') ?>> Include blog posts</label>
    <label class="check"><input type="checkbox" name="sitemap_legal" value="1"<?= $c('sitemap_legal', '1') ?>> Include terms, privacy and refund pages</label>
    <label class="check"><input type="checkbox" name="log_404" value="1"<?= $c('log_404', '1') ?>> Record missing pages in the 404 log</label>
    <label class="check"><input type="checkbox" name="robots_block_ai" value="1"<?= $c('robots_block_ai') ?>> Ask AI crawlers (GPTBot, ClaudeBot, CCBot, Google-Extended …) not to use your content</label>
    <label>Extra robots.txt rules<textarea name="robots_extra" rows="5" class="mono" placeholder="User-agent: BadBot&#10;Disallow: /"><?= $v('robots_extra') ?></textarea></label>
    <label class="check"><input type="checkbox" name="robots_confirm" value="1"> I understand "Disallow: /" hides the whole site</label>
    <details class="adv"><summary>Current robots.txt</summary><pre class="logbox"><?= e($robots) ?></pre></details>
<?php else : ?>
    <p>IndexNow tells Bing, Yandex, Seznam, Naver and other engines the moment a page is added or updated, so it gets crawled in minutes instead of days. Google does not use IndexNow — it reads your sitemap.</p>
    <label class="check"><input type="checkbox" name="indexnow_on" value="1"<?= $c('indexnow_on', '1') ?>> Send new and updated pages automatically (every minute by the cron job)</label>
    <p class="small">Key file: <a class="mono" href="<?= e(url(App\SearchEngines::indexNowKey() . '.txt')) ?>" target="_blank" rel="noopener"><?= e(abs_url(App\SearchEngines::indexNowKey() . '.txt')) ?></a></p>
    <p class="hint small">Submit pages by hand under <a href="<?= e(url('admin/seo/search#instant')) ?>">Search Console → Instant indexing</a>.</p>
<?php endif; ?>
    <div class="btn-row"><button class="btn btn-primary">Save</button></div>
</form>
