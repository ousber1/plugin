<?php $this->layout('layouts/admin', ['title' => $title]); ?>
<?php
$groups = ['home' => [], 'product' => [], 'landing' => []];
foreach ($pages as $p) {
    $groups[$p['kind']][] = $p;
}
$icons = ['home' => 'bi-house', 'product' => 'bi-bag', 'landing' => 'bi-window'];
?>
<div class="admin-card mb-4">
    <div class="card-body d-flex flex-wrap align-items-center gap-3">
        <div class="pb-intro-icon"><i class="bi bi-layout-text-window-reverse"></i></div>
        <div class="flex-grow-1" style="min-width:240px">
            <h2 class="h6 mb-1"><?= e(__('pb.intro_title')) ?></h2>
            <p class="small text-muted-bwa mb-0"><?= e(__('pb.intro_text')) ?></p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <?php if (!$hasHome): ?><a class="btn btn-bwa btn-sm" href="<?= e(route('admin.pages.create') . '?kind=home') ?>"><i class="bi bi-house me-1"></i><?= e(__('pb.new_home')) ?></a><?php endif; ?>
            <a class="btn btn-outline-bwa btn-sm" href="<?= e(route('admin.pages.create') . '?kind=product') ?>"><i class="bi bi-bag me-1"></i><?= e(__('pb.new_product')) ?></a>
            <a class="btn btn-bwa btn-sm" href="<?= e(route('admin.pages.create') . '?kind=landing') ?>"><i class="bi bi-plus-lg me-1"></i><?= e(__('pb.new_landing')) ?></a>
        </div>
    </div>
</div>

<?php foreach ($groups as $kind => $list): ?>
    <h2 class="h6 text-uppercase text-muted-bwa mt-4 mb-2"><i class="bi <?= $icons[$kind] ?> me-1"></i><?= e(__('pb.kind_' . $kind)) ?></h2>
    <?php if ($list === []): ?>
        <p class="small text-muted-bwa"><?= e(__('pb.none_' . $kind)) ?></p>
    <?php endif; ?>
    <div class="row g-3">
        <?php foreach ($list as $p): ?>
            <div class="col-md-6 col-xl-4">
                <div class="admin-card h-100 pb-page-card" data-page-id="<?= (int) $p['id'] ?>">
                    <div class="card-body d-flex flex-column gap-2">
                        <div class="d-flex align-items-start gap-2">
                            <div class="flex-grow-1">
                                <h3 class="h6 mb-1"><?= e($p['title']) ?></h3>
                                <div class="small text-muted-bwa">
                                    <?php if ($kind === 'landing'): ?><code>/p/<?= e((string) $p['slug']) ?></code><?php endif; ?>
                                    <?php if ($kind === 'product'): ?><?= e($targets[$p['target']] ?? __('pb.target_none')) ?><?php endif; ?>
                                    <?php if ($kind === 'home'): ?><?= e(__('pb.home_hint')) ?><?php endif; ?>
                                </div>
                            </div>
                            <span class="badge-status text-nowrap <?= (int) $p['is_published'] ? 'is-success' : 'is-muted' ?>"><?= e((int) $p['is_published'] ? __('pb.status_live') : __('pb.status_draft')) ?></span>
                        </div>
                        <div class="small text-muted-bwa">
                            <?= $p['published_at'] ? e(__('pb.published_on', ['date' => format_date((string) $p['published_at'], true)])) : e(__('pb.never_published')) ?>
                            · <?= e(__('pb.n_revisions', ['n' => (int) $p['revisions']])) ?>
                            <?php if (!empty($p['updated_by_name'])): ?> · <?= e($p['updated_by_name']) ?><?php endif; ?>
                        </div>
                        <?php if ((int) $p['is_published'] && $p['layout_draft'] !== $p['layout_published']): ?>
                            <div class="small text-warning-emphasis"><i class="bi bi-pencil-square me-1"></i><?= e(__('pb.unpublished_changes')) ?></div>
                        <?php endif; ?>
                        <div class="d-flex flex-wrap gap-2 mt-auto pt-2">
                            <a class="btn btn-bwa btn-sm" href="<?= e(route('admin.pages.edit', ['id' => $p['id']])) ?>"><i class="bi bi-brush me-1"></i><?= e(__('pb.open_editor')) ?></a>
                            <a class="btn btn-outline-bwa btn-sm" href="<?= e(route('admin.pages.settings', ['id' => $p['id']])) ?>" title="<?= e(__('pb.settings')) ?>"><i class="bi bi-gear"></i><span class="visually-hidden"><?= e(__('pb.settings')) ?></span></a>
                            <a class="btn btn-outline-bwa btn-sm" href="<?= e(route('admin.pages.preview', ['id' => $p['id']])) ?>" target="_blank" rel="noopener" title="<?= e(__('pb.preview')) ?>"><i class="bi bi-eye"></i><span class="visually-hidden"><?= e(__('pb.preview')) ?></span></a>
                            <?php if ((int) $p['is_published'] && $kind === 'landing'): ?><a class="btn btn-outline-bwa btn-sm" href="<?= e(url('p/' . $p['slug'])) ?>" target="_blank" rel="noopener" title="<?= e(__('pb.view_live')) ?>"><i class="bi bi-box-arrow-up-right"></i><span class="visually-hidden"><?= e(__('pb.view_live')) ?></span></a><?php endif; ?>
                            <div class="dropdown ms-auto">
                                <button class="btn btn-link btn-sm text-dark" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="<?= e(__('pb.more')) ?>"><i class="bi bi-three-dots"></i></button>
                                <ul class="dropdown-menu dropdown-menu-end">
                                    <li><form method="post" action="<?= e(route('admin.pages.duplicate', ['id' => $p['id']])) ?>"><?= csrf_field() ?><button class="dropdown-item" type="submit"><i class="bi bi-copy me-2"></i><?= e(__('pb.duplicate')) ?></button></form></li>
                                    <?php if ((int) $p['is_published']): ?>
                                        <li><form method="post" action="<?= e(route('admin.pages.unpublish', ['id' => $p['id']])) ?>" data-confirm="<?= e(__('pb.confirm_unpublish_' . $kind)) ?>"><?= csrf_field() ?><button class="dropdown-item" type="submit"><i class="bi bi-eye-slash me-2"></i><?= e(__('pb.unpublish')) ?></button></form></li>
                                    <?php endif; ?>
                                    <li><hr class="dropdown-divider"></li>
                                    <li><form method="post" action="<?= e(route('admin.pages.destroy', ['id' => $p['id']])) ?>" data-confirm="<?= e(__('pb.confirm_delete')) ?>"><?= csrf_field() ?><button class="dropdown-item text-danger" type="submit"><i class="bi bi-trash me-2"></i><?= e(__('pb.delete')) ?></button></form></li>
                                </ul>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
<?php endforeach; ?>
<p class="small text-muted-bwa mt-4"><i class="bi bi-info-circle me-1"></i><?= e(__('pb.help_product_templates')) ?></p>
