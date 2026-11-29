<?php $this->layout('layouts/admin', ['title' => $title]); ?>
<?php
$isNew = empty($page['id']);
$kind = (string) $page['kind'];
$v = fn (string $k) => old($k, (string) ($page[$k] ?? ''));
$target = (string) old('target', (string) ($page['target'] ?? 'all'));
$targetIsProduct = str_starts_with($target, 'product');
?>
<form method="post" action="<?= e($isNew ? route('admin.pages.store') : route('admin.pages.update', ['id' => $page['id']])) ?>" novalidate>
    <?= csrf_field() ?>
    <input type="hidden" name="kind" value="<?= e($kind) ?>">
    <div class="row g-4">
        <div class="col-lg-8">
            <div class="admin-card mb-4">
                <div class="card-body">
                    <h2 class="h6 mb-3"><?= e(__('pb.general')) ?></h2>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label" for="pg-title"><?= e(__('pb.page_title')) ?> (FR)</label>
                            <input class="form-control<?= invalid('title') ?>" id="pg-title" name="title" value="<?= e($v('title')) ?>" maxlength="190" required>
                            <?php if (error('title')): ?><div class=\"invalid-feedback d-block\"><?= e(error('title')) ?></div><?php endif; ?>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="pg-title-ar"><?= e(__('pb.page_title')) ?> (AR)</label>
                            <input class="form-control" id="pg-title-ar" name="title_ar" value="<?= e($v('title_ar')) ?>" maxlength="190" dir="rtl">
                        </div>
                        <?php if ($kind === 'landing'): ?>
                            <div class="col-12">
                                <label class="form-label" for="pg-slug"><?= e(__('pb.slug')) ?></label>
                                <div class="input-group">
                                    <span class="input-group-text" dir="ltr"><?= e(rtrim(absolute_url('p'), '/')) ?>/</span>
                                    <input class="form-control<?= invalid('slug') ?>" id="pg-slug" name="slug" value="<?= e($v('slug')) ?>" maxlength="160" dir="ltr" placeholder="fete-des-meres">
                                </div>
                                <div class="form-text"><?= e(__('pb.slug_help')) ?></div>
                                <?php if (error('slug')): ?><div class=\"invalid-feedback d-block\"><?= e(error('slug')) ?></div><?php endif; ?>
                            </div>
                        <?php endif; ?>
                        <?php if ($kind === 'product'): ?>
                            <div class="col-md-6">
                                <label class="form-label" for="pg-target"><?= e(__('pb.target')) ?></label>
                                <select class="form-select<?= invalid('target') ?>" id="pg-target" name="target" data-target-select>
                                    <?php foreach ($targets as $k => $label): if (str_starts_with($k, 'product:')) continue; ?>
                                        <option value="<?= e($k) ?>" <?= $target === $k ? 'selected' : '' ?>><?= e($label) ?></option>
                                    <?php endforeach; ?>
                                    <option value="product" <?= $targetIsProduct ? 'selected' : '' ?>><?= e(__('pb.target_one_product')) ?></option>
                                </select>
                                <?php if (error('target')): ?><div class=\"invalid-feedback d-block\"><?= e(error('target')) ?></div><?php endif; ?>
                            </div>
                            <div class="col-md-6<?= $targetIsProduct ? '' : ' d-none' ?>" data-target-product>
                                <label class="form-label" for="pg-product-search"><?= e(__('pb.target_one_product')) ?></label>
                                <input type="hidden" name="target_product" value="<?= e((string) ($targetProduct['id'] ?? old('target_product', ''))) ?>" data-product-id>
                                <input class="form-control" id="pg-product-search" type="search" autocomplete="off" placeholder="<?= e(__('pb.search_product')) ?>" value="<?= e((string) ($targetProduct['title'] ?? '')) ?>" data-product-lookup="<?= e(route('admin.pages.lookup')) ?>">
                                <div class="list-group mt-1 small" data-product-results></div>
                            </div>
                            <div class="col-12"><p class="form-text mb-0"><?= e(__('pb.help_product_templates')) ?></p></div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <?php if ($kind !== 'product'): ?>
                <div class="admin-card mb-4">
                    <div class="card-body">
                        <h2 class="h6 mb-3"><i class="bi bi-search me-1"></i><?= e(__('pb.seo')) ?></h2>
                        <div class="row g-3">
                            <?php foreach (['' => 'FR', '_ar' => 'AR'] as $sfx => $lang): ?>
                                <div class="col-md-6">
                                    <label class="form-label small"><?= e(__('pb.seo_title')) ?> (<?= $lang ?>)</label>
                                    <input class="form-control form-control-sm" name="seo_title<?= $sfx ?>" value="<?= e($v('seo_title' . $sfx)) ?>" maxlength="190"<?= $sfx ? ' dir="rtl"' : '' ?>>
                                    <label class="form-label small mt-2"><?= e(__('pb.seo_description')) ?> (<?= $lang ?>)</label>
                                    <textarea class="form-control form-control-sm" name="seo_description<?= $sfx ?>" rows="3" maxlength="320"<?= $sfx ? ' dir="rtl"' : '' ?>><?= e($v('seo_description' . $sfx)) ?></textarea>
                                </div>
                            <?php endforeach; ?>
                            <?php if ($kind === 'landing'): ?>
                                <div class="col-12">
                                    <label class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" name="noindex" value="1" <?= (int) old('noindex', (string) ($page['noindex'] ?? 0)) ? 'checked' : '' ?>><span class="form-check-label"><?= e(__('pb.noindex')) ?></span></label>
                                    <label class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" name="show_in_footer" value="1" <?= (int) old('show_in_footer', (string) ($page['show_in_footer'] ?? 0)) ? 'checked' : '' ?>><span class="form-check-label"><?= e(__('pb.show_in_footer')) ?></span></label>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        </div>
        <div class="col-lg-4">
            <?php if ($isNew && $kind === 'landing'): ?>
                <div class="admin-card mb-4">
                    <div class="card-body">
                        <h2 class="h6 mb-3"><?= e(__('pb.starter')) ?></h2>
                        <?php foreach ($starters as $i => $st): ?>
                            <label class="pb-starter">
                                <input type="radio" name="starter" value="<?= e($st) ?>" <?= old('starter', 'blank') === $st ? 'checked' : '' ?>>
                                <span><strong><?= e(__('pb.starter_' . $st)) ?></strong><small><?= e(__('pb.starter_' . $st . '_text')) ?></small></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>
            <div class="admin-card">
                <div class="card-body d-grid gap-2">
                    <button class="btn btn-bwa" type="submit"><?= e($isNew ? __('pb.create_and_edit') : __('common.save')) ?></button>
                    <?php if (!$isNew): ?><a class="btn btn-outline-bwa" href="<?= e(route('admin.pages.edit', ['id' => $page['id']])) ?>"><i class="bi bi-brush me-1"></i><?= e(__('pb.open_editor')) ?></a><?php endif; ?>
                    <a class="btn btn-link" href="<?= e(route('admin.pages.index')) ?>"><?= e(__('pb.back_to_pages')) ?></a>
                </div>
            </div>
        </div>
    </div>
</form>
