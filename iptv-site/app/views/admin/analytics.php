<?php defined('APP') || exit; require_once __DIR__ . '/../partials/charts.php';
$labels = array_map(static fn($k) => $hourly ? substr($k, 11) . ':00' : date('M j', strtotime($k . ' UTC')), array_keys($series));
$dev = ['desktop' => 'Computer', 'mobile' => 'Phone', 'tablet' => 'Tablet', 'tv' => 'TV'];
$days = [1 => 'Sun', 2 => 'Mon', 3 => 'Tue', 4 => 'Wed', 5 => 'Thu', 6 => 'Fri', 7 => 'Sat'];
$heatMax = max(1, ...array_map(static fn($r) => max($r), $heat));
$qs = 'range=' . rawurlencode($key) . ($key === 'custom' ? '&from=' . rawurlencode(query('from')) . '&to=' . rawurlencode(query('to')) : '');
?>
<div class="a-title"><div><h1>Visitor analytics</h1><p><?= e($label) ?> · recorded on your own server, no third-party tracker.</p></div>
    <div class="a-title-actions"><?= range_picker($key, 'admin/analytics') ?></div></div>

<div class="kpis kpis-6">
    <div class="kpi"><span class="k-ic violet"><?= icon('users', 22) ?></span><div><small>Visitors</small><strong><?= number_format($k['visitors']) ?></strong><?= trend_badge($k['visitors'], $prev['visitors']) ?></div></div>
    <div class="kpi"><span class="k-ic teal"><?= icon('eye', 22) ?></span><div><small>Page views</small><strong><?= number_format($k['pageviews']) ?></strong><?= trend_badge($k['pageviews'], $prev['pageviews']) ?></div></div>
    <div class="kpi"><span class="k-ic amber"><?= icon('refresh', 22) ?></span><div><small>Sessions</small><strong><?= number_format($k['sessions']) ?></strong><span class="trend"><?= number_format($k['pps'], 1) ?> pages / session</span></div></div>
    <div class="kpi"><span class="k-ic pink"><?= icon('clock', 22) ?></span><div><small>Avg. visit time</small><strong><?= fmt_secs($k['duration']) ?></strong><?= trend_badge($k['duration'], $prev['duration']) ?></div></div>
    <div class="kpi"><span class="k-ic violet"><?= icon('external', 22) ?></span><div><small>Bounce rate</small><strong><?= number_format($k['bounce'], 1) ?>%</strong><?= trend_badge($k['bounce'], $prev['bounce'], true) ?></div></div>
    <div class="kpi"><span class="k-ic teal"><?= icon('card', 22) ?></span><div><small>Conversion</small><strong><?= number_format($k['conversion'], 2) ?>%</strong><span class="trend"><?= (int) $k['orders'] ?> paid · <?= e(money($k['rpv'])) ?>/visitor</span></div></div>
</div>

<div class="a-grid">
    <section class="a-card span2">
        <div class="a-card-head"><h2>Traffic</h2><span class="legend-inline"><i style="background:#7c5cff"></i>Visitors <i style="background:#22c3a6"></i>Page views</span></div>
        <?= chart_lines($labels, ['Visitors' => ['#7c5cff', array_column($series, 'v')], 'Page views' => ['#22c3a6', array_column($series, 'pv')]]) ?>
        <p class="muted small"><?= number_format($k['new']) ?> new and <?= number_format(max(0, $k['visitors'] - $k['new'])) ?> returning visitors. Times are UTC.</p>
    </section>
    <section class="a-card live-card" data-live="<?= e(url('admin/analytics/live')) ?>">
        <div class="a-card-head"><h2><span class="live-dot"></span> Right now</h2><a href="<?= e(url('admin/analytics')) ?>" class="small">Refresh</a></div>
        <p class="live-n"><strong data-live-count><?= (int) $live['count'] ?></strong> <span>visitors in the last 5 minutes</span></p>
        <ul class="a-list" data-live-list>
            <?php foreach ($live['pages'] as $path => $n) : ?><li><span class="dot-s ok"></span><span><strong><?= e($path) ?></strong><small class="muted"><?= (int) $n ?> visitor(s)</small></span></li><?php endforeach; ?>
            <?php if (!$live['pages']) : ?><li class="muted">Nobody on the site right now.</li><?php endif; ?>
        </ul>
    </section>
</div>

<div class="a-grid">
    <section class="a-card span2">
        <div class="a-card-head"><h2>Top pages</h2><a href="<?= e(url('admin/export/pages?' . $qs)) ?>">Export CSV</a></div>
        <?php if (!$pages) : ?><p class="muted">No page views in this period yet.</p><?php else : ?>
        <div class="t-wrap"><table class="a-table">
            <thead><tr><th>Page</th><th class="num">Views</th><th class="num">Visitors</th><th class="num">Avg. time</th></tr></thead>
            <tbody><?php $pmax = max(1, ...array_map(static fn($r) => (int) $r['pv'], $pages)); foreach ($pages as $r) : ?><tr>
                <td><a href="<?= e(url(ltrim($r['path'], '/'))) ?>" target="_blank" rel="noopener"><strong><?= e($r['path']) ?></strong></a><small class="muted d-block"><?= e($r['title']) ?></small><div class="meter thin"><i style="width:<?= round($r['pv'] / $pmax * 100) ?>%"></i></div></td>
                <td class="num"><?= number_format((int) $r['pv']) ?></td><td class="num"><?= number_format((int) $r['v']) ?></td><td class="num"><?= $r['t'] ? fmt_secs((float) $r['t']) : '—' ?></td>
            </tr><?php endforeach; ?></tbody>
        </table></div><?php endif; ?>
    </section>
    <section class="a-card">
        <div class="a-card-head"><h2>Conversion funnel</h2></div>
        <?php $f0 = max(1, $funnel[0][1]); foreach ($funnel as $i => [$fl, $fn]) : ?>
            <div class="funnel-step"><div class="ti-row"><span><?= e($fl) ?></span><strong><?= number_format($fn) ?></strong></div><div class="meter"><i style="width:<?= min(100, round($fn / $f0 * 100, 1)) ?>%"></i></div><?php if ($i) : ?><small class="muted"><?= number_format($fn / $f0 * 100, 1) ?>% of visitors</small><?php endif; ?></div>
        <?php endforeach; ?>
    </section>
</div>

<div class="a-grid">
    <section class="a-card">
        <div class="a-card-head"><h2>Traffic sources</h2></div>
        <?= chart_bars(array_map(static fn($r) => [$r['label'], (int) $r['n'], $r['medium'] === 'direct' ? 'typed or bookmarked' : $r['medium']], $sources), 'int', 'No visits yet.') ?>
    </section>
    <section class="a-card">
        <div class="a-card-head"><h2>Referring websites</h2></div>
        <?= chart_bars(array_map(static fn($r) => [$r['label'], (int) $r['n']], $refs), 'int', 'No referrals yet.') ?>
    </section>
    <section class="a-card">
        <div class="a-card-head"><h2>Sales by source</h2></div>
        <?= chart_bars(array_map(static fn($r) => [$r['label'], (float) $r['rev'], $r['n'] . ' paid order(s)'], $sales), 'money', 'No paid orders in this period.') ?>
    </section>
</div>

<div class="a-grid">
    <section class="a-card"><div class="a-card-head"><h2>Devices</h2></div><?= chart_donut(array_map(static fn($r) => [$dev[$r['label']] ?? $r['label'], (int) $r['n']], $devices)) ?></section>
    <section class="a-card"><div class="a-card-head"><h2>Browsers</h2></div><?= chart_bars(array_map(static fn($r) => [$r['label'], (int) $r['n']], $browsers)) ?></section>
    <section class="a-card"><div class="a-card-head"><h2>Operating systems</h2></div><?= chart_bars(array_map(static fn($r) => [$r['label'], (int) $r['n']], $oses)) ?></section>
</div>

<div class="a-grid">
    <section class="a-card">
        <div class="a-card-head"><h2>Countries</h2></div>
        <?= chart_bars(array_map(static fn($r) => [$r['label'], (int) $r['n']], $countries), 'int', 'No country data.') ?>
        <?php if ($cfMissing) : ?><p class="hint small">Countries appear when your site is behind Cloudflare (free plan works) or your host sends a GeoIP country header. Languages are shown meanwhile.</p><?php endif; ?>
    </section>
    <section class="a-card"><div class="a-card-head"><h2>Browser languages</h2></div><?= chart_bars(array_map(static fn($r) => [$r['label'], (int) $r['n']], $langs)) ?></section>
    <section class="a-card">
        <div class="a-card-head"><h2>Landing pages & campaigns</h2></div>
        <?= chart_bars(array_map(static fn($r) => [$r['label'], (int) $r['n']], $entries), 'int', 'No sessions yet.') ?>
        <?php if ($campaigns) : ?><h3 class="small mt">Campaigns (utm_campaign)</h3><?= chart_bars(array_map(static fn($r) => [$r['label'], (int) $r['n'], $r['source']], $campaigns)) ?><?php endif; ?>
    </section>
</div>

<section class="a-card">
    <div class="a-card-head"><h2>Busiest days & hours <small class="muted">(UTC)</small></h2><a href="<?= e(url('admin/export/visits?' . $qs)) ?>">Export daily CSV</a></div>
    <div class="heat-wrap"><table class="heat">
        <thead><tr><th></th><?php for ($h = 0; $h < 24; $h++) : ?><th><?= $h % 3 === 0 ? $h : '' ?></th><?php endfor; ?></tr></thead>
        <tbody><?php foreach ([2, 3, 4, 5, 6, 7, 1] as $d) : ?><tr><th><?= $days[$d] ?></th><?php for ($h = 0; $h < 24; $h++) : $v = $heat[$d][$h]; ?><td style="--a:<?= round($v / $heatMax, 3) ?>" title="<?= e($days[$d] . ' ' . $h . ':00 · ' . $v . ' views') ?>"></td><?php endfor; ?></tr><?php endforeach; ?></tbody>
    </table></div>
    <p class="muted small">Analytics settings (cookies, Do-Not-Track, excluded IPs, retention) are in <a href="<?= e(url('admin/settings?tab=analytics')) ?>">Settings → Analytics</a>.</p>
</section>
