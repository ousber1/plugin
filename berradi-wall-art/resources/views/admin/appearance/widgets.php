<?php
$this->layout('layouts/admin', ['title' => $title]);
use App\Services\Marketing\Widgets;

$icons = ['back_to_top' => 'bi-arrow-up-circle', 'sticky_cart' => 'bi-phone', 'whatsapp' => 'bi-whatsapp', 'social_float' => 'bi-instagram',
    'recently_viewed' => 'bi-clock-history', 'trust_payments' => 'bi-shield-check', 'free_shipping_bar' => 'bi-truck', 'share' => 'bi-share'];
?>
<?php if (errors() !== []): ?><div class="alert alert-danger"><?php foreach (errors() as $m): ?><div><?= e(is_array($m) ? (string) ($m[0] ?? '') : (string) $m) ?></div><?php endforeach; ?></div><?php endif; ?>
<form method="post" action="<?= e(route('admin.appearance.widgets.save')) ?>" novalidate>
    <?= csrf_field() ?>
    <p class="small text-muted-bwa"><?= e(__('appearance.widgets_help')) ?></p>
    <div class="row g-3 mb-4">
        <?php foreach (Widgets::TOGGLES as $k => $default): ?>
            <div class="col-md-6 col-xl-4">
                <div class="admin-card h-100 widget-card">
                    <div class="card-body d-flex gap-3">
                        <span class="widget-icon"><i class="bi <?= $icons[$k] ?>"></i></span>
                        <div class="flex-grow-1">
                            <label class="form-check form-switch d-flex justify-content-between align-items-start gap-2 ps-0 mb-1">
                                <strong class="small"><?= e(__('appearance.w_' . $k)) ?></strong>
                                <input class="form-check-input ms-0 flex-shrink-0" type="checkbox" role="switch" name="<?= $k ?>" value="1" <?= Widgets::on($k) ? 'checked' : '' ?>>
                            </label>
                            <p class="small text-muted-bwa mb-0"><?= e(__('appearance.w_' . $k . '_text')) ?></p>
                            <?php if ($k === 'whatsapp' && !$hasWhatsapp): ?><p class="small text-warning-emphasis mt-1 mb-0"><i class="bi bi-exclamation-triangle me-1"></i><?= e(__('appearance.w_whatsapp_missing')) ?></p><?php endif; ?>
                            <?php if ($k === 'social_float' && $socials === []): ?><p class="small text-warning-emphasis mt-1 mb-0"><i class="bi bi-exclamation-triangle me-1"></i><?= e(__('appearance.w_social_missing')) ?></p><?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
    <div class="admin-card mb-4">
        <div class="card-body">
            <h2 class="h6 mb-3"><i class="bi bi-whatsapp me-1"></i><?= e(__('appearance.whatsapp_button')) ?></h2>
            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label small" for="wa-side"><?= e(__('appearance.whatsapp_side')) ?></label>
                    <select class="form-select form-select-sm" id="wa-side" name="whatsapp_side">
                        <?php foreach (Widgets::WHATSAPP_SIDES as $s): ?><option value="<?= $s ?>" <?= Widgets::whatsappSide() === $s ? 'selected' : '' ?>><?= e(__('appearance.side_' . $s)) ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label small" for="wa-label"><?= e(__('appearance.whatsapp_label')) ?> (FR)</label>
                    <input class="form-control form-control-sm" id="wa-label" name="whatsapp_label" maxlength="40" value="<?= e((string) old('whatsapp_label', (string) setting('widget_whatsapp_label', ''))) ?>" placeholder="<?= e(__('appearance.whatsapp_label_ph')) ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label small" for="wa-label-ar"><?= e(__('appearance.whatsapp_label')) ?> (AR)</label>
                    <input class="form-control form-control-sm" id="wa-label-ar" name="whatsapp_label_ar" maxlength="40" dir="rtl" value="<?= e((string) old('whatsapp_label_ar', (string) setting('widget_whatsapp_label_ar', ''))) ?>">
                </div>
            </div>
        </div>
    </div>
    <div class="admin-card mb-4">
        <div class="card-body">
            <h2 class="h6 mb-1"><i class="bi bi-share me-1"></i><?= e(__('appearance.social_links')) ?></h2>
            <p class="small text-muted-bwa"><?= e(__('appearance.social_links_help')) ?></p>
            <div class="row g-3">
                <?php foreach (['youtube', 'pinterest'] as $n): ?>
                    <div class="col-md-6">
                        <label class="form-label small" for="so-<?= $n ?>"><i class="bi bi-<?= $n ?> me-1"></i><?= e(ucfirst($n)) ?></label>
                        <input class="form-control form-control-sm<?= invalid('social_' . $n) ?>" id="so-<?= $n ?>" name="social_<?= $n ?>" dir="ltr" placeholder="https://…" value="<?= e((string) old('social_' . $n, (string) setting('social_' . $n, ''))) ?>">
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
    <button class="btn btn-bwa" type="submit"><?= e(__('common.save')) ?></button>
</form>
