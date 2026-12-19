<?php defined('APP') || exit; require_once __DIR__ . '/../partials/seo-ui.php'; require_once __DIR__ . '/../partials/charts.php';
$dev = ['desktop' => 'Computer', 'mobile' => 'Phone', 'tablet' => 'Tablet', 'tv' => 'TV'];
$base = 'admin/stats?tab=' . $tab;
$keep = static fn(array $extra = []) => http_build_query(array_filter(['tab' => $tab, 'range' => query('range'), 'from' => query('from'), 'to' => query('to'), 'country' => query('country'), 'device' => query('device'), 'source' => query('source'), 'q' => query('q'), 'returning' => query('returning'), 'customers' => query('customers')] + $extra, static fn($v) => $v !== '' && $v !== null)); ?>
<div class="a-title"><div><h1>Visitor log & stats</h1><p><?= e($label) ?> · every visit, path, referrer and click — recorded on your own server.</p></div>
    <div class="a-title-actions"><?= range_picker($key, 'admin/stats', ['tab' => $tab]) ?><a class="btn btn-ghost" href="<?= e(url('admin/stats/heatmap')) ?>"><?= icon('sparkle', 16) ?> Heatmaps</a></div></div>
<nav class="a-tabs scroll-x"><?php foreach (App\Controllers\AdminGrowth::STAT_TABS as $k => $l) : ?><a href="<?= e(url('admin/stats?' . http_build_query(array_filter(['tab' => $k, 'range' => query('range'), 'from' => query('from'), 'to' => query('to')])))) ?>"<?= $tab === $k ? ' aria-current="page"' : '' ?>><?= e($l) ?></a><?php endforeach; ?></nav>

<?php if ($tab === 'log') : ?>
<form class="a-filters stats-filters" method="get" action="<?= e(url('admin/stats')) ?>"><input type="hidden" name="tab" value="log"><input type="hidden" name="range" value="<?= e(query('range')) ?>">
    <input type="search" name="q" value="<?= e(query('q')) ?>" placeholder="Page, IP or referrer">
    <select name="country"><option value="">All countries</option><?php foreach ($countries as $c) : ?><option value="<?= e($c['country']) ?>"<?= query('country') === $c['country'] ? ' selected' : '' ?>><?= flag($c['country']) ?> <?= e($c['country']) ?> (<?= (int) $c['n'] ?>)</option><?php endforeach; ?></select>
    <select name="device"><option value="">All devices</option><?php foreach ($dev as $k => $l) : ?><option value="<?= $k ?>"<?= query('device') === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select>
    <select name="source"><option value="">All sources</option><?php foreach ($sourcesList as $s) : ?><option<?= query('source') === $s['source'] ? ' selected' : '' ?>><?= e($s['source']) ?></option><?php endforeach; ?></select>
    <label class="check"><input type="checkbox" name="returning" value="1"<?= query('returning') ? ' checked' : '' ?>> Returning</label>
    <label class="check"><input type="checkbox" name="customers" value="1"<?= query('customers') ? ' checked' : '' ?>> Signed-in customers</label>
    <button class="btn btn-primary btn-sm">Filter</button></form>
<p class="muted small"><?= number_format($total) ?> visit(s). Click a visit to see every page in order.</p>
<?php if (!$sessions) : ?><section class="a-card"><p class="muted">No visits match.</p></section><?php endif; ?>
<div class="vlog">
<?php foreach ($sessions as $s) : $f = $first[$s['sid']] ?? []; $n = $visitsBy[$s['vid']] ?? 1; $u = $s['uid'] ? ($users[$s['uid']] ?? null) : null; ?>
    <details class="vlog-item">
        <summary>
            <span class="vl-when"><strong><?= e(date('M j, H:i', strtotime($s['start'] . ' UTC'))) ?></strong><small><?= e(ago($s['last'])) ?></small></span>
            <span class="vl-who"><span class="vl-flag" title="<?= e($f['country'] ?? '') ?>"><?= flag((string) ($f['country'] ?? '')) ?: '🌐' ?></span>
                <span><strong><?= $u ? e($u['name']) : ($n > 1 ? 'Returning visitor' : 'New visitor') ?></strong><small class="muted"><?= $n > 1 ? 'Visit #' . $n . ' · ' : '' ?><?= e($dev[$f['device'] ?? ''] ?? ($f['device'] ?? '')) ?> · <?= e(($f['browser'] ?? '') . ' / ' . ($f['os'] ?? '')) ?><?= !empty($f['screen']) ? ' · ' . e($f['screen']) : '' ?></small></span></span>
            <span class="vl-src"><strong><?= e($f['source'] ?? 'Direct') ?></strong><small class="muted mono"><?= !empty($f['ref_url']) ? e(mb_strimwidth((string) preg_replace('#^https?://#', '', $f['ref_url']), 0, 48, '…')) : e($f['medium'] ?? '') ?></small></span>
            <span class="vl-num"><strong><?= (int) $s['pv'] ?></strong><small>page<?= (int) $s['pv'] === 1 ? '' : 's' ?></small></span>
            <span class="vl-num"><strong><?= fmt_secs((float) $s['dur']) ?></strong><small>time</small></span>
        </summary>
        <div class="vl-body">
            <dl class="dl dl-inline">
                <?php if (!empty($f['ip'])) : ?><div><dt>IP (anonymised)</dt><dd class="mono"><?= e($f['ip']) ?></dd></div><?php endif; ?>
                <?php if (!empty($f['lang'])) : ?><div><dt>Language</dt><dd><?= e($f['lang']) ?></dd></div><?php endif; ?>
                <?php if (!empty($f['campaign'])) : ?><div><dt>Campaign</dt><dd><?= e($f['campaign']) ?></dd></div><?php endif; ?>
                <?php if ($u) : ?><div><dt>Customer</dt><dd><a href="<?= e(url('admin/customers/' . (int) $s['uid'])) ?>"><?= e($u['email']) ?></a></dd></div><?php endif; ?>
                <div><dt>Scrolled</dt><dd><?= (int) $s['scroll'] ?>%</dd></div>
            </dl>
            <ol class="vl-path"><?php foreach ($paths[$s['sid']] ?? [] as $pv) : ?><li><time><?= e(date('H:i:s', strtotime($pv['ts'] . ' UTC'))) ?></time><a href="<?= e(url(ltrim($pv['path'], '/'))) ?>" target="_blank" rel="noopener" class="mono"><?= e($pv['path']) ?></a><small class="muted"><?= e($pv['title']) ?><?= $pv['dur'] ? ' · ' . fmt_secs((float) $pv['dur']) : '' ?></small></li><?php endforeach; ?></ol>
        </div>
    </details>
<?php endforeach; ?>
</div>
<?php if ($pages > 1) : ?><nav class="pager"><?php for ($i = max(1, $page - 5); $i <= min($pages, $page + 5); $i++) : ?><a href="<?= e(url('admin/stats?' . $keep(['page' => $i]))) ?>"<?= $i === $page ? ' aria-current="page"' : '' ?>><?= $i ?></a><?php endfor; ?></nav><?php endif; ?>

<?php elseif ($tab === 'recent') : ?>
<section class="a-card"><div class="t-wrap"><table class="a-table">
    <thead><tr><th>Time</th><th>Page</th><th>Visitor</th><th>Referrer</th><th>System</th></tr></thead>
    <tbody><?php foreach ($rows as $r) : ?><tr>
        <td><?= e(date('M j H:i:s', strtotime($r['ts'] . ' UTC'))) ?></td>
        <td><a class="mono" href="<?= e(url(ltrim($r['path'], '/'))) ?>" target="_blank" rel="noopener"><?= e($r['path']) ?></a><small class="muted d-block"><?= e($r['title']) ?></small></td>
        <td><?= flag($r['country']) ?> <span class="mono small"><?= e($r['ip'] ?: substr($r['vid'], 0, 6)) ?></span><?= $r['is_new'] ? ' <span class="pill pill-info">new</span>' : '' ?></td>
        <td class="small"><?= $r['is_entry'] ? e($r['source']) . ($r['ref_url'] ? '<small class="muted d-block mono">' . e(mb_strimwidth((string) preg_replace('#^https?://#', '', $r['ref_url']), 0, 40, '…')) . '</small>' : '') : '<span class="muted">internal</span>' ?></td>
        <td class="small"><?= e(($dev[$r['device']] ?? $r['device']) . ' · ' . $r['browser'] . ' · ' . $r['os']) ?><?= $r['screen'] ? '<small class="muted d-block">' . e($r['screen']) . '</small>' : '' ?></td>
    </tr><?php endforeach; ?><?php if (!$rows) : ?><tr><td colspan="5" class="muted">No page views in this period.</td></tr><?php endif; ?></tbody>
</table></div></section>

<?php elseif ($tab === 'pages' || $tab === 'entry') : ?>
<section class="a-card"><div class="t-wrap"><table class="a-table">
    <thead><tr><th>Page</th><th class="num">Views</th><th class="num">Visitors</th><th class="num">Entries</th><th class="num">Exits</th><th class="num">Exit rate</th><th class="num">Avg. time</th><th class="num">Avg. scroll</th></tr></thead>
    <tbody><?php foreach ($rows as $r) : ?><tr>
        <td><a href="<?= e(url(ltrim($r['path'], '/'))) ?>" target="_blank" rel="noopener" class="mono"><strong><?= e($r['path']) ?></strong></a><small class="muted d-block"><?= e($r['title']) ?></small></td>
        <td class="num"><?= number_format((int) $r['pv']) ?></td><td class="num"><?= number_format((int) $r['v']) ?></td><td class="num"><?= number_format((int) $r['entries']) ?></td><td class="num"><?= number_format((int) $r['exits']) ?></td>
        <td class="num"><?= $r['pv'] ? number_format($r['exits'] / $r['pv'] * 100, 1) . '%' : '—' ?></td><td class="num"><?= $r['t'] ? fmt_secs((float) $r['t']) : '—' ?></td><td class="num"><?= $r['sc'] ? round((float) $r['sc']) . '%' : '—' ?></td>
    </tr><?php endforeach; ?><?php if (!$rows) : ?><tr><td colspan="8" class="muted">No page views in this period.</td></tr><?php endif; ?></tbody>
</table></div><p class="hint small">Entry = first page of a visit. Exit = last page before the visitor left. A high exit rate on the pricing or checkout page is worth a closer look.</p></section>

<?php elseif ($tab === 'came') : ?>
<div class="a-grid">
<section class="a-card span2"><div class="a-card-head"><h2>Came from (full referring page)</h2></div><div class="t-wrap"><table class="a-table">
    <thead><tr><th>Referring page</th><th>Source</th><th class="num">Visits</th><th>Last</th></tr></thead>
    <tbody><?php foreach ($rows as $r) : ?><tr><td class="mono small"><a href="<?= e($r['ref_url']) ?>" target="_blank" rel="noopener nofollow noreferrer"><?= e(mb_strimwidth((string) preg_replace('#^https?://#', '', $r['ref_url']), 0, 80, '…')) ?></a></td><td><?= e($r['source']) ?> <small class="muted"><?= e($r['medium']) ?></small></td><td class="num"><?= (int) $r['n'] ?></td><td><?= e(ago($r['last'])) ?></td></tr><?php endforeach; ?>
    <?php if (!$rows) : ?><tr><td colspan="4" class="muted">No referrals in this period (search engines often hide the exact page).</td></tr><?php endif; ?></tbody></table></div></section>
<section class="a-card"><div class="a-card-head"><h2>Referring sites</h2></div><?= chart_bars(array_map(static fn($r) => [$r['label'], (int) $r['n']], $hosts), 'int', 'No referring sites yet.') ?></section>
</div>

<?php elseif ($tab === 'keywords') : ?>
<div class="a-grid">
<section class="a-card span2"><div class="a-card-head"><h2>Google search keywords</h2><a href="<?= e(url('admin/seo/search')) ?>">Search Console</a></div>
    <?php if ($gsc === null) : ?><p>Search engines no longer pass keywords to websites. Connect <a href="<?= e(url('admin/seo/search')) ?>">Google Search Console</a> to see the exact searches that bring visitors.</p>
    <?php elseif (is_string($gsc)) : ?><p class="a-alert"><?= e($gsc) ?></p>
    <?php else : ?><div class="t-wrap"><table class="a-table"><thead><tr><th>Keyword</th><th class="num">Clicks</th><th class="num">Impressions</th><th class="num">Position</th></tr></thead><tbody>
        <?php foreach (array_slice($gsc['query'], 0, 50) as $r) : ?><tr><td><?= e($r['key']) ?></td><td class="num"><?= (int) $r['clicks'] ?></td><td class="num"><?= (int) $r['impressions'] ?></td><td class="num"><?= number_format($r['position'], 1) ?></td></tr><?php endforeach; ?>
        <?php if (!$gsc['query']) : ?><tr><td colspan="4" class="muted">No keywords yet.</td></tr><?php endif; ?></tbody></table></div><?php endif; ?></section>
<section class="a-card"><div class="a-card-head"><h2>Bing keywords</h2></div>
    <?php if ($bing === null) : ?><p class="muted">Connect Bing Webmaster Tools to see Bing searches.</p><?php elseif (is_string($bing)) : ?><p class="a-alert"><?= e($bing) ?></p>
    <?php else : ?><?= chart_bars(array_map(static fn($r) => [$r['key'], $r['clicks'], number_format($r['impressions']) . ' impr.'], array_slice($bing['query'], 0, 15)), 'int', 'No keywords yet.') ?><?php endif; ?>
    <h3 class="mt">Campaigns (utm_campaign)</h3><?= chart_bars(array_map(static fn($r) => [$r['campaign'], (int) $r['n'], $r['source']], $campaigns), 'int', 'No campaign visits.') ?></section>
</div>

<?php elseif ($tab === 'exit' || $tab === 'downloads') : ?>
<section class="a-card"><div class="t-wrap"><table class="a-table">
    <thead><tr><th><?= $tab === 'exit' ? 'Link clicked' : 'File' ?></th><th class="num">Clicks</th><th class="num">Visitors</th><th>From page(s)</th><th>Last</th></tr></thead>
    <tbody><?php foreach ($rows as $r) : ?><tr><td class="mono small"><a href="<?= e($r['target']) ?>" target="_blank" rel="noopener nofollow"><?= e(mb_strimwidth($r['target'], 0, 70, '…')) ?></a></td><td class="num"><?= (int) $r['n'] ?></td><td class="num"><?= (int) $r['v'] ?></td><td class="mono small"><?= e(mb_strimwidth((string) $r['pages'], 0, 60, '…')) ?></td><td><?= e(ago($r['last'])) ?></td></tr><?php endforeach; ?>
    <?php if (!$rows) : ?><tr><td colspan="5" class="muted"><?= $tab === 'exit' ? 'No clicks on links to other sites in this period.' : 'No downloads (.apk, .exe, .zip, .pdf …) in this period.' ?></td></tr><?php endif; ?></tbody>
</table></div></section>

<?php elseif ($tab === 'returning') : ?>
<div class="a-grid">
<section class="a-card"><div class="a-card-head"><h2>Visits per visitor</h2></div><?= chart_bars(array_map(static fn($r) => [$r['label'], (int) $r['n']], $buckets), 'int', 'No visitors yet.') ?></section>
<section class="a-card span2"><div class="a-card-head"><h2>New vs returning</h2><span class="legend-inline"><i style="background:#7c5cff"></i>New <i style="background:#22c3a6"></i>Returning</span></div>
    <?= $daily ? chart_lines(array_map(static fn($d) => date('M j', strtotime($d['d'])), $daily), ['New' => ['#7c5cff', array_map('intval', array_column($daily, 'nw'))], 'Returning' => ['#22c3a6', array_map('intval', array_column($daily, 'ret'))]], 220) : '<p class="muted">No data.</p>' ?></section>
</div>
<section class="a-card"><div class="a-card-head"><h2>Most loyal visitors</h2></div><div class="t-wrap"><table class="a-table">
    <thead><tr><th>Visitor</th><th class="num">Visits</th><th class="num">Pages</th><th>Last seen</th></tr></thead>
    <tbody><?php foreach ($loyal as $r) : ?><tr><td><?= flag((string) $r['country']) ?> <span class="mono small"><?= e(substr($r['vid'], 0, 8)) ?></span> · <?= e($dev[$r['device']] ?? $r['device']) ?><?= $r['uid'] ? ' · <a href="' . e(url('admin/customers/' . (int) $r['uid'])) . '">customer</a>' : '' ?></td><td class="num"><?= (int) $r['visits'] ?></td><td class="num"><?= (int) $r['pv'] ?></td><td><?= e(ago($r['last'])) ?></td></tr><?php endforeach; ?>
    <?php if (!$loyal) : ?><tr><td colspan="4" class="muted">No returning visitors yet.</td></tr><?php endif; ?></tbody></table></div></section>

<?php elseif ($tab === 'system') : ?>
<div class="a-grid">
    <section class="a-card"><div class="a-card-head"><h2>Screen resolutions</h2></div><?= chart_bars(array_map(static fn($r) => [$r['label'], (int) $r['n']], $screens), 'int', 'Collected from the next visits.') ?></section>
    <section class="a-card"><div class="a-card-head"><h2>Operating systems</h2></div><?= chart_bars(array_map(static fn($r) => [$r['label'], (int) $r['n']], $oses)) ?></section>
    <section class="a-card"><div class="a-card-head"><h2>Browsers</h2></div><?= chart_bars(array_map(static fn($r) => [$r['label'], (int) $r['n']], $browsers)) ?></section>
</div>
<div class="a-grid">
    <section class="a-card"><div class="a-card-head"><h2>Devices</h2></div><?= chart_bars(array_map(static fn($r) => [$dev[$r['label']] ?? $r['label'], (int) $r['n']], $devices)) ?></section>
    <section class="a-card"><div class="a-card-head"><h2>Languages</h2></div><?= chart_bars(array_map(static fn($r) => [$r['label'], (int) $r['n']], $langs)) ?></section>
    <section class="a-card"><div class="a-card-head"><h2>Countries</h2></div><?= chart_bars(array_map(static fn($r) => [flag($r['label']) . ' ' . $r['label'], (int) $r['n']], $countries), 'int', 'Countries need Cloudflare (free) in front of your site.') ?></section>
</div>
<?php endif; ?>
