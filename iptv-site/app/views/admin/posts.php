<?php defined('APP') || exit; ?>
<div class="a-title"><div><h1>Blog (SEO)</h1><p>Articles help you rank for setup guides and device searches.</p></div><a class="btn btn-primary btn-sm" href="<?= e(url('admin/posts/new')) ?>"><?= icon('plus', 16) ?> New post</a></div>
<section class="a-card"><div class="t-wrap"><table class="a-table"><thead><tr><th>Title</th><th>URL</th><th>Status</th><th>Updated</th></tr></thead><tbody>
<?php if (!$rows) : ?><tr><td colspan="4" class="muted">No posts yet.</td></tr><?php endif; ?>
<?php foreach ($rows as $p) : ?><tr><td><a href="<?= e(url('admin/posts/' . $p['id'])) ?>"><strong><?= e($p['title']) ?></strong></a></td><td class="small">/blog/<?= e($p['slug']) ?></td><td><span class="pill pill-<?= $p['published'] ? 'ok' : 'muted' ?>"><?= $p['published'] ? 'Published' : 'Draft' ?></span></td><td><?= e(fmt_date($p['updated_at'])) ?></td></tr><?php endforeach; ?>
</tbody></table></div></section>
