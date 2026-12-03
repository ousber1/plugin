<?php
$this->layout('layouts/admin', ['title' => __('promo.title')]);
use App\Services\Marketing\Promotions;
$dtl = fn ($d) => $d ? date('Y-m-d\TH:i', strtotime((string) $d)) : '';
$in = fn ($n, $v, $extra = '') => '<input class="form-control form-control-sm" name="' . $n . '" value="' . e((string) $v) . '" ' . $extra . '>';
?>
<p class="text-muted-bwa small"><?= e(__('promo.intro')) ?></p>
<?php if (errors() !== []): ?><div class="alert alert-danger"><?php foreach (errors() as $m): ?><div><?= e(is_array($m) ? (string) ($m[0] ?? '') : (string) $m) ?></div><?php endforeach; ?></div><?php endif; ?>
<?php foreach (array_merge($rows, [null]) as $p): $isNew = $p === null;
    $p ??= ['id' => 0, 'name' => '', 'promo_type' => 'percent', 'value' => '', 'buy_qty' => 2, 'get_qty' => 1, 'min_amount' => '', 'min_qty' => '', 'scope' => 'all', 'scope_id' => null, 'scope_family' => null, 'badge_text' => '', 'starts_at' => null, 'ends_at' => null, 'is_active' => 1];
    $now = time();
    $status = !(int) $p['is_active'] ? 'off' : ($p['starts_at'] && strtotime((string) $p['starts_at']) > $now ? 'scheduled' : ($p['ends_at'] && strtotime((string) $p['ends_at']) < $now ? 'ended' : 'live')); ?>
    <details class="admin-card option-row mb-2" id="promo-<?= (int) $p['id'] ?>" <?= $isNew && $rows === [] ? 'open' : '' ?>>
        <summary class="card-body d-flex flex-wrap align-items-center gap-3">
            <?php if ($isNew): ?><span class="fw-semibold text-gold"><i class="bi bi-plus-lg me-1"></i><?= e(__('promo.new')) ?></span>
            <?php else: ?>
                <strong><?= e($p['name']) ?></strong>
                <span class="small"><?= e(Promotions::describe($p)) ?></span>
                <span class="small text-muted-bwa"><?= e(__('promo.scope_' . $p['scope'])) ?><?= $p['scope'] === 'family' ? ' · ' . e(__('promo.family_' . $p['scope_family'])) : '' ?></span>
                <?php if ($p['ends_at']): ?><span class="small text-muted-bwa"><i class="bi bi-calendar-event me-1"></i><?= e(format_date((string) $p['ends_at'])) ?></span><?php endif; ?>
                <span class="ms-auto badge-status <?= $status === 'live' ? 'is-success' : 'is-muted' ?>"><?= e(__('promo.status_' . $status)) ?></span>
            <?php endif; ?>
        </summary>
        <form method="post" action="<?= e($isNew ? route('admin.marketing.promotions.store') : route('admin.marketing.promotions.update', ['id' => $p['id']])) ?>" class="card-body border-top promo-form" novalidate>
            <?= csrf_field() ?>
            <div class="row g-2">
                <div class="col-md-5"><label class="form-label small"><?= e(__('promo.name')) ?></label><?= $in('name', $p['name'], 'maxlength="150" required placeholder="' . e(__('promo.name_ph')) . '"') ?></div>
                <div class="col-md-4"><label class="form-label small"><?= e(__('promo.type')) ?></label>
                    <select class="form-select form-select-sm" name="promo_type" data-promo-type><?php foreach (Promotions::TYPES as $tp): ?><option value="<?= $tp ?>" <?= $p['promo_type'] === $tp ? 'selected' : '' ?>><?= e(__('promo.type_' . $tp)) ?></option><?php endforeach; ?></select></div>
                <div class="col-6 col-md-3" data-show-for="percent fixed"><label class="form-label small"><?= e(__('promo.value')) ?></label><?= $in('value', in_array($p['promo_type'], ['percent', 'fixed'], true) ? rtrim(rtrim((string) $p['value'], '0'), '.') : '', 'inputmode="decimal"') ?></div>
                <div class="col-3 col-md-2" data-show-for="buy_x_get_y"><label class="form-label small"><?= e(__('promo.buy_qty')) ?></label><?= $in('buy_qty', (string) $p['buy_qty'], 'type="number" min="1" max="100"') ?></div>
                <div class="col-3 col-md-2" data-show-for="buy_x_get_y"><label class="form-label small"><?= e(__('promo.get_qty')) ?></label><?= $in('get_qty', (string) $p['get_qty'], 'type="number" min="1" max="100"') ?></div>
                <div class="col-6 col-md-3"><label class="form-label small"><?= e(__('promo.min_amount')) ?></label><?= $in('min_amount', (string) $p['min_amount'], 'inputmode="decimal"') ?></div>
                <div class="col-6 col-md-3"><label class="form-label small"><?= e(__('promo.min_qty')) ?></label><?= $in('min_qty', (string) $p['min_qty'], 'type="number" min="1"') ?></div>
                <div class="col-md-3"><label class="form-label small"><?= e(__('promo.scope')) ?></label>
                    <select class="form-select form-select-sm" name="scope" data-promo-scope><?php foreach (Promotions::SCOPES as $sc): ?><option value="<?= $sc ?>" <?= $p['scope'] === $sc ? 'selected' : '' ?>><?= e(__('promo.scope_' . $sc)) ?></option><?php endforeach; ?></select></div>
                <div class="col-md-3" data-scope-for="category"><label class="form-label small"><?= e(__('admin.category')) ?></label><select class="form-select form-select-sm" name="scope_category"><option value=""></option><?php foreach ($categories as $k): ?><option value="<?= (int) $k['id'] ?>" <?= $p['scope'] === 'category' && (int) $p['scope_id'] === (int) $k['id'] ? 'selected' : '' ?>><?= e($k['name']) ?></option><?php endforeach; ?></select></div>
                <div class="col-md-3" data-scope-for="product"><label class="form-label small"><?= e(__('coupons.product')) ?></label><select class="form-select form-select-sm" name="scope_product"><option value=""></option><?php foreach ($products as $k): ?><option value="<?= (int) $k['id'] ?>" <?= $p['scope'] === 'product' && (int) $p['scope_id'] === (int) $k['id'] ? 'selected' : '' ?>><?= e($k['title']) ?></option><?php endforeach; ?></select></div>
                <div class="col-md-3" data-scope-for="family"><label class="form-label small"><?= e(__('promo.scope_family')) ?></label><select class="form-select form-select-sm" name="scope_family"><?php foreach (['wall', 'gift', 'laser'] as $f): ?><option value="<?= $f ?>" <?= $p['scope_family'] === $f ? 'selected' : '' ?>><?= e(__('promo.family_' . $f)) ?></option><?php endforeach; ?></select></div>
                <div class="col-md-3"><label class="form-label small"><?= e(__('promo.badge')) ?></label><?= $in('badge_text', (string) $p['badge_text'], 'maxlength="60" placeholder="' . e(__('promo.badge_ph')) . '"') ?></div>
                <div class="col-6 col-md-3"><label class="form-label small"><?= e(__('promo.starts')) ?></label><input class="form-control form-control-sm" type="datetime-local" name="starts_at" value="<?= e($dtl($p['starts_at'])) ?>"></div>
                <div class="col-6 col-md-3"><label class="form-label small"><?= e(__('promo.ends')) ?></label><input class="form-control form-control-sm" type="datetime-local" name="ends_at" value="<?= e($dtl($p['ends_at'])) ?>"></div>
            </div>
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-3">
                <label class="form-check form-switch mb-0"><input class="form-check-input" type="checkbox" role="switch" name="is_active" value="1" <?= (int) $p['is_active'] ? 'checked' : '' ?>><span class="form-check-label small"><?= e(__('promo.active')) ?></span></label>
                <button class="btn btn-sm btn-bwa" type="submit"><?= e($isNew ? __('common.create') : __('common.save')) ?></button>
            </div>
        </form>
        <?php if (!$isNew): ?><form method="post" action="<?= e(route('admin.marketing.promotions.destroy', ['id' => $p['id']])) ?>" class="px-3 pb-3" data-confirm="<?= e(__('common.confirm_delete')) ?>"><?= csrf_field() ?><button class="btn btn-sm btn-link text-danger p-0" type="submit"><?= e(__('account.delete_now')) ?></button></form><?php endif; ?>
    </details>
<?php endforeach; ?>
