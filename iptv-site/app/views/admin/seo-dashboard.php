<?php defined('APP') || exit; require_once __DIR__ . '/../partials/seo-ui.php'; require_once __DIR__ . '/../partials/charts.php';
$a = $audit; ?>
<div class="a-title"><div><h1>SEO dashboard</h1><p>Site health, search performance and what to fix next.</p></div>
    <div class="a-title-actions"><form method="post" action="<?= e(url('admin/seo/audit')) ?>" data-busy="Auditing every page…"><?= App\Csrf::field() ?><button class="btn btn-primary"><?= icon('refresh', 16) ?> <?= $a ? 'Run audit again' : 'Run site audit' ?></button></form></div></div>

<div class="a-grid">
    <section class="a-card seo-score-card">
        <div class="a-card-head"><h2>Site SEO score</h2><?php if ($a) : ?><small class="muted">Audited <?= e(ago(gmdate('Y-m-d H:i:s', (int) $a['ts']))) ?></small><?php endif; ?></div>
        <div class="score-row"><?= score_ring($a ? (int) $a['score'] : null, 120) ?>
            <ul class="score-legend">
                <li><?= chk_icon('bad') ?> <strong><?= (int) ($a['counts']['bad'] ?? 0) ?></strong> problems</li>
                <li><?= chk_icon('warn') ?> <strong><?= (int) ($a['counts']['warn'] ?? 0) ?></strong> warnings</li>
                <li><?= chk_icon('ok') ?> <strong><?= (int) ($a['counts']['pages'] ?? count($content)) ?></strong> pages checked</li>
            </ul></div>
        <?php if (!$a) : ?><p class="muted small">Run the audit to check titles, descriptions, headings, images, links, sitemap, robots.txt and more on every public page.</p><?php endif; ?>
    </section>
    <section class="a-card">
        <div class="a-card-head"><h2>On-page SEO</h2><a href="<?= e(url('admin/seo/meta')) ?>">Titles & meta</a></div>
        <div class="score-row"><?= score_ring($avgScore, 96, 'avg. page') ?>
            <ul class="score-legend">
                <li><strong><?= count($content) ?></strong> public pages</li>
                <li><strong><?= (int) $noKw ?></strong> without a focus keyword</li>
                <li><a href="<?= e(url('admin/seo/meta?type=missing')) ?>">Fix missing items →</a></li>
            </ul></div>
    </section>
    <section class="a-card">
        <div class="a-card-head"><h2>Search engines</h2><a href="<?= e(url('admin/seo/search')) ?>">Search Console</a></div>
        <ul class="a-list conn-list">
            <li><span class="dot-s <?= App\SearchEngines::googleConnected() ? 'ok' : '' ?>"></span><span><strong>Google Search Console</strong><small class="muted"><?= App\SearchEngines::googleConnected() ? e(setting('gsc_site')) : 'Not connected' ?></small></span></li>
            <li><span class="dot-s <?= App\SearchEngines::bingConnected() ? 'ok' : '' ?>"></span><span><strong>Bing Webmaster Tools</strong><small class="muted"><?= App\SearchEngines::bingConnected() ? e(setting('bing_site')) : 'Not connected' ?></small></span></li>
            <li><span class="dot-s <?= setting('indexnow_on', '1') === '1' ? 'ok' : '' ?>"></span><span><strong>IndexNow</strong><small class="muted"><?= setting('indexnow_on', '1') === '1' ? 'Instant indexing on' : 'Off' ?></small></span></li>
        </ul>
    </section>
</div>

<?php if (is_array($gsc) || is_array($bing)) : ?>
<div class="kpis">
    <?php if (is_array($gsc)) : ?>
    <div class="kpi"><span class="k-ic violet"><?= icon('globe', 22) ?></span><div><small>Google clicks (28 days)</small><strong><?= number_format($gsc['totals']['clicks']) ?></strong><span class="trend"><?= number_format($gsc['totals']['impressions']) ?> impressions</span></div></div>
    <div class="kpi"><span class="k-ic teal"><?= icon('chart', 22) ?></span><div><small>Average position</small><strong><?= number_format($gsc['totals']['position'], 1) ?></strong><span class="trend">CTR <?= number_format($gsc['totals']['ctr'] * 100, 1) ?>%</span></div></div>
    <?php endif; ?>
    <?php if (is_array($bing)) : ?>
    <div class="kpi"><span class="k-ic amber"><?= icon('globe', 22) ?></span><div><small>Bing clicks</small><strong><?= number_format($bing['totals']['clicks']) ?></strong><span class="trend"><?= number_format($bing['totals']['impressions']) ?> impressions</span></div></div>
    <?php endif; ?>
    <div class="kpi"><span class="k-ic pink"><?= icon('refresh', 22) ?></span><div><small>Redirects / 404s</small><strong><?= (int) $redirects ?> / <?= (int) $notFound ?></strong><span class="trend"><a href="<?= e(url('admin/seo/redirects?tab=404')) ?>">Review 404s</a></span></div></div>
</div>
<?php endif; ?>

<?php if ($a) : ?>
<div class="a-grid">
    <section class="a-card span2">
        <div class="a-card-head"><h2>Pages and issues</h2><span class="muted small">Click a page to edit its SEO</span></div>
        <div class="t-wrap"><table class="a-table">
            <thead><tr><th>Page</th><th>Issues</th><th class="num">Words</th><th>Score</th></tr></thead>
            <tbody><?php foreach ($a['pages'] as $pg) : $iss = array_filter($pg['issues'], static fn($i) => $i[0] !== 'ok'); ?><tr>
                <td><a href="<?= e(url('admin/seo/edit?type=' . rawurlencode($pg['type']) . '&ref=' . rawurlencode($pg['ref']))) ?>"><strong><?= e($pg['label']) ?></strong></a><small class="muted d-block mono"><?= e($pg['path']) ?></small></td>
                <td><?php if (!$iss) : ?><span class="pill pill-ok">No issues</span><?php else : ?><ul class="issue-list"><?php foreach (array_slice($iss, 0, 5) as [$st, $txt]) : ?><li><?= chk_icon($st) ?><span><?= e($txt) ?></span></li><?php endforeach; ?><?php if (count($iss) > 5) : ?><li class="muted">+<?= count($iss) - 5 ?> more</li><?php endif; ?></ul><?php endif; ?></td>
                <td class="num"><?= (int) $pg['words'] ?></td>
                <td><?= score_pill($pg['score'] === null ? null : (int) $pg['score']) ?></td>
            </tr><?php endforeach; ?></tbody>
        </table></div>
    </section>
    <section class="a-card">
        <div class="a-card-head"><h2>Site checks</h2></div>
        <ul class="chk-list"><?php foreach ($a['site'] as [$st, $label, $detail]) : ?><li><?= chk_icon($st) ?><span><strong><?= e($label) ?></strong><?php if ($detail) : ?><small class="muted d-block"><?= e($detail) ?></small><?php endif; ?></span></li><?php endforeach; ?></ul>
        <h3 class="mt">Broken internal links</h3>
        <?php if (!$a['broken']) : ?><p class="muted small"><?= chk_icon('ok') ?> None found.</p><?php else : ?><ul class="chk-list"><?php foreach ($a['broken'] as $br) : ?><li><?= chk_icon('bad') ?><span><strong class="mono"><?= e($br['url']) ?></strong> (<?= (int) $br['code'] ?>)<small class="muted d-block">on <?= e(implode(', ', array_slice($br['from'], 0, 3))) ?> · <a href="<?= e(url('admin/seo/redirects?from=' . rawurlencode($br['url']))) ?>">Redirect it</a></small></span></li><?php endforeach; ?></ul><?php endif; ?>
        <p class="small"><a href="<?= e(url('admin/seo/links')) ?>">External links: <?= (int) $brokenExt ?> broken →</a></p>
    </section>
</div>
<?php endif; ?>

<?php if ($log) : ?>
<section class="a-card"><div class="a-card-head"><h2>Recent search-engine activity</h2></div>
    <ul class="a-list"><?php foreach ($log as $l) : ?><li><span class="dot-s <?= $l['ok'] ? 'ok' : 'bad' ?>"></span><span><strong><?= e(ucfirst($l['engine'])) ?> · <?= e($l['action']) ?></strong><small class="muted"><?= e(ago($l['ts'])) ?><?= $l['urls'] ? ' · ' . (int) $l['urls'] . ' URL(s)' : '' ?><?= $l['message'] ? ' · ' . e($l['message']) : '' ?></small></span></li><?php endforeach; ?></ul>
</section>
<?php endif; ?>
