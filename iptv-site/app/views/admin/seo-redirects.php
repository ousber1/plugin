<?php defined('APP') || exit; require_once __DIR__ . '/../partials/seo-ui.php';
$r = $edit ?: ['id' => 0, 'source' => $prefill, 'target' => '', 'code' => 301, 'is_regex' => 0, 'active' => 1, 'note' => '']; ?>
<div class="a-title"><div><h1>Redirects & 404 monitor</h1><p>Send old addresses to new pages (keeps your Google ranking) and see which missing pages visitors hit.</p></div></div>
<nav class="a-tabs"><a href="<?= e(url('admin/seo/redirects')) ?>"<?= $tab === 'rules' ? ' aria-current="page"' : '' ?>>Redirects (<?= count($rules) ?>)</a><a href="<?= e(url('admin/seo/redirects?tab=404')) ?>"<?= $tab === '404' ? ' aria-current="page"' : '' ?>>404 log (<?= (int) $missingTotal ?>)</a></nav>
<?php if ($tab === 'rules') : ?>
<div class="a-grid">
    <section class="a-card span2">
        <div class="a-card-head"><h2>Redirect rules</h2><form class="a-filters" method="get"><input type="search" name="q" value="<?= e($q) ?>" placeholder="Search addresses"><button class="btn btn-ghost btn-sm">Search</button></form></div>
        <?php if (!$rules) : ?><p class="muted">No redirects yet. Add one on the right, or open the 404 log and click "Redirect".</p><?php else : ?>
        <div class="t-wrap"><table class="a-table">
            <thead><tr><th>From</th><th>To</th><th>Type</th><th class="num">Hits</th><th></th></tr></thead>
            <tbody><?php foreach ($rules as $x) : ?><tr<?= $x['active'] ? '' : ' class="muted"' ?>>
                <td><strong class="mono"><?= e($x['source']) ?></strong><?= $x['is_regex'] ? ' <span class="pill pill-info">pattern</span>' : '' ?><?php if ($x['note']) : ?><small class="muted d-block"><?= e($x['note']) ?></small><?php endif; ?></td>
                <td class="mono small"><?= $x['target'] !== '' ? e($x['target']) : '<span class="muted">—</span>' ?></td>
                <td><span class="pill<?= (int) $x['code'] >= 400 ? ' pill-warn' : '' ?>"><?= (int) $x['code'] ?></span></td>
                <td class="num"><?= (int) $x['hits'] ?><small class="muted d-block"><?= e(ago($x['last_hit'])) ?></small></td>
                <td><div class="inline-actions"><a class="btn btn-ghost btn-sm" href="<?= e(url('admin/seo/redirects?edit=' . $x['id'])) ?>">Edit</a>
                    <form method="post" action="<?= e(url('admin/seo/redirects')) ?>"><?= App\Csrf::field() ?><input type="hidden" name="id" value="<?= (int) $x['id'] ?>"><button class="btn btn-ghost btn-sm" name="do" value="toggle"><?= $x['active'] ? 'Pause' : 'Turn on' ?></button><button class="btn btn-ghost btn-sm" name="do" value="delete" data-confirm="Delete this redirect?">Delete</button></form></div></td>
            </tr><?php endforeach; ?></tbody>
        </table></div><?php endif; ?>
    </section>
    <section class="a-card">
        <h2><?= $r['id'] ? 'Edit redirect' : 'New redirect' ?></h2>
        <form class="form" method="post" action="<?= e(url('admin/seo/redirects')) ?>"><?= App\Csrf::field() ?><input type="hidden" name="do" value="save"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
            <label>Old address<input name="source" value="<?= e($r['source']) ?>" required maxlength="255" placeholder="/old-page" class="mono"></label>
            <label>Type<select name="code" data-redirect-code><?php foreach (App\Redirects::CODES as $c => $l) : ?><option value="<?= $c ?>"<?= (int) $r['code'] === $c ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></label>
            <label>New address <small class="muted">(not needed for 410/451)</small><input name="target" value="<?= e($r['target']) ?>" maxlength="255" placeholder="/pricing or https://…" class="mono"></label>
            <label class="check"><input type="checkbox" name="is_regex" value="1"<?= $r['is_regex'] ? ' checked' : '' ?>> Pattern (regular expression) — e.g. <code>^/old-blog/(.*)$</code> → <code>/blog/$1</code></label>
            <label class="check"><input type="checkbox" name="active" value="1"<?= $r['active'] ? ' checked' : '' ?>> Active</label>
            <label>Note<input name="note" value="<?= e($r['note']) ?>" maxlength="190"></label>
            <div class="btn-row"><button class="btn btn-primary">Save redirect</button><?php if ($r['id']) : ?><a class="btn btn-ghost" href="<?= e(url('admin/seo/redirects')) ?>">Cancel</a><?php endif; ?></div>
            <p class="hint small">Use 301 for pages that moved for good. Admin, account, sign-in and payment addresses can never be redirected, so you can't lock yourself out.</p>
        </form>
        <details class="adv"><summary>Bulk import (CSV)</summary>
            <form class="form" method="post" action="<?= e(url('admin/seo/redirects')) ?>"><?= App\Csrf::field() ?><input type="hidden" name="do" value="import">
                <label>One per line: <code>old,new,code</code><textarea name="csv" rows="5" class="mono" placeholder="/old-plans,/pricing,301&#10;/promo-2023,/,301"></textarea></label>
                <button class="btn btn-ghost btn-sm">Import</button></form></details>
    </section>
</div>
<?php else : ?>
<section class="a-card">
    <div class="a-card-head"><h2>Missing pages (404)</h2>
        <div class="inline-actions"><a class="btn btn-ghost btn-sm" href="<?= e(url('admin/seo/redirects?tab=404' . (query('bots') ? '' : '&bots=1'))) ?>"><?= query('bots') ? 'Hide bots' : 'Include bots' ?></a>
        <form method="post" action="<?= e(url('admin/seo/redirects')) ?>"><?= App\Csrf::field() ?><button class="btn btn-ghost btn-sm" name="do" value="nf_clear" data-confirm="Clear the whole 404 log?">Clear log</button></form></div></div>
    <?php if (!$missing) : ?><p class="muted">No 404s recorded. Visitors are finding everything.</p><?php else : ?>
    <div class="t-wrap"><table class="a-table">
        <thead><tr><th>Address</th><th class="num">Hits</th><th>Last seen</th><th>Came from</th><th></th></tr></thead>
        <tbody><?php foreach ($missing as $m) : ?><tr>
            <td><strong class="mono"><?= e($m['path']) ?></strong><?= $m['is_bot'] ? ' <span class="pill">bot</span>' : '' ?></td>
            <td class="num"><?= (int) $m['hits'] ?></td><td><?= e(ago($m['last_seen'])) ?></td>
            <td class="small mono"><?= $m['referrer'] !== '' ? e(mb_strimwidth($m['referrer'], 0, 60, '…')) : '<span class="muted">Direct</span>' ?></td>
            <td><div class="inline-actions"><a class="btn btn-primary btn-sm" href="<?= e(url('admin/seo/redirects?from=' . rawurlencode($m['path']))) ?>">Redirect</a>
                <form method="post" action="<?= e(url('admin/seo/redirects')) ?>"><?= App\Csrf::field() ?><input type="hidden" name="id" value="<?= (int) $m['id'] ?>"><button class="btn btn-ghost btn-sm" name="do" value="nf_delete">Ignore</button></form></div></td>
        </tr><?php endforeach; ?></tbody>
    </table></div><?php endif; ?>
    <p class="hint small">Hacking probes (.php, .env, .git …) are not logged. Turn the 404 log off in SEO settings → Sitemap & robots.</p>
</section>
<?php endif; ?>
