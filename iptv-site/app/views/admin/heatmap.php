<?php defined('APP') || exit; require_once __DIR__ . '/../partials/charts.php';
$devs = ['d' => ['Desktop', 1280], 't' => ['Tablet', 820], 'm' => ['Phone', 390]]; ?>
<div class="a-title"><div><h1>Click heatmaps</h1><p><?= e($label) ?> · where visitors click and how far they scroll, per page and device.</p></div>
    <div class="a-title-actions"><?= range_picker($key, 'admin/stats/heatmap', array_filter(['path' => query('path'), 'device' => query('device')])) ?><a class="btn btn-ghost" href="<?= e(url('admin/stats')) ?>">← Visitor log</a></div></div>
<form class="a-filters" method="get" action="<?= e(url('admin/stats/heatmap')) ?>"><input type="hidden" name="range" value="<?= e(query('range')) ?>">
    <select name="path" onchange="this.form.submit()"><?php if (!$paths) : ?><option value="/">/ (no clicks recorded yet)</option><?php endif; ?><?php foreach ($paths as $p) : ?><option value="<?= e($p['path']) ?>"<?= $p['path'] === $path ? ' selected' : '' ?>><?= e($p['path']) ?> — <?= (int) $p['n'] ?> clicks</option><?php endforeach; ?></select>
    <div class="seg"><?php foreach ($devs as $k => [$l]) : ?><a href="<?= e(url('admin/stats/heatmap?' . http_build_query(array_filter(['path' => $path, 'device' => $k, 'range' => query('range')])))) ?>"<?= $dev === $k ? ' aria-current="true"' : '' ?>><?= e($l) ?></a><?php endforeach; ?></div>
</form>
<div class="a-grid">
    <section class="a-card span2">
        <div class="a-card-head"><h2><?= e($path) ?> · <?= e($devs[$dev][0]) ?></h2><span class="muted small"><?= count($points) ?> clicks</span></div>
        <div class="hm" data-heatmap data-src="<?= e(url(ltrim($path, '/')) . '?_hm=1') ?>" data-w="<?= (int) $devs[$dev][1] ?>">
            <div class="hm-stage"><iframe title="Page preview" tabindex="-1" loading="lazy"></iframe><canvas aria-hidden="true"></canvas></div>
        </div>
        <script type="application/json" data-heatmap-points><?= json_encode(array_map(static fn($p) => [(int) $p['x'], (int) $p['y']], $points)) ?></script>
        <p class="hint small">Red = most clicks. Visitors in the admin area are not recorded. Turn click recording off under Settings → Analytics.</p>
    </section>
    <section class="a-card">
        <div class="a-card-head"><h2>Scroll reach</h2><span class="muted small"><?= number_format($views) ?> views</span></div>
        <?php foreach ($reach as $pct => $share) : ?><div class="funnel-step"><div class="ti-row"><span>Reached <?= $pct ?>% of the page</span><strong><?= number_format($share, 0) ?>%</strong></div><div class="meter"><i style="width:<?= round($share, 1) ?>%"></i></div></div><?php endforeach; ?>
        <p class="hint small">If few visitors reach 75%, move your plans and buttons higher up.</p>
        <h3 class="mt">Links clicked to leave</h3>
        <?= chart_bars(array_map(static fn($t) => [(string) preg_replace('#^https?://#', '', $t['target']), (int) $t['n']], $targets), 'int', 'None.') ?>
    </section>
</div>
<script src="<?= e(asset('js/admin-heatmap.js')) ?>" defer></script>
