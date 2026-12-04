<?php
$this->layout('layouts/admin', ['title' => __('packs.title')]);
$dtl = fn ($d) => $d ? date('Y-m-d\TH:i', strtotime((string) $d)) : '';
$in = fn ($n, $v, $extra = '') => '<input class="form-control form-control-sm" name="' . $n . '" value="' . e((string) $v) . '" ' . $extra . '>';
?>
<p class="text-muted-bwa small"><?= e(__('packs.intro')) ?></p>
<?php if (errors() !== []): ?><div class="alert alert-danger"><?php foreach (errors() as $m): ?><div><?= e(is_array($m) ? (string) ($m[0] ?? '') : (string) $m) ?></div><?php endforeach; ?></div><?php endif; ?>

<h2 class="h6 text-uppercase ls-1 mt-4 mb-2"><?= e(__('packs.packs')) ?></h2>
<?php foreach (array_merge($packs, [null]) as $b): $isNew = $b === null;
    $b ??= ['id' => 0, 'name' => '', 'description' => '', 'discount_percent' => '10', 'starts_at' => null, 'ends_at' => null, 'is_active' => 1, 'items' => [], 'ar' => [], 'uses' => 0];
    $rows = $b['items'];
    while (count($rows) < \App\Services\Marketing\Bundles::MAX_ITEMS) {
        $rows[] = null;
    }
    $now = time();
    $status = !(int) $b['is_active'] ? 'off' : ($b['starts_at'] && strtotime((string) $b['starts_at']) > $now ? 'scheduled' : ($b['ends_at'] && strtotime((string) $b['ends_at']) < $now ? 'ended' : 'live')); ?>
    <details class="admin-card option-row mb-2" id="pack-<?= (int) $b['id'] ?>" <?= $isNew && $packs === [] ? 'open' : '' ?>>
        <summary class="card-body d-flex flex-wrap align-items-center gap-3">
            <?php if ($isNew): ?><span class="fw-semibold text-gold"><i class="bi bi-plus-lg me-1"></i><?= e(__('packs.new')) ?></span>
            <?php else: ?>
                <strong><?= e($b['name']) ?></strong>
                <span class="small">−<?= e(rtrim(rtrim((string) $b['discount_percent'], '0'), '.')) ?> % · <?= e(__('packs.n_products', ['n' => count($b['items'])])) ?></span>
                <span class="small text-muted-bwa"><?= e(__('packs.uses', ['n' => $b['uses']])) ?></span>
                <span class="ms-auto badge-status <?= $status === 'live' ? 'is-success' : 'is-muted' ?>"><?= e(__('promo.status_' . $status)) ?></span>
            <?php endif; ?>
        </summary>
        <form method="post" action="<?= e($isNew ? route('admin.packs.store') : route('admin.packs.update', ['id' => $b['id']])) ?>" class="card-body border-top" novalidate>
            <?= csrf_field() ?>
            <div class="row g-2">
                <div class="col-md-4"><label class="form-label small"><?= e(__('packs.name')) ?></label><?= $in('name', $b['name'], 'maxlength="150" required placeholder="' . e(__('packs.name_ph')) . '"') ?></div>
                <div class="col-md-4"><label class="form-label small"><?= e(__('packs.name')) ?> (AR)</label><?= $in('name_ar', $b['ar']['name'] ?? '', 'maxlength="150" dir="rtl"') ?></div>
                <div class="col-6 col-md-2"><label class="form-label small"><?= e(__('packs.discount')) ?></label><?= $in('discount_percent', rtrim(rtrim((string) $b['discount_percent'], '0'), '.'), 'inputmode="decimal" required') ?></div>
                <div class="col-md-6"><label class="form-label small"><?= e(__('packs.description')) ?></label><?= $in('description', (string) $b['description'], 'maxlength="500"') ?></div>
                <div class="col-md-6"><label class="form-label small"><?= e(__('packs.description')) ?> (AR)</label><?= $in('description_ar', $b['ar']['description'] ?? '', 'maxlength="500" dir="rtl"') ?></div>
            </div>
            <p class="small fw-semibold mt-3 mb-1"><?= e(__('packs.items')) ?></p>
            <p class="small text-muted-bwa mb-2"><?= e(__('packs.items_help')) ?></p>
            <?php foreach ($rows as $i => $it): $val = $it === null ? '' : $it['product_id'] . ($it['product_variant_id'] !== null ? ':' . $it['product_variant_id'] : ''); ?>
                <div class="row g-2 mb-1">
                    <div class="col-9 col-md-7">
                        <select class="form-select form-select-sm" name="item[<?= $i ?>]" aria-label="<?= e(__('packs.items') . ' ' . ($i + 1)) ?>">
                            <option value=""><?= e(__('packs.choose_product')) ?></option>
                            <?php foreach ($choices as $c): ?><option value="<?= e($c['value']) ?>" <?= $c['value'] === $val ? 'selected' : '' ?>><?= e($c['label']) ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-3 col-md-2"><input class="form-control form-control-sm" type="number" min="1" max="20" name="qty[<?= $i ?>]" value="<?= (int) ($it['quantity'] ?? 1) ?>" aria-label="<?= e(__('product.quantity')) ?>"></div>
                </div>
            <?php endforeach; ?>
            <div class="row g-2 mt-2">
                <div class="col-6 col-md-3"><label class="form-label small"><?= e(__('promo.starts')) ?></label><input class="form-control form-control-sm" type="datetime-local" name="starts_at" value="<?= e($dtl($b['starts_at'])) ?>"></div>
                <div class="col-6 col-md-3"><label class="form-label small"><?= e(__('promo.ends')) ?></label><input class="form-control form-control-sm" type="datetime-local" name="ends_at" value="<?= e($dtl($b['ends_at'])) ?>"></div>
            </div>
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-3">
                <label class="form-check form-switch mb-0"><input class="form-check-input" type="checkbox" role="switch" name="is_active" value="1" <?= (int) $b['is_active'] ? 'checked' : '' ?>><span class="form-check-label small"><?= e(__('promo.active')) ?></span></label>
                <button class="btn btn-sm btn-bwa" type="submit"><?= e($isNew ? __('common.create') : __('common.save')) ?></button>
            </div>
        </form>
        <?php if (!$isNew): ?><form method="post" action="<?= e(route('admin.packs.destroy', ['id' => $b['id']])) ?>" class="px-3 pb-3" data-confirm="<?= e(__('common.confirm_delete')) ?>"><?= csrf_field() ?><button class="btn btn-sm btn-link text-danger p-0" type="submit"><?= e(__('account.delete_now')) ?></button></form><?php endif; ?>
    </details>
<?php endforeach; ?>

<form method="post" action="<?= e(route('admin.packs.settings')) ?>" class="admin-card mt-4" id="upsell">
    <?= csrf_field() ?>
    <div class="card-body">
        <h2 class="h6 text-uppercase ls-1 mb-1"><?= e(__('packs.upsell_title')) ?></h2>
        <p class="small text-muted-bwa"><?= e(__('packs.upsell_help')) ?></p>
        <div class="row g-2">
            <?php for ($i = 0; $i < 6; $i++): ?>
                <div class="col-md-4">
                    <select class="form-select form-select-sm" name="addons[]" aria-label="<?= e(__('packs.addon') . ' ' . ($i + 1)) ?>">
                        <option value=""><?= e(__('packs.choose_product')) ?></option>
                        <?php foreach ($products as $p): ?><option value="<?= (int) $p['id'] ?>" <?= ($addons[$i] ?? 0) === (int) $p['id'] ? 'selected' : '' ?>><?= e($p['title']) ?></option><?php endforeach; ?>
                    </select>
                </div>
            <?php endfor; ?>
        </div>
        <label class="form-check form-switch mt-3"><input class="form-check-input" type="checkbox" role="switch" name="upsell_product_enabled" value="1" <?= (bool) setting('upsell_product_enabled', true) ? 'checked' : '' ?>><span class="form-check-label small"><?= e(__('packs.product_block')) ?></span></label>
        <button class="btn btn-sm btn-bwa mt-2" type="submit"><?= e(__('common.save')) ?></button>
    </div>
</form>
