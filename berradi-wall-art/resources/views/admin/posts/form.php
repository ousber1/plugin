<?php
$isEdit = $p !== null;
$this->layout('layouts/admin', ['title' => $isEdit ? __('blog.edit') : __('blog.new')]);
$v = fn (string $k, $default = '') => old($k, $p[$k] ?? $default);
$sel = array_map('intval', (array) old('products', $linked));
?>
<a class="small d-inline-block mb-3" href="<?= e(route('admin.posts.index')) ?>"><i class="bi bi-arrow-<?= is_rtl() ? 'right' : 'left' ?> me-1"></i><?= e(__('blog.admin_title')) ?></a>
<?php if (errors() !== []): ?><div class="alert alert-danger"><?php foreach (errors() as $m): ?><div><?= e(is_array($m) ? (string) ($m[0] ?? '') : (string) $m) ?></div><?php endforeach; ?></div><?php endif; ?>
<form method="post" action="<?= e($isEdit ? route('admin.posts.update', ['id' => $p['id']]) : route('admin.posts.store')) ?>" enctype="multipart/form-data" novalidate id="post-form">
    <?= csrf_field() ?>
    <div class="row g-3">
        <div class="col-lg-8">
            <div class="admin-card mb-3"><div class="card-body">
                <ul class="nav nav-tabs mb-3" role="tablist">
                    <li class="nav-item"><button class="nav-link active" type="button" data-bs-toggle="tab" data-bs-target="#post-fr">Français</button></li>
                    <li class="nav-item"><button class="nav-link" type="button" data-bs-toggle="tab" data-bs-target="#post-ar">العربية</button></li>
                </ul>
                <div class="tab-content">
                    <div class="tab-pane fade show active" id="post-fr">
                        <label class="form-label small fw-semibold" for="title"><?= e(__('blog.a_title')) ?> *</label>
                        <input class="form-control mb-2<?= invalid('title') ?>" id="title" name="title" maxlength="191" value="<?= e((string) $v('title')) ?>" required>
                        <label class="form-label small fw-semibold" for="excerpt"><?= e(__('blog.a_excerpt')) ?></label>
                        <textarea class="form-control mb-2" id="excerpt" name="excerpt" rows="2" maxlength="500"><?= e((string) $v('excerpt')) ?></textarea>
                        <label class="form-label small fw-semibold" for="body"><?= e(__('blog.a_body')) ?> *</label>
                        <textarea class="form-control font-monospace<?= invalid('body') ?>" id="body" name="body" rows="18" required><?= e((string) $v('body')) ?></textarea>
                    </div>
                    <div class="tab-pane fade" id="post-ar" dir="rtl">
                        <label class="form-label small fw-semibold" for="ar_title"><?= e(__('blog.a_title')) ?></label>
                        <input class="form-control mb-2" id="ar_title" name="ar_title" maxlength="191" value="<?= e((string) old('ar_title', $ar['title'] ?? '')) ?>">
                        <label class="form-label small fw-semibold" for="ar_excerpt"><?= e(__('blog.a_excerpt')) ?></label>
                        <textarea class="form-control mb-2" id="ar_excerpt" name="ar_excerpt" rows="2" maxlength="500"><?= e((string) old('ar_excerpt', $ar['excerpt'] ?? '')) ?></textarea>
                        <label class="form-label small fw-semibold" for="ar_body"><?= e(__('blog.a_body')) ?></label>
                        <textarea class="form-control" id="ar_body" name="ar_body" rows="18"><?= e((string) old('ar_body', $ar['body'] ?? '')) ?></textarea>
                        <p class="form-text"><?= e(__('blog.ar_help')) ?></p>
                    </div>
                </div>
                <details class="mt-3 small"><summary class="text-gold"><?= e(__('blog.md_help_title')) ?></summary>
                    <pre class="bg-light p-2 mt-2 mb-0 small" style="white-space:pre-wrap"><?= e(__('blog.md_help')) ?></pre>
                </details>
            </div></div>
            <div class="admin-card"><div class="card-body">
                <h2 class="h6"><?= e(__('blog.a_seo')) ?></h2>
                <div class="row g-2">
                    <div class="col-md-6"><label class="form-label small"><?= e(__('blog.a_slug')) ?></label><input class="form-control form-control-sm<?= invalid('slug') ?>" name="slug" value="<?= e((string) $v('slug')) ?>" placeholder="<?= e(__('blog.a_slug_auto')) ?>"></div>
                    <div class="col-md-6"><label class="form-label small"><?= e(__('blog.a_seo_title')) ?></label><input class="form-control form-control-sm" name="seo_title" maxlength="191" value="<?= e((string) $v('seo_title')) ?>"></div>
                    <div class="col-12"><label class="form-label small"><?= e(__('blog.a_seo_desc')) ?></label><input class="form-control form-control-sm" name="seo_description" maxlength="320" value="<?= e((string) $v('seo_description')) ?>"></div>
                </div>
            </div></div>
        </div>
        <div class="col-lg-4">
            <div class="admin-card mb-3"><div class="card-body">
                <label class="form-label small fw-semibold"><?= e(__('blog.a_status')) ?></label>
                <select class="form-select form-select-sm mb-2" name="status"><option value="draft" <?= $v('status', 'draft') === 'draft' ? 'selected' : '' ?>><?= e(__('blog.s_draft')) ?></option><option value="published" <?= $v('status') === 'published' ? 'selected' : '' ?>><?= e(__('blog.s_publish')) ?></option></select>
                <label class="form-label small"><?= e(__('blog.a_date')) ?></label>
                <input class="form-control form-control-sm mb-2" type="datetime-local" name="published_at" value="<?= e($v('published_at') ? date('Y-m-d\TH:i', strtotime((string) $v('published_at'))) : '') ?>">
                <label class="form-label small fw-semibold"><?= e(__('blog.a_category')) ?></label>
                <select class="form-select form-select-sm mb-3" name="category"><?php foreach (\App\Services\Blog\Posts::CATEGORIES as $c): ?><option value="<?= $c ?>" <?= $v('category', 'guides') === $c ? 'selected' : '' ?>><?= e(__('blog.cat_' . $c)) ?></option><?php endforeach; ?></select>
                <div class="d-flex gap-2">
                    <button class="btn btn-bwa btn-sm flex-grow-1" type="submit"><?= e(__('common.save')) ?></button>
                    <?php if ($isEdit): ?><a class="btn btn-outline-bwa btn-sm" target="_blank" rel="noopener" href="<?= e(route('admin.posts.preview', ['id' => $p['id']])) ?>"><i class="bi bi-eye me-1"></i><?= e(__('blog.preview')) ?></a><?php endif; ?>
                </div>
            </div></div>
            <div class="admin-card mb-3"><div class="card-body">
                <label class="form-label small fw-semibold" for="cover"><?= e(__('blog.a_cover')) ?></label>
                <?php if (!empty($p['cover_image'])): ?><img src="<?= e(upload_url((string) $p['cover_image'])) ?>" alt="" class="img-fluid rounded mb-2"><label class="form-check small mb-2"><input class="form-check-input" type="checkbox" name="remove_cover" value="1"><span class="form-check-label"><?= e(__('blog.remove_cover')) ?></span></label><?php endif; ?>
                <input class="form-control form-control-sm<?= invalid('cover') ?>" type="file" id="cover" name="cover" accept="image/jpeg,image/png,image/webp">
            </div></div>
            <div class="admin-card"><div class="card-body">
                <label class="form-label small fw-semibold" for="products"><?= e(__('blog.a_products')) ?></label>
                <select class="form-select form-select-sm" id="products" name="products[]" multiple size="10"><?php foreach ($products as $pr): ?><option value="<?= (int) $pr['id'] ?>" <?= in_array((int) $pr['id'], $sel, true) ? 'selected' : '' ?>><?= e($pr['title']) ?></option><?php endforeach; ?></select>
                <p class="form-text"><?= e(__('blog.a_products_help')) ?></p>
            </div></div>
        </div>
    </div>
</form>
<?php if ($isEdit): ?>
    <form method="post" action="<?= e(route('admin.posts.destroy', ['id' => $p['id']])) ?>" class="mt-3" data-confirm="<?= e(__('common.confirm_delete')) ?>"><?= csrf_field() ?><button class="btn btn-sm btn-link text-danger p-0" type="submit"><?= e(__('account.delete_now')) ?></button></form>
<?php endif; ?>
