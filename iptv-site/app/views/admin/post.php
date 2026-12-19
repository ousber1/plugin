<?php defined('APP') || exit; ?>
<div class="a-title"><div><h1><?= $post['id'] === 'new' ? 'New post' : 'Edit post' ?></h1><?php if ($post['id'] !== 'new' && $post['published']) : ?><p><a href="<?= e(url('blog/' . $post['slug'])) ?>" target="_blank">View live <?= icon('external', 14) ?></a></p><?php endif; ?></div><a class="btn btn-ghost btn-sm" href="<?= e(url('admin/posts')) ?>">← Posts</a></div>
<form class="a-grid" method="post" action="<?= e(url('admin/posts/' . $post['id'])) ?>"><?= App\Csrf::field() ?>
    <section class="a-card span2 form">
        <label>Title<input name="title" value="<?= e($post['title']) ?>" required maxlength="190"></label>
        <label>Body <small class="muted">Markdown: ## Heading, - list, 1. list, **bold**, [link](https://…)</small><textarea name="body" rows="18"><?= e($post['body']) ?></textarea></label>
    </section>
    <section class="a-card form">
        <label class="check"><input type="checkbox" name="published" value="1"<?= $post['published'] ? ' checked' : '' ?>> Published</label>
        <label>URL slug<input name="slug" value="<?= e($post['slug']) ?>" placeholder="auto from title"></label>
        <label>Excerpt<textarea name="excerpt" rows="3" maxlength="300"><?= e($post['excerpt']) ?></textarea></label>
        <h2 class="mt">SEO</h2>
        <label>Meta title <small class="muted">(≤ 60 chars)</small><input name="meta_title" value="<?= e($post['meta_title']) ?>" maxlength="190" data-count="60"></label>
        <label>Meta description <small class="muted">(≤ 160 chars)</small><textarea name="meta_description" rows="3" maxlength="300" data-count="160"><?= e($post['meta_description']) ?></textarea></label>
        <button class="btn btn-primary btn-block">Save post</button>
    </section>
</form>
