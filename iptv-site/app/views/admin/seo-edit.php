<?php defined('APP') || exit; require_once __DIR__ . '/../partials/seo-ui.php';
$i = $item; $site = (string) setting('site_name');
$full = App\Controllers\AdminSeo::fullTitle($i['title'], $i) ?: $live['title'];
$host = (string) parse_url(abs_url(''), PHP_URL_HOST);
$crumbs = $host . ($i['path'] === '/' ? '' : ' › ' . implode(' › ', array_filter(explode('/', trim($i['path'], '/'))))); ?>
<div class="a-title"><div><h1>SEO: <?= e($i['label']) ?></h1><p class="mono"><a href="<?= e(url(ltrim($i['path'], '/'))) ?>" target="_blank" rel="noopener"><?= e(abs_url(ltrim($i['path'], '/'))) ?> <?= icon('external', 14) ?></a></p></div>
    <div class="a-title-actions"><a class="btn btn-ghost" href="<?= e(url('admin/seo/meta')) ?>">← All pages</a></div></div>

<form class="seo-editor" method="post" action="<?= e(url('admin/seo/edit')) ?>" data-seo-editor data-analyze="<?= e(url('admin/seo/analyze')) ?>" data-site="<?= e($site) ?>" data-tpl="<?= e(setting('seo_title_tpl', '%title% %sep% %site%')) ?>" data-sep="<?= e(setting('seo_sep', '|')) ?>" data-home="<?= $i['path'] === '/' ? '1' : '0' ?>" data-default-title="<?= e($live['title']) ?>" data-default-desc="<?= e($live['description']) ?>">
    <?= App\Csrf::field() ?><input type="hidden" name="type" value="<?= e($i['type']) ?>"><input type="hidden" name="ref" value="<?= e($i['ref']) ?>">
    <div class="a-grid">
        <section class="a-card span2">
            <div class="a-card-head"><h2>Google preview</h2><div class="seg seg-sm" role="tablist"><button type="button" class="on" data-serp-mode="desktop">Desktop</button><button type="button" data-serp-mode="mobile">Mobile</button></div></div>
            <div class="serp" data-serp>
                <div class="serp-site"><span class="serp-fav"><?= e(mb_strtoupper(mb_substr($site, 0, 1))) ?></span><span><strong><?= e($site) ?></strong><small><?= e($crumbs) ?></small></span></div>
                <h3 class="serp-title" data-serp-title><?= e($full) ?></h3>
                <p class="serp-desc" data-serp-desc><?= e($i['description'] ?: $live['description']) ?></p>
            </div>
            <label>Focus keyword <small class="muted">— the search phrase this page should rank for</small><input name="focus_kw" value="<?= e($i['focus_kw']) ?>" maxlength="120" placeholder="e.g. iptv subscription" data-seo-field></label>
            <label>SEO title <small class="muted" data-len="title"></small><input name="title" value="<?= e($i['title']) ?>" maxlength="190" placeholder="<?= e($live['title']) ?>" data-seo-field>
                <span class="meter thin" data-meter="title"><i></i></span><small class="hint"><?= $i['path'] === '/' ? 'Shown exactly as typed.' : 'Shown as: <code>' . e(setting('seo_title_tpl', '%title% %sep% %site%')) . '</code> — change it in SEO settings.' ?></small></label>
            <label>Meta description <small class="muted" data-len="desc"></small><textarea name="description" rows="3" maxlength="300" placeholder="<?= e($live['description']) ?>" data-seo-field><?= e($i['description']) ?></textarea>
                <span class="meter thin" data-meter="desc"><i></i></span></label>
            <details class="adv"><summary>Social sharing & indexing</summary>
                <label>Sharing image (Facebook, WhatsApp, X) <small class="muted">— media path like uploads/… or https://…, 1200×630</small><input name="image" value="<?= e($i['image']) ?>" maxlength="255" placeholder="Default image from SEO settings"></label>
                <div class="social-card"><div class="sc-img"<?php $img = $i['image'] ?: (string) setting('og_image', 'assets/img/og-image.png'); if ($img) : ?> style="background-image:url('<?= e(App\Builder::img(App\Builder::safeUrl($img))) ?>')"<?php endif; ?>></div><div class="sc-body"><small><?= e(strtoupper($host)) ?></small><strong data-social-title><?= e($full) ?></strong><span data-social-desc><?= e(mb_strimwidth($i['description'] ?: $live['description'], 0, 110, '…')) ?></span></div></div>
                <label class="check"><input type="checkbox" name="noindex" value="1"<?= $i['noindex'] ? ' checked' : '' ?>> Hide this page from search engines (noindex) and from the sitemap</label>
            </details>
            <div class="btn-row"><button class="btn btn-primary">Save SEO</button><span class="muted small">Saving re-checks the page and sends it to IndexNow.</span></div>
        </section>
        <section class="a-card seo-analysis" data-analysis>
            <div class="a-card-head"><h2>SEO analysis</h2><span class="muted small" data-analysis-state>Live</span></div>
            <div class="score-row"><div data-score-ring><?= score_ring((int) $analysis['score'], 110) ?></div>
                <ul class="score-legend small"><li><strong data-stat="words"><?= (int) $analysis['stats']['words'] ?></strong> words</li><li>Keyword used <strong data-stat="kw_count"><?= (int) $analysis['stats']['kw_count'] ?></strong>×</li><li>Density <strong data-stat="density"><?= e((string) $analysis['stats']['density']) ?></strong>%</li></ul></div>
            <div data-groups><?php foreach ($analysis['groups'] as $g => $checks) : if (!$checks) { continue; } $bad = count(array_filter($checks, static fn($c) => $c[0] !== 'ok')); ?>
                <details class="chk-group"<?= $bad ? ' open' : '' ?>><summary><?= e($g) ?> <span class="pill <?= $bad ? 'pill-warn' : 'pill-ok' ?>"><?= $bad ? $bad . ' to fix' : 'All good' ?></span></summary>
                    <ul class="chk-list"><?php foreach ($checks as [$st, $label, $detail]) : ?><li><?= chk_icon($st) ?><span><?= e($label) ?><?php if ($detail) : ?><small class="muted d-block"><?= e($detail) ?></small><?php endif; ?></span></li><?php endforeach; ?></ul></details>
            <?php endforeach; ?></div>
            <p class="hint small">The score checks the page as visitors see it. Edit the page content in <a href="<?= e(url($i['type'] === 'post' ? 'admin/posts/' . $i['ref'] : ($i['type'] === 'page' ? 'admin/pages/' . $i['ref'] . '/edit' : 'admin/settings?tab=home'))) ?>"><?= $i['type'] === 'post' ? 'the blog editor' : ($i['type'] === 'page' ? 'the page builder' : 'Settings') ?></a>.</p>
        </section>
    </div>
</form>
<script src="<?= e(asset('js/admin-seo.js')) ?>" defer></script>
