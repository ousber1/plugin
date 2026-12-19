<?php defined('APP') || exit; ?>
<div class="a-title"><div><h1>Pages & builder</h1><p>Design your home page and extra landing pages with drag-and-drop sections, like Elementor.</p></div></div>
<div class="a-grid">
    <section class="a-card span2">
        <div class="a-card-head"><h2>Your pages</h2></div>
        <div class="t-wrap"><table class="a-table">
            <thead><tr><th>Page</th><th>Address</th><th>Status</th><th>Updated</th><th></th></tr></thead>
            <tbody><?php foreach ($rows as $r) : $href = $r['is_home'] ? url('') : url($r['slug']); ?><tr>
                <td><a href="<?= e(url('admin/pages/' . $r['id'] . '/edit')) ?>"><strong><?= e($r['title']) ?></strong></a><?php if ($r['is_home']) : ?> <span class="pill pill-info">Home page</span><?php endif; ?><?php if ($r['has_draft']) : ?> <span class="pill pill-warn">Unpublished changes</span><?php endif; ?></td>
                <td><small class="mono"><?= e($r['is_home'] ? '/' : '/' . $r['slug']) ?></small></td>
                <td><?= $r['status'] === 'published' ? '<span class="pill pill-ok">Published</span>' : '<span class="pill">Draft</span>' ?><?= $r['noindex'] ? ' <span class="pill">Hidden from Google</span>' : '' ?></td>
                <td><small class="muted"><?= e(fmt_date($r['updated_at'], true)) ?></small></td>
                <td><div class="inline-actions">
                    <a class="btn btn-primary btn-sm" href="<?= e(url('admin/pages/' . $r['id'] . '/edit')) ?>"><?= icon('grid', 15) ?> Edit</a>
                    <?php if ($r['status'] === 'published') : ?><a class="btn btn-ghost btn-sm" href="<?= e($href) ?>" target="_blank" rel="noopener">View</a><?php endif; ?>
                    <form method="post" action="<?= e(url('admin/pages')) ?>"><?= App\Csrf::field() ?><input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                        <button class="btn btn-ghost btn-sm" name="do" value="duplicate">Duplicate</button>
                        <?php if (!$r['is_home']) : ?>
                            <button class="btn btn-ghost btn-sm" name="do" value="home" data-confirm="Make “<?= e($r['title']) ?>” your home page?">Set as home</button>
                            <button class="btn btn-ghost btn-sm" name="do" value="delete" data-confirm="Delete “<?= e($r['title']) ?>”? This cannot be undone.">Delete</button>
                        <?php endif; ?>
                    </form>
                </div></td>
            </tr><?php endforeach; ?></tbody>
        </table></div>
    </section>
    <section class="a-card">
        <h2>New page</h2>
        <form class="form" method="post" action="<?= e(url('admin/pages')) ?>"><?= App\Csrf::field() ?><input type="hidden" name="do" value="create">
            <label>Title<input name="title" required maxlength="190" placeholder="e.g. Firestick setup"></label>
            <label>Web address <small class="muted">(optional, e.g. firestick-setup)</small><input name="slug" maxlength="100" pattern="[A-Za-z0-9-]*"></label>
            <label>Start from<select name="template"><option value="landing">Landing page (hero, features, plans, FAQ)</option><option value="home">Copy of the full home layout</option><option value="blank">Blank page with a text block</option></select></label>
            <button class="btn btn-primary"><?= icon('plus', 16) ?> Create and open editor</button>
        </form>
        <p class="hint small mt">Pages are saved as drafts until you press <strong>Publish</strong> in the editor. Published pages are added to the sitemap automatically.</p>
    </section>
</div>
