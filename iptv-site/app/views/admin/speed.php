<?php defined('APP') || exit; require_once __DIR__ . '/../partials/seo-ui.php';
$c = static fn(string $k, string $d = '0') => setting($k, $d) === '1' ? ' checked' : '';
$psiCard = static function (?array $r, string $label): string {
    if (!$r) {
        return '<p class="muted">No ' . e(strtolower($label)) . ' test yet.</p>';
    }
    $h = '<div class="psi-cats">';
    foreach ($r['categories'] as $n => $s) {
        $h .= '<div>' . score_ring((int) $s, 78) . '<small>' . e($n) . '</small></div>';
    }
    $h .= '</div>';
    if ($r['field']) {
        $h .= '<h3 class="mt">Real visitors (Chrome UX report)' . ($r['field_overall'] ? ' — <span class="pill ' . ($r['field_overall'] === 'FAST' ? 'pill-ok' : ($r['field_overall'] === 'SLOW' ? 'pill-bad' : 'pill-warn')) . '">' . e(ucfirst(strtolower($r['field_overall']))) . '</span>' : '') . '</h3><ul class="cwv">';
        foreach ($r['field'] as [$n, $v, $cat]) {
            $h .= '<li><span>' . e($n) . '</span><strong class="' . ($cat === 'FAST' ? 'ok' : ($cat === 'SLOW' ? 'bad' : 'warn')) . '">' . e($v) . '</strong></li>';
        }
        $h .= '</ul>';
    }
    $h .= '<h3 class="mt">Lab test</h3><ul class="cwv">';
    foreach ($r['lab'] as [$n, $v, $s]) {
        $h .= '<li><span>' . e($n) . '</span><strong class="' . ($s === null ? '' : ($s >= 0.9 ? 'ok' : ($s >= 0.5 ? 'warn' : 'bad'))) . '">' . e($v) . '</strong></li>';
    }
    $h .= '</ul>';
    if ($r['opportunities']) {
        $h .= '<details class="adv"><summary>' . count($r['opportunities']) . ' suggestions from Google</summary><ul class="chk-list">';
        foreach ($r['opportunities'] as $o) {
            $h .= '<li>' . chk_icon($o['score'] < 0.5 ? 'bad' : 'warn') . '<span>' . e($o['title']) . ($o['value'] !== '' ? ' <small class="muted">' . e($o['value']) . '</small>' : '') . '</span></li>';
        }
        $h .= '</ul></details>';
    }
    return $h . '<p class="muted small">' . e($r['url']) . ' · ' . e(ago(gmdate('Y-m-d H:i:s', (int) $r['ts']))) . '</p>';
}; ?>
<div class="a-title"><div><h1>Speed & optimization</h1><p>Test your speed with Google, then switch on caching, image compression and other fixes.</p></div></div>

<section class="a-card" id="psi">
    <div class="a-card-head"><h2>Google PageSpeed Insights</h2><span class="muted small">Lighthouse test from Google's servers + real Chrome user data</span></div>
    <form class="a-filters" method="post" action="<?= e(url('admin/speed')) ?>" data-busy="Testing (up to a minute)…"><?= App\Csrf::field() ?><input type="hidden" name="do" value="psi">
        <label class="grow">Page<input name="path" value="/" class="mono" placeholder="/pricing"></label>
        <select name="strategy"><option value="mobile">Phone</option><option value="desktop">Computer</option></select>
        <button class="btn btn-primary btn-sm">Run test</button></form>
    <div class="a-grid">
        <div><h3>Phone</h3><?= $psiCard($psiM, 'Phone') ?></div>
        <div><h3>Computer</h3><?= $psiCard($psiD, 'Computer') ?></div>
    </div>
    <?php if (count($hist) > 1) : ?><details class="adv"><summary>History</summary><div class="t-wrap"><table class="a-table"><thead><tr><th>When</th><th>Page</th><th>Device</th><th class="num">Perf.</th><th class="num">SEO</th><th class="num">Access.</th></tr></thead><tbody>
        <?php foreach ($hist as $h) : ?><tr><td><?= e(ago(gmdate('Y-m-d H:i:s', (int) $h['ts']))) ?></td><td class="mono small"><?= e((string) preg_replace('#^https?://[^/]+#', '', $h['url']) ?: '/') ?></td><td><?= e($h['strategy']) ?></td><td class="num"><?= (int) ($h['categories']['Performance'] ?? 0) ?></td><td class="num"><?= (int) ($h['categories']['SEO'] ?? 0) ?></td><td class="num"><?= (int) ($h['categories']['Accessibility'] ?? 0) ?></td></tr><?php endforeach; ?>
    </tbody></table></div></details><?php endif; ?>
</section>

<div class="a-grid">
<section class="a-card span2" id="server">
    <div class="a-card-head"><h2>Server check</h2><form class="inline-actions" method="post" action="<?= e(url('admin/speed')) ?>" data-busy="Testing…"><?= App\Csrf::field() ?><input type="hidden" name="do" value="selftest"><input name="path" value="/" class="mono" style="width:9rem" aria-label="Page"><button class="btn btn-ghost btn-sm">Test from your server</button></form></div>
    <?php if (!$self) : ?><p class="muted">Checks response time, compression, browser caching, page weight and scripts on your own hosting.</p><?php else : ?>
    <div class="score-row"><?= score_ring((int) $self['score'], 96) ?><ul class="score-legend"><li>Response <strong><?= number_format($self['ttfb'] * 1000) ?> ms</strong></li><li>Loaded in <strong><?= number_format($self['total'] * 1000) ?> ms</strong></li><li>HTML <strong><?= number_format($self['size'] / 1024, 1) ?> KB</strong> · <?= (int) $self['counts']['css'] ?> CSS · <?= (int) $self['counts']['js'] ?> JS · <?= (int) $self['counts']['img'] ?> images</li></ul></div>
    <ul class="chk-list"><?php foreach ($self['checks'] as [$st, $label, $val, $fix]) : ?><li><?= chk_icon($st) ?><span><strong><?= e($label) ?></strong> — <?= e($val) ?><?php if ($st !== 'ok' && $fix) : ?><small class="muted d-block"><?= e($fix) ?></small><?php endif; ?></span></li><?php endforeach; ?></ul>
    <?php endif; ?>
</section>
<section class="a-card" id="cache">
    <div class="a-card-head"><h2>Page cache</h2><?= setting('cache_on') === '1' ? '<span class="pill pill-ok">On</span>' : '<span class="pill">Off</span>' ?></div>
    <p class="small muted">Saves finished public pages so signed-out visitors get them instantly. Never caches signed-in customers, checkout, forms or the admin. Cleared automatically when you change anything in the admin.</p>
    <form class="form" method="post" action="<?= e(url('admin/speed')) ?>"><?= App\Csrf::field() ?><input type="hidden" name="do" value="cache_save">
        <label class="check"><input type="checkbox" name="cache_on" value="1"<?= $c('cache_on') ?>> Turn on the page cache</label>
        <label>Keep pages for<select name="cache_ttl"><?php foreach ([600 => '10 minutes', 3600 => '1 hour', 21600 => '6 hours', 86400 => '1 day'] as $s => $l) : ?><option value="<?= $s ?>"<?= (int) setting('cache_ttl', '3600') === $s ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></label>
        <label>Never cache these paths <small class="muted">(one per line, * at the end for "starts with")</small><textarea name="cache_exclude" rows="2" class="mono"><?= e(setting('cache_exclude')) ?></textarea></label>
        <button class="btn btn-primary btn-sm">Save</button></form>
    <form method="post" action="<?= e(url('admin/speed')) ?>" class="mt"><?= App\Csrf::field() ?><button class="btn btn-ghost btn-sm" name="do" value="cache_clear">Clear cache (<?= (int) $cache['files'] ?> pages, <?= number_format($cache['bytes'] / 1024) ?> KB)</button></form>
</section>
</div>

<div class="a-grid">
<section class="a-card" id="optimise">
    <div class="a-card-head"><h2>Front-end optimisation</h2></div>
    <form class="form" method="post" action="<?= e(url('admin/speed')) ?>"><?= App\Csrf::field() ?><input type="hidden" name="do" value="opt_save">
        <label class="check"><input type="checkbox" name="opt_lazy" value="1"<?= $c('opt_lazy', '1') ?>> Lazy-load images below the fold</label>
        <label>Load the first <input type="number" name="opt_lazy_skip" min="0" max="5" value="<?= (int) setting('opt_lazy_skip', '1') ?>" style="width:4rem"> image(s) right away (your hero/logo — helps LCP)</label>
        <label class="check"><input type="checkbox" name="opt_webp" value="1"<?= $c('opt_webp') ?><?= $webp ? '' : ' disabled' ?>> Serve WebP copies of optimised images<?= $webp ? '' : ' (needs WebP support in PHP GD)' ?></label>
        <label class="check"><input type="checkbox" name="opt_minify" value="1"<?= $c('opt_minify') ?>> Minify HTML (remove comments and extra spaces)</label>
        <label>Preconnect to <small class="muted">(external hosts you load from, one per line)</small><textarea name="opt_preconnect" rows="2" class="mono" placeholder="https://www.googletagmanager.com"><?= e(setting('opt_preconnect')) ?></textarea></label>
        <div class="row2"><label>Max image width (px)<input type="number" name="img_max_width" min="640" max="4000" value="<?= (int) setting('img_max_width', '1920') ?>"></label><label>JPEG/WebP quality<input type="number" name="img_quality" min="50" max="95" value="<?= (int) setting('img_quality', '82') ?>"></label></div>
        <label>PageSpeed API key <small class="muted">(optional, free — avoids "too many requests")</small><input name="psi_key" type="password" autocomplete="off" placeholder="<?= App\Settings::get('psi_key') ? 'saved' : 'AIza…' ?>"></label>
        <button class="btn btn-primary btn-sm">Save</button></form>
</section>
<section class="a-card" id="images">
    <div class="a-card-head"><h2>Image optimiser</h2></div>
    <p><strong><?= (int) $imgTotal['n'] ?></strong> images in the media library, <strong><?= number_format((int) $imgTotal['bytes'] / 1024 / 1024, 2) ?> MB</strong>. <strong><?= (int) $pendingImg ?></strong> not optimised yet.</p>
    <?php if (!$gd) : ?><p class="a-alert small">PHP GD is not enabled. Turn it on in cPanel → Select PHP Version → Extensions → gd.</p><?php endif; ?>
    <p class="small muted">Resizes large photos, recompresses JPEG/PNG and creates WebP copies. Originals are kept in storage/originals so you can undo.</p>
    <div class="connect-actions"><form method="post" action="<?= e(url('admin/speed')) ?>" data-busy="Optimising…"><?= App\Csrf::field() ?><button class="btn btn-primary btn-sm" name="do" value="images"<?= $pendingImg && $gd ? '' : ' disabled' ?>>Optimise <?= min(15, (int) $pendingImg) ?> image(s)</button></form>
        <form method="post" action="<?= e(url('admin/speed')) ?>"><?= App\Csrf::field() ?><button class="btn btn-ghost btn-sm" name="do" value="images_restore" data-confirm="Put all original images back?">Restore originals</button></form></div>
</section>
<section class="a-card" id="database">
    <div class="a-card-head"><h2>Database cleanup</h2></div>
    <form class="form" method="post" action="<?= e(url('admin/speed')) ?>"><?= App\Csrf::field() ?><input type="hidden" name="do" value="cleanup">
        <?php foreach (['visits' => 'Old visitor analytics', 'events' => 'Old clicks & heatmap data', 'notfound' => 'Old 404 log entries', 'audit' => 'Old audit log entries', 'notifications' => 'Read customer notifications', 'seolog' => 'Old search-engine log', 'revisions' => 'Old page revisions (keeps the last 20)', 'ratelimits' => 'Expired rate limits', 'resets' => 'Expired password-reset links', 'optimize' => 'Optimise tables afterwards'] as $k => $l) : ?>
            <label class="check"><input type="checkbox" name="tasks[]" value="<?= $k ?>"<?= in_array($k, ['ratelimits', 'resets', 'optimize'], true) ? ' checked' : '' ?>> <?= e($l) ?></label>
        <?php endforeach; ?>
        <label>Delete entries older than<select name="days"><?php foreach ([30 => '30 days', 90 => '90 days', 180 => '6 months', 365 => '1 year', 730 => '2 years'] as $d => $l) : ?><option value="<?= $d ?>"<?= $d === 365 ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></label>
        <button class="btn btn-primary btn-sm" data-confirm="Delete the selected old data? This cannot be undone.">Clean up</button></form>
    <details class="adv"><summary>Table sizes</summary><div class="t-wrap"><table class="a-table"><thead><tr><th>Table</th><th class="num">Rows</th><th class="num">Size</th></tr></thead><tbody>
        <?php foreach ($tables as $t) : ?><tr><td class="mono"><?= e($t['name']) ?></td><td class="num"><?= number_format((int) $t['n']) ?></td><td class="num"><?= number_format((int) $t['bytes'] / 1024) ?> KB</td></tr><?php endforeach; ?></tbody></table></div></details>
</section>
</div>
