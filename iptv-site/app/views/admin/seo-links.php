<?php defined('APP') || exit; require_once __DIR__ . '/../partials/seo-ui.php'; ?>
<div class="a-title"><div><h1>Broken link checker</h1><p>Links on your pages that lead nowhere hurt visitors and rankings.</p></div>
    <div class="a-title-actions"><form method="post" action="<?= e(url('admin/seo/audit')) ?>" data-busy="Scanning…"><?= App\Csrf::field() ?><button class="btn btn-ghost"><?= icon('refresh', 16) ?> Scan pages again</button></form></div></div>
<div class="a-grid">
    <section class="a-card">
        <div class="a-card-head"><h2>Internal links</h2></div>
        <?php if (!$audit) : ?><p class="muted">Run a scan first.</p><?php elseif (!$audit['broken']) : ?><p><?= chk_icon('ok') ?> All internal links work (<?= e(ago(gmdate('Y-m-d H:i:s', (int) $audit['ts']))) ?>).</p><?php else : ?>
        <ul class="chk-list"><?php foreach ($audit['broken'] as $br) : ?><li><?= chk_icon('bad') ?><span><strong class="mono"><?= e($br['url']) ?></strong> — HTTP <?= (int) $br['code'] ?><small class="muted d-block">Linked from <?= e(implode(', ', $br['from'])) ?></small><a class="small" href="<?= e(url('admin/seo/redirects?from=' . rawurlencode($br['url']))) ?>">Create a redirect</a></span></li><?php endforeach; ?></ul><?php endif; ?>
    </section>
    <section class="a-card span2">
        <div class="a-card-head"><h2>External links</h2>
            <div class="inline-actions"><form method="post" action="<?= e(url('admin/seo/links')) ?>" data-busy="Checking…"><?= App\Csrf::field() ?><button class="btn btn-primary btn-sm" name="do" value="check">Check now<?= $pending ? ' (' . (int) $pending . ' waiting)' : '' ?></button></form>
            <form method="post" action="<?= e(url('admin/seo/links')) ?>"><?= App\Csrf::field() ?><button class="btn btn-ghost btn-sm" name="do" value="recheck">Re-check all</button></form></div></div>
        <?php if (!$external) : ?><p class="muted">No external links found yet. They are collected by the page scan and checked a few at a time by the cron job.</p><?php else : ?>
        <div class="t-wrap"><table class="a-table">
            <thead><tr><th>Link</th><th>Status</th><th>Found on</th><th></th></tr></thead>
            <tbody><?php foreach ($external as $l) : $bad = $l['checked_at'] && ((int) $l['status'] >= 400 || (int) $l['status'] === 0); ?><tr>
                <td class="mono small"><a href="<?= e($l['url']) ?>" target="_blank" rel="noopener nofollow"><?= e(mb_strimwidth($l['url'], 0, 70, '…')) ?></a></td>
                <td><?php if (!$l['checked_at']) : ?><span class="pill">Waiting</span><?php elseif ($bad) : ?><span class="pill pill-bad"><?= (int) $l['status'] ?: 'Error' ?></span><small class="muted d-block"><?= e($l['error']) ?></small><?php else : ?><span class="pill pill-ok"><?= (int) $l['status'] ?></span><?php endif; ?></td>
                <td class="mono small"><?= e($l['found_on']) ?></td>
                <td><form method="post" action="<?= e(url('admin/seo/links')) ?>"><?= App\Csrf::field() ?><input type="hidden" name="id" value="<?= (int) $l['id'] ?>"><button class="btn btn-ghost btn-sm" name="do" value="forget">Dismiss</button></form></td>
            </tr><?php endforeach; ?></tbody>
        </table></div><?php endif; ?>
        <p class="hint small">3xx means the link redirects (fine, but you can update it). Some sites block automated checks and show 403 even though the page works.</p>
    </section>
</div>
