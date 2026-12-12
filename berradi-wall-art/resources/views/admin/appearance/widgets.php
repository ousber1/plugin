<?php
$this->layout('layouts/admin', ['title' => $title]);
use App\Services\Marketing\Widgets;

$icons = ['back_to_top' => 'bi-arrow-up-circle', 'sticky_cart' => 'bi-phone', 'whatsapp' => 'bi-whatsapp', 'social_float' => 'bi-instagram',
    'recently_viewed' => 'bi-clock-history', 'trust_payments' => 'bi-shield-check', 'free_shipping_bar' => 'bi-truck', 'share' => 'bi-share',
    'countdown' => 'bi-hourglass-split', 'recent_sales' => 'bi-bag-check', 'coupon_tab' => 'bi-ticket-perforated', 'store_hours' => 'bi-clock',
    'call_button' => 'bi-telephone', 'cart_reminder' => 'bi-window-stack', 'reading_progress' => 'bi-bar-chart-steps',
    'admin_bar' => 'bi-window-dock', 'accessibility' => 'bi-universal-access-circle', 'newsletter_bar' => 'bi-envelope-heart',
    'smart_header' => 'bi-arrows-collapse-vertical', 'image_protect' => 'bi-shield-lock',
    'mobile_bar' => 'bi-phone-landscape', 'scroll_reveal' => 'bi-magic', 'floating_cart' => 'bi-basket2', 'seasonal' => 'bi-snow',
    'language_suggest' => 'bi-translate', 'page_progress' => 'bi-hr', 'whatsapp_greeting' => 'bi-chat-heart', 'category_chips' => 'bi-tags', 'help_button' => 'bi-life-preserver'];
$dt = (string) old('countdown_end', str_replace(' ', 'T', (string) setting('widget_countdown_end', '')));
$days = \App\Services\Marketing\Widgets::openDays();
$oldDays = old('hours_days');
if (is_array($oldDays)) {
    $days = array_map('intval', $oldDays);
}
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
                            <?php if ($k === 'call_button' && !$hasPhone): ?><p class="small text-warning-emphasis mt-1 mb-0"><i class="bi bi-exclamation-triangle me-1"></i><?= e(__('appearance.w_phone_missing')) ?></p><?php endif; ?>
                            <?php if ($k === 'coupon_tab' && Widgets::on('coupon_tab') && !$couponLive): ?><p class="small text-warning-emphasis mt-1 mb-0"><i class="bi bi-exclamation-triangle me-1"></i><?= e(__('appearance.w_coupon_not_live')) ?></p><?php endif; ?>
                            <?php if ($k === 'recent_sales'): ?><p class="small text-muted-bwa mt-1 mb-0"><i class="bi bi-info-circle me-1"></i><?= e(__('appearance.w_recent_sales_count', ['n' => $salesCount])) ?> <a href="<?= e(route('admin.social_proof')) ?>"><?= e(__('appearance.w_recent_sales_link')) ?></a></p><?php endif; ?>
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
    <h2 class="h5 mt-2 mb-3"><?= e(__('appearance.widget_settings')) ?></h2>
    <div class="row g-3 mb-4">
        <div class="col-lg-6">
            <div class="admin-card h-100" id="w-countdown"><div class="card-body">
                <h3 class="h6 mb-1"><i class="bi bi-hourglass-split me-1"></i><?= e(__('appearance.w_countdown')) ?></h3>
                <p class="small text-muted-bwa"><?= e(__('appearance.countdown_help')) ?></p>
                <div class="row g-2">
                    <div class="col-md-6"><label class="form-label small" for="cd-text"><?= e(__('appearance.countdown_text')) ?> (FR)</label>
                        <input class="form-control form-control-sm<?= invalid('countdown_text') ?>" id="cd-text" name="countdown_text" maxlength="120" value="<?= e((string) old('countdown_text', (string) setting('widget_countdown_text', ''))) ?>" placeholder="<?= e(__('appearance.countdown_text_ph')) ?>"></div>
                    <div class="col-md-6"><label class="form-label small" for="cd-text-ar"><?= e(__('appearance.countdown_text')) ?> (AR)</label>
                        <input class="form-control form-control-sm" id="cd-text-ar" name="countdown_text_ar" maxlength="120" dir="rtl" value="<?= e((string) old('countdown_text_ar', (string) setting('widget_countdown_text_ar', ''))) ?>"></div>
                    <div class="col-md-6"><label class="form-label small" for="cd-end"><?= e(__('appearance.countdown_end')) ?></label>
                        <input class="form-control form-control-sm<?= invalid('countdown_end') ?>" type="datetime-local" id="cd-end" name="countdown_end" value="<?= e($dt) ?>"></div>
                    <div class="col-md-6"><label class="form-label small" for="cd-link"><?= e(__('appearance.countdown_link')) ?></label>
                        <input class="form-control form-control-sm<?= invalid('countdown_link') ?>" id="cd-link" name="countdown_link" maxlength="255" dir="ltr" placeholder="/shop" value="<?= e((string) old('countdown_link', (string) setting('widget_countdown_link', ''))) ?>"></div>
                </div>
            </div></div>
        </div>
        <div class="col-lg-6">
            <div class="admin-card h-100" id="w-coupon"><div class="card-body">
                <h3 class="h6 mb-1"><i class="bi bi-ticket-perforated me-1"></i><?= e(__('appearance.w_coupon_tab')) ?></h3>
                <p class="small text-muted-bwa"><?= e(__('appearance.coupon_help')) ?></p>
                <div class="row g-2">
                    <div class="col-12"><label class="form-label small" for="cp-code"><?= e(__('appearance.coupon_code')) ?></label>
                        <select class="form-select form-select-sm<?= invalid('coupon_code') ?>" id="cp-code" name="coupon_code">
                            <option value="">—</option>
                            <?php $cur = (string) old('coupon_code', (string) setting('widget_coupon_code', '')); foreach ($coupons as $c): ?>
                                <option value="<?= e((string) $c['code']) ?>" <?= $cur === (string) $c['code'] ? 'selected' : '' ?>><?= e((string) $c['code']) ?> · <?= e($c['discount_type'] === 'percent' ? rtrim(rtrim((string) $c['discount_value'], '0'), '.') . ' %' : ($c['discount_type'] === 'fixed' ? money((string) $c['discount_value']) : __('widgets.free_shipping_short'))) ?><?= $c['ends_at'] ? ' · ' . e(format_date((string) $c['ends_at'])) : '' ?></option>
                            <?php endforeach; ?>
                        </select>
                        <?php if ($coupons === []): ?><div class="form-text"><?= e(__('appearance.coupon_none')) ?></div><?php endif; ?></div>
                    <div class="col-md-6"><label class="form-label small" for="cp-text"><?= e(__('appearance.coupon_text')) ?> (FR)</label>
                        <input class="form-control form-control-sm" id="cp-text" name="coupon_text" maxlength="80" value="<?= e((string) old('coupon_text', (string) setting('widget_coupon_text', ''))) ?>" placeholder="<?= e(__('appearance.coupon_text_ph')) ?>"></div>
                    <div class="col-md-6"><label class="form-label small" for="cp-text-ar"><?= e(__('appearance.coupon_text')) ?> (AR)</label>
                        <input class="form-control form-control-sm" id="cp-text-ar" name="coupon_text_ar" maxlength="80" dir="rtl" value="<?= e((string) old('coupon_text_ar', (string) setting('widget_coupon_text_ar', ''))) ?>"></div>
                </div>
            </div></div>
        </div>
        <div class="col-lg-6">
            <div class="admin-card h-100" id="w-hours"><div class="card-body">
                <h3 class="h6 mb-1"><i class="bi bi-clock me-1"></i><?= e(__('appearance.w_store_hours')) ?></h3>
                <p class="small text-muted-bwa"><?= e(__('appearance.hours_help')) ?></p>
                <div class="row g-2">
                    <div class="col-6"><label class="form-label small" for="h-open"><?= e(__('appearance.hours_open')) ?></label>
                        <input class="form-control form-control-sm<?= invalid('hours_open') ?>" type="time" id="h-open" name="hours_open" value="<?= e((string) old('hours_open', (string) setting('widget_hours_open', '09:00'))) ?>"></div>
                    <div class="col-6"><label class="form-label small" for="h-close"><?= e(__('appearance.hours_close')) ?></label>
                        <input class="form-control form-control-sm<?= invalid('hours_close') ?>" type="time" id="h-close" name="hours_close" value="<?= e((string) old('hours_close', (string) setting('widget_hours_close', '19:00'))) ?>"></div>
                    <div class="col-12"><span class="form-label small d-block"><?= e(__('appearance.hours_days')) ?></span>
                        <div class="d-flex flex-wrap gap-1">
                            <?php foreach (Widgets::DAYS as $dn): ?>
                                <input type="checkbox" class="btn-check" name="hours_days[]" value="<?= $dn ?>" id="hd-<?= $dn ?>" <?= in_array($dn, $days, true) ? 'checked' : '' ?>>
                                <label class="btn btn-sm btn-outline-bwa" for="hd-<?= $dn ?>"><?= e(__('widgets.day_' . $dn)) ?></label>
                            <?php endforeach; ?>
                        </div></div>
                </div>
            </div></div>
        </div>
        <div class="col-lg-6">
            <div class="admin-card h-100" id="w-newsletter"><div class="card-body">
                <h3 class="h6 mb-1"><i class="bi bi-envelope-heart me-1"></i><?= e(__('appearance.w_newsletter_bar')) ?></h3>
                <p class="small text-muted-bwa"><?= e(__('appearance.newsletter_bar_help')) ?></p>
                <div class="row g-2">
                    <div class="col-md-6"><label class="form-label small" for="nl-text"><?= e(__('appearance.newsletter_text')) ?> (FR)</label>
                        <input class="form-control form-control-sm" id="nl-text" name="newsletter_text" maxlength="120" value="<?= e((string) old('newsletter_text', (string) setting('widget_newsletter_text', ''))) ?>" placeholder="<?= e(__('widgets.nl_default')) ?>"></div>
                    <div class="col-md-6"><label class="form-label small" for="nl-text-ar"><?= e(__('appearance.newsletter_text')) ?> (AR)</label>
                        <input class="form-control form-control-sm" id="nl-text-ar" name="newsletter_text_ar" maxlength="120" dir="rtl" value="<?= e((string) old('newsletter_text_ar', (string) setting('widget_newsletter_text_ar', ''))) ?>"></div>
                </div>
            </div></div>
        </div>
        <div class="col-lg-6">
            <div class="admin-card h-100" id="w-wa-greeting"><div class="card-body">
                <h3 class="h6 mb-1"><i class="bi bi-chat-heart me-1"></i><?= e(__('appearance.w_whatsapp_greeting')) ?></h3>
                <p class="small text-muted-bwa"><?= e(__('appearance.wa_greeting_help')) ?></p>
                <div class="row g-2">
                    <div class="col-md-6"><label class="form-label small" for="wg-text"><?= e(__('appearance.wa_greeting')) ?> (FR)</label>
                        <input class="form-control form-control-sm" id="wg-text" name="wa_greeting" maxlength="120" value="<?= e((string) old('wa_greeting', (string) setting('widget_wa_greeting', ''))) ?>" placeholder="<?= e(__('widgets.wa_greeting_default')) ?>"></div>
                    <div class="col-md-6"><label class="form-label small" for="wg-text-ar"><?= e(__('appearance.wa_greeting')) ?> (AR)</label>
                        <input class="form-control form-control-sm" id="wg-text-ar" name="wa_greeting_ar" maxlength="120" dir="rtl" value="<?= e((string) old('wa_greeting_ar', (string) setting('widget_wa_greeting_ar', ''))) ?>"></div>
                </div>
            </div></div>
        </div>
        <div class="col-lg-6">
            <div class="admin-card h-100" id="w-seasonal"><div class="card-body">
                <h3 class="h6 mb-1"><i class="bi bi-snow me-1"></i><?= e(__('appearance.w_seasonal')) ?></h3>
                <p class="small text-muted-bwa"><?= e(__('appearance.seasonal_help')) ?></p>
                <div class="d-flex flex-wrap gap-2">
                    <?php $fxNow = (string) old('seasonal_effect', Widgets::seasonal()); foreach (Widgets::SEASONAL as $fx): ?>
                        <input type="radio" class="btn-check" name="seasonal_effect" value="<?= $fx ?>" id="fx-<?= $fx ?>" <?= $fxNow === $fx ? 'checked' : '' ?>>
                        <label class="btn btn-sm btn-outline-bwa" for="fx-<?= $fx ?>"><?= e(__('appearance.fx_' . $fx)) ?></label>
                    <?php endforeach; ?>
                </div>
            </div></div>
        </div>
        <div class="col-lg-6">
            <div class="admin-card h-100" id="w-sales"><div class="card-body">
                <h3 class="h6 mb-1"><i class="bi bi-bag-check me-1"></i><?= e(__('appearance.w_recent_sales')) ?></h3>
                <p class="small text-muted-bwa"><?= e(__('appearance.recent_sales_help')) ?></p>
                <a class="btn btn-sm btn-outline-bwa" href="<?= e(route('admin.social_proof')) ?>"><i class="bi bi-sliders me-1"></i><?= e(__('appearance.w_recent_sales_link')) ?></a>
            </div></div>
        </div>
    </div>
    <button class="btn btn-bwa" type="submit"><?= e(__('common.save')) ?></button>
</form>
