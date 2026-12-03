<?php
$this->layout('layouts/admin', ['title' => __('loyalty.admin_title')]);
$s = fn (string $k, $d = '') => (string) old($k, (string) setting($k, $d));
$on = fn (string $k) => (bool) setting($k, false);
$num = fn (string $k, string $d, string $attrs = '') => '<input class="form-control form-control-sm' . invalid($k) . '" name="' . $k . '" value="' . e($s($k, $d)) . '" ' . $attrs . '>';
?>
<?php if (errors() !== []): ?><div class="alert alert-danger"><?php foreach (errors() as $m): ?><div><?= e(is_array($m) ? (string) ($m[0] ?? '') : (string) $m) ?></div><?php endforeach; ?></div><?php endif; ?>
<p class="small text-muted-bwa"><?= e(__('loyalty.stats', ['points' => number_format($circulating, 0, ',', ' '), 'referrals' => $referrals])) ?></p>
<form method="post" action="<?= e(route('admin.marketing.loyalty.save')) ?>" novalidate>
    <?= csrf_field() ?>
    <div class="row g-3">
        <div class="col-lg-6"><div class="admin-card h-100"><div class="card-body">
            <h2 class="h6"><i class="bi bi-stars text-gold me-1"></i><?= e(__('loyalty.s_loyalty')) ?></h2>
            <label class="form-check form-switch mb-3"><input class="form-check-input" type="checkbox" role="switch" name="loyalty_enabled" value="1" <?= $on('loyalty_enabled') ? 'checked' : '' ?>><span class="form-check-label"><?= e(__('loyalty.s_loyalty_on')) ?></span></label>
            <div class="row g-2">
                <div class="col-6"><label class="form-label small"><?= e(__('loyalty.s_per')) ?></label><?= $num('loyalty_dh_per_point', '10', 'type="number" min="1"') ?></div>
                <div class="col-6"><label class="form-label small"><?= e(__('loyalty.s_value')) ?></label><?= $num('loyalty_point_value', '0.10', 'inputmode="decimal"') ?></div>
                <div class="col-6"><label class="form-label small"><?= e(__('loyalty.s_min')) ?></label><?= $num('loyalty_min_redeem', '100', 'type="number" min="1"') ?></div>
                <div class="col-6"><label class="form-label small"><?= e(__('loyalty.s_max')) ?></label><?= $num('loyalty_max_percent', '50', 'type="number" min="1" max="100"') ?></div>
            </div>
            <?php $pts = \App\Services\Marketing\Loyalty::pointsFor('500.00'); ?>
            <p class="small text-muted-bwa mt-2 mb-0"><?= e(__('loyalty.example', ['points' => $pts, 'value' => money(\App\Services\Marketing\Loyalty::value($pts))])) ?></p>
        </div></div></div>
        <div class="col-lg-6"><div class="admin-card h-100"><div class="card-body">
            <h2 class="h6"><i class="bi bi-people text-gold me-1"></i><?= e(__('loyalty.s_referral')) ?></h2>
            <label class="form-check form-switch mb-3"><input class="form-check-input" type="checkbox" role="switch" name="referral_enabled" value="1" <?= $on('referral_enabled') ? 'checked' : '' ?>><span class="form-check-label"><?= e(__('loyalty.s_referral_on')) ?></span></label>
            <div class="row g-2">
                <div class="col-6"><label class="form-label small"><?= e(__('loyalty.s_referral_pct')) ?></label><?= $num('referral_discount_percent', '10', 'type="number" min="1" max="50"') ?></div>
                <div class="col-6"><label class="form-label small"><?= e(__('loyalty.s_referral_points')) ?></label><?= $num('referral_reward_points', '200', 'type="number" min="0"') ?></div>
            </div>
        </div></div></div>
        <div class="col-lg-6"><div class="admin-card h-100"><div class="card-body">
            <h2 class="h6"><i class="bi bi-cake2 text-gold me-1"></i><?= e(__('loyalty.s_birthday')) ?></h2>
            <label class="form-check form-switch mb-3"><input class="form-check-input" type="checkbox" role="switch" name="birthday_enabled" value="1" <?= $on('birthday_enabled') ? 'checked' : '' ?>><span class="form-check-label"><?= e(__('loyalty.s_birthday_on')) ?></span></label>
            <div class="row g-2">
                <div class="col-6"><label class="form-label small"><?= e(__('loyalty.s_birthday_pct')) ?></label><?= $num('birthday_discount_percent', '15', 'type="number" min="1" max="90"') ?></div>
                <div class="col-6"><label class="form-label small"><?= e(__('loyalty.s_birthday_days')) ?></label><?= $num('birthday_valid_days', '30', 'type="number" min="1" max="365"') ?></div>
            </div>
        </div></div></div>
        <div class="col-lg-6" id="reminders"><div class="admin-card h-100"><div class="card-body">
            <h2 class="h6"><i class="bi bi-cart-x text-gold me-1"></i><?= e(__('loyalty.s_reminders')) ?></h2>
            <label class="form-check form-switch mb-3"><input class="form-check-input" type="checkbox" role="switch" name="cart_reminder_auto" value="1" <?= $on('cart_reminder_auto') ? 'checked' : '' ?>><span class="form-check-label"><?= e(__('loyalty.s_reminder_auto')) ?></span></label>
            <div class="row g-2"><div class="col-6"><label class="form-label small"><?= e(__('loyalty.s_reminder_hours')) ?></label><?= $num('cart_reminder_hours', '3', 'type="number" min="1" max="168"') ?></div></div>
            <p class="small text-muted-bwa mt-2 mb-0"><?= e(__('carts.cron_note')) ?></p>
        </div></div></div>
        <div class="col-12" id="gifts"><div class="admin-card"><div class="card-body">
            <h2 class="h6"><i class="bi bi-gift text-gold me-1"></i><?= e(__('gift.s_title')) ?></h2>
            <div class="row g-2 align-items-end">
                <div class="col-md-4"><label class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" name="gift_wrap_enabled" value="1" <?= $on('gift_wrap_enabled') ? 'checked' : '' ?>><span class="form-check-label"><?= e(__('gift.s_wrap')) ?></span></label></div>
                <div class="col-md-3"><label class="form-label small"><?= e(__('gift.s_wrap_price')) ?></label><?= $num('gift_wrap_price', '25.00', 'inputmode="decimal"') ?></div>
                <div class="col-md-5"><label class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" name="gift_message_enabled" value="1" <?= $on('gift_message_enabled') ? 'checked' : '' ?>><span class="form-check-label"><?= e(__('gift.s_message')) ?></span></label></div>
                <div class="col-md-6"><label class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" name="gift_delivery_date_enabled" value="1" <?= $on('gift_delivery_date_enabled') ? 'checked' : '' ?>><span class="form-check-label"><?= e(__('gift.s_date')) ?></span></label></div>
                <div class="col-md-6"><label class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" name="gallery_wall_enabled" value="1" <?= $on('gallery_wall_enabled') ? 'checked' : '' ?>><span class="form-check-label"><?= e(__('gift.s_gallery')) ?></span></label></div>
            </div>
        </div></div></div>
    </div>
    <button class="btn btn-bwa mt-3" type="submit"><?= e(__('common.save')) ?></button>
</form>
<?php if ($top !== []): ?>
    <div class="admin-card mt-4"><div class="card-body">
        <h2 class="h6"><?= e(__('loyalty.top')) ?></h2>
        <table class="table table-sm mb-0"><tbody>
            <?php foreach ($top as $c): ?><tr><td><a href="<?= e(route('admin.customers.show', ['id' => $c['id']])) ?>#loyalty"><?= e(trim($c['first_name'] . ' ' . $c['last_name'])) ?></a></td><td class="small text-muted-bwa"><?= e((string) $c['email']) ?></td><td class="text-end fw-semibold"><?= (int) $c['points'] ?> pts</td></tr><?php endforeach; ?>
        </tbody></table>
    </div></div>
<?php endif; ?>
