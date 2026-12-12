<?php
$this->layout('layouts/admin', ['title' => $title]);
use App\Services\Marketing\Popups;

$dtl = fn ($d) => $d ? date('Y-m-d\TH:i', strtotime((string) $d)) : '';
$sel = function (string $name, array $opts, string $value, string $prefix) {
    $h = '<select class="form-select form-select-sm" name="' . $name . '">';
    foreach ($opts as $o) {
        $h .= '<option value="' . e($o) . '"' . ($value === $o ? ' selected' : '') . '>' . e(__('appearance.' . $prefix . $o)) . '</option>';
    }
    return $h . '</select>';
};
$blank = ['id' => 0, 'name' => '', 'is_active' => 0, 'kind' => 'promo', 'layout' => 'modal', 'title' => '', 'title_ar' => '', 'body' => '', 'body_ar' => '',
    'image' => null, 'button_text' => '', 'button_text_ar' => '', 'button_url' => '', 'coupon_id' => null, 'trigger_type' => 'delay', 'trigger_value' => 5,
    'pages' => 'all', 'page_path' => '', 'device' => 'all', 'frequency' => 'days', 'frequency_days' => 7, 'starts_at' => null, 'ends_at' => null,
    'priority' => 0, 'views' => 0, 'clicks' => 0, 'closes' => 0, 'coupon_code' => null];
?>
<?php if (errors() !== []): ?><div class="alert alert-danger"><?php foreach (errors() as $m): ?><div><?= e(is_array($m) ? (string) ($m[0] ?? '') : (string) $m) ?></div><?php endforeach; ?></div><?php endif; ?>
<p class="small text-muted-bwa"><?= e(__('appearance.popups_help')) ?></p>
<?php foreach (array_merge($rows, [null]) as $p): $isNew = $p === null; $p ??= $blank;
    $ctr = (int) $p['views'] > 0 ? round((int) $p['clicks'] / (int) $p['views'] * 100, 1) : 0;
    $now = time();
    $scheduled = ($p['starts_at'] && strtotime((string) $p['starts_at']) > $now) || ($p['ends_at'] && strtotime((string) $p['ends_at']) < $now); ?>
    <details class="admin-card option-row mb-2" id="popup-<?= (int) $p['id'] ?>"<?= $isNew && $rows === [] ? ' open' : '' ?>>
        <summary class="card-body d-flex flex-wrap align-items-center gap-3">
            <?php if ($isNew): ?><span class="fw-semibold text-gold"><i class="bi bi-plus-lg me-1"></i><?= e(__('appearance.popup_new')) ?></span>
            <?php else: ?>
                <span class="fw-semibold"><?= e($p['name']) ?></span>
                <span class="small text-muted-bwa"><?= e(__('appearance.kind_' . $p['kind'])) ?> · <?= e(__('appearance.layout_' . $p['layout'])) ?> · <?= e(__('appearance.trigger_' . $p['trigger_type'])) ?></span>
                <span class="small popup-stats" title="<?= e(__('appearance.stats_help')) ?>"><i class="bi bi-eye"></i> <?= (int) $p['views'] ?> · <i class="bi bi-hand-index"></i> <?= (int) $p['clicks'] ?> · <strong><?= e(number_format($ctr, 1, ',', '')) ?> %</strong> · <i class="bi bi-x-circle"></i> <?= (int) $p['closes'] ?></span>
                <span class="ms-auto badge-status <?= (int) $p['is_active'] && !$scheduled ? 'is-success' : 'is-muted' ?>"><?= e(!(int) $p['is_active'] ? __('admin.inactive') : ($scheduled ? __('appearance.scheduled') : __('admin.active'))) ?></span>
            <?php endif; ?>
        </summary>
        <form method="post" enctype="multipart/form-data" action="<?= e($isNew ? route('admin.appearance.popups.store') : route('admin.appearance.popups.update', ['id' => $p['id']])) ?>" class="card-body border-top" novalidate>
            <?= csrf_field() ?>
            <div class="row g-3">
                <div class="col-md-4"><label class="form-label small"><?= e(__('appearance.popup_name')) ?></label><input class="form-control form-control-sm" name="name" maxlength="120" required value="<?= e((string) $p['name']) ?>" placeholder="<?= e(__('appearance.popup_name_ph')) ?>"></div>
                <div class="col-6 col-md-4"><label class="form-label small"><?= e(__('appearance.popup_kind')) ?></label><?= $sel('kind', Popups::KINDS, (string) $p['kind'], 'kind_') ?></div>
                <div class="col-6 col-md-4"><label class="form-label small"><?= e(__('appearance.popup_layout')) ?></label><?= $sel('layout', Popups::LAYOUTS, (string) $p['layout'], 'layout_') ?></div>
                <div class="col-md-6"><label class="form-label small"><?= e(__('appearance.popup_title')) ?> (FR)</label><input class="form-control form-control-sm" name="title" maxlength="160" value="<?= e((string) $p['title']) ?>"></div>
                <div class="col-md-6"><label class="form-label small"><?= e(__('appearance.popup_title')) ?> (AR)</label><input class="form-control form-control-sm" name="title_ar" maxlength="160" dir="rtl" value="<?= e((string) $p['title_ar']) ?>"></div>
                <div class="col-md-6"><label class="form-label small"><?= e(__('appearance.popup_body')) ?> (FR)</label><textarea class="form-control form-control-sm" name="body" rows="2" maxlength="600"><?= e((string) $p['body']) ?></textarea></div>
                <div class="col-md-6"><label class="form-label small"><?= e(__('appearance.popup_body')) ?> (AR)</label><textarea class="form-control form-control-sm" name="body_ar" rows="2" maxlength="600" dir="rtl"><?= e((string) $p['body_ar']) ?></textarea></div>
                <div class="col-6 col-md-3"><label class="form-label small"><?= e(__('appearance.popup_button')) ?> (FR)</label><input class="form-control form-control-sm" name="button_text" maxlength="60" value="<?= e((string) $p['button_text']) ?>"></div>
                <div class="col-6 col-md-3"><label class="form-label small"><?= e(__('appearance.popup_button')) ?> (AR)</label><input class="form-control form-control-sm" name="button_text_ar" maxlength="60" dir="rtl" value="<?= e((string) $p['button_text_ar']) ?>"></div>
                <div class="col-md-3"><label class="form-label small"><?= e(__('appearance.popup_url')) ?></label><input class="form-control form-control-sm" name="button_url" maxlength="500" dir="ltr" placeholder="/offers" value="<?= e((string) $p['button_url']) ?>"></div>
                <div class="col-md-3"><label class="form-label small"><?= e(__('appearance.popup_coupon')) ?></label>
                    <select class="form-select form-select-sm" name="coupon_id"><option value=""><?= e(__('appearance.none')) ?></option><?php foreach ($coupons as $c): ?><option value="<?= (int) $c['id'] ?>" <?= (int) $p['coupon_id'] === (int) $c['id'] ? 'selected' : '' ?>><?= e($c['code'] . ((int) $c['is_active'] ? '' : ' (' . __('admin.inactive') . ')')) ?></option><?php endforeach; ?></select>
                </div>
                <div class="col-md-6">
                    <label class="form-label small"><?= e(__('appearance.popup_image')) ?></label>
                    <input class="form-control form-control-sm" type="file" name="image" accept="image/jpeg,image/png,image/webp">
                    <?php if (!empty($p['image'])): ?><div class="d-flex align-items-center gap-2 mt-2"><img src="<?= e(upload_url((string) $p['image'])) ?>" alt="" class="popup-thumb"><label class="form-check small mb-0"><input class="form-check-input" type="checkbox" name="remove_image" value="1"> <?= e(__('appearance.remove_image')) ?></label></div><?php endif; ?>
                </div>
                <div class="col-6 col-md-3"><label class="form-label small"><?= e(__('appearance.popup_trigger')) ?></label><?= $sel('trigger_type', Popups::TRIGGERS, (string) $p['trigger_type'], 'trigger_') ?></div>
                <div class="col-6 col-md-3"><label class="form-label small"><?= e(__('appearance.popup_trigger_value')) ?></label><input class="form-control form-control-sm" type="number" min="0" max="600" name="trigger_value" value="<?= (int) $p['trigger_value'] ?>"><div class="form-text"><?= e(__('appearance.popup_trigger_value_help')) ?></div></div>
                <div class="col-6 col-md-3"><label class="form-label small"><?= e(__('appearance.popup_pages')) ?></label><?= $sel('pages', Popups::PAGES, (string) $p['pages'], 'pages_') ?></div>
                <div class="col-6 col-md-3"><label class="form-label small"><?= e(__('appearance.popup_path')) ?></label><input class="form-control form-control-sm" name="page_path" maxlength="190" dir="ltr" placeholder="/p/fete-des-meres" value="<?= e((string) $p['page_path']) ?>"></div>
                <div class="col-6 col-md-3"><label class="form-label small"><?= e(__('appearance.popup_device')) ?></label><?= $sel('device', Popups::DEVICES, (string) $p['device'], 'device_') ?></div>
                <div class="col-6 col-md-3"><label class="form-label small"><?= e(__('appearance.popup_frequency')) ?></label><?= $sel('frequency', Popups::FREQUENCIES, (string) $p['frequency'], 'freq_') ?></div>
                <div class="col-6 col-md-2"><label class="form-label small"><?= e(__('appearance.popup_days')) ?></label><input class="form-control form-control-sm" type="number" min="1" max="365" name="frequency_days" value="<?= (int) $p['frequency_days'] ?>"></div>
                <div class="col-6 col-md-2"><label class="form-label small"><?= e(__('appearance.popup_priority')) ?></label><input class="form-control form-control-sm" type="number" min="-100" max="100" name="priority" value="<?= (int) $p['priority'] ?>"></div>
                <div class="col-6 col-md-3"><label class="form-label small"><?= e(__('admin.starts_at')) ?></label><input class="form-control form-control-sm" type="datetime-local" name="starts_at" value="<?= e($dtl($p['starts_at'])) ?>"></div>
                <div class="col-6 col-md-3"><label class="form-label small"><?= e(__('admin.ends_at')) ?></label><input class="form-control form-control-sm" type="datetime-local" name="ends_at" value="<?= e($dtl($p['ends_at'])) ?>"></div>
            </div>
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-3">
                <label class="form-check form-switch mb-0"><input class="form-check-input" type="checkbox" role="switch" name="is_active" value="1" <?= (int) $p['is_active'] ? 'checked' : '' ?>><span class="form-check-label small"><?= e(__('appearance.popup_active')) ?></span></label>
                <button class="btn btn-sm btn-bwa" type="submit"><?= e($isNew ? __('common.create') : __('common.save')) ?></button>
            </div>
        </form>
        <?php if (!$isNew): ?>
            <div class="px-3 pb-3 d-flex gap-3">
                <form method="post" action="<?= e(route('admin.appearance.popups.reset', ['id' => $p['id']])) ?>" data-confirm="<?= e(__('appearance.confirm_reset')) ?>"><?= csrf_field() ?><button class="btn btn-sm btn-link p-0" type="submit"><?= e(__('appearance.reset_stats')) ?></button></form>
                <form method="post" action="<?= e(route('admin.appearance.popups.destroy', ['id' => $p['id']])) ?>" data-confirm="<?= e(__('common.confirm_delete')) ?>"><?= csrf_field() ?><button class="btn btn-sm btn-link text-danger p-0" type="submit"><?= e(__('appearance.delete')) ?></button></form>
            </div>
        <?php endif; ?>
    </details>
<?php endforeach; ?>
