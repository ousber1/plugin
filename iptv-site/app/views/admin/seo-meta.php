<?php defined('APP') || exit; require_once __DIR__ . '/../partials/seo-ui.php';
$types = ['' => 'All pages', 'route' => 'Built-in pages', 'page' => 'Builder pages', 'post' => 'Blog posts', 'missing' => 'Needs work']; ?>
<div class="a-title"><div><h1>Titles & meta</h1><p>The title, description, focus keyword and sharing image of every public page — with a Google preview and an SEO score.</p></div>
    <div class="a-title-actions"><a class="btn btn-ghost" href="<?= e(url('admin/seo/settings')) ?>"><?= icon('cog', 16) ?> Title template</a></div></div>
<nav class="a-tabs"><?php foreach ($types as $k => $l) : ?><a href="<?= e(url('admin/seo/meta' . ($k ? '?type=' . $k : ''))) ?>"<?= $type === $k ? ' aria-current="page"' : '' ?>><?= e($l) ?></a><?php endforeach; ?></nav>
<section class="a-card">
    <?php if (!$rows) : ?><p class="muted">Nothing here — every page has a description and a focus keyword.</p><?php else : ?>
    <div class="t-wrap"><table class="a-table">
        <thead><tr><th>Page</th><th>SEO title</th><th>Meta description</th><th>Focus keyword</th><th>Score</th><th></th></tr></thead>
        <tbody><?php foreach ($rows as $r) : $tl = mb_strlen($r['title']); $dl = mb_strlen($r['description']); ?><tr>
            <td><strong><?= e($r['label']) ?></strong><small class="muted d-block mono"><?= e($r['path']) ?></small><?= $r['noindex'] ? '<span class="pill pill-warn">noindex</span>' : '' ?></td>
            <td><?= $r['title'] !== '' ? e(mb_strimwidth($r['title'], 0, 60, '…')) . ' <small class="len ' . ($tl > 60 ? 'bad' : 'ok') . '">' . $tl . '</small>' : '<span class="muted">Default</span>' ?></td>
            <td><?= $r['description'] !== '' ? '<small>' . e(mb_strimwidth($r['description'], 0, 90, '…')) . '</small> <small class="len ' . ($dl < 70 || $dl > 165 ? 'warn' : 'ok') . '">' . $dl . '</small>' : '<span class="pill pill-bad">Missing</span>' ?></td>
            <td><?= $r['focus_kw'] !== '' ? '<span class="kw">' . e($r['focus_kw']) . '</span>' : '<span class="muted">—</span>' ?></td>
            <td><?= score_pill($r['score']) ?></td>
            <td><a class="btn btn-ghost btn-sm" href="<?= e(url('admin/seo/edit?type=' . rawurlencode($r['type']) . '&ref=' . rawurlencode($r['ref']))) ?>">Edit SEO</a></td>
        </tr><?php endforeach; ?></tbody>
    </table></div><?php endif; ?>
</section>
