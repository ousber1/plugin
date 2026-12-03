<?php
$this->layout('layouts/storefront', ['title' => __('loyalty.account_title'), 'noindex' => true]);
use App\Services\Marketing\Loyalty;
$link = $code !== null ? absolute_url('r/' . $code) : null;
$pct = (int) setting('referral_discount_percent', 10);
?>
<section class="section-sm">
    <div class="container">
        <h1 class="mb-4"><?= e(__('loyalty.account_title')) ?></h1>
        <div class="row g-4">
            <div class="col-lg-3"><?= $this->insert('customer/account/_nav', ['current' => 'customer.loyalty']) ?></div>
            <div class="col-lg-9">
                <p class="text-muted-bwa"><?= e(__('loyalty.account_intro')) ?></p>
                <div class="row g-3 mb-4">
                    <div class="col-md-6">
                        <div class="card-bwa h-100 loyalty-balance"><div class="card-body">
                            <span class="small text-muted-bwa d-block"><?= e(__('loyalty.your_points')) ?></span>
                            <strong class="display-6"><?= (int) $balance ?></strong>
                            <span class="d-block mt-1"><?= e(__('loyalty.worth', ['amount' => money(Loyalty::value($balance))])) ?></span>
                            <?php if (Loyalty::enabled()): ?>
                                <p class="small text-muted-bwa mt-2 mb-0"><?= e(__('loyalty.how_earn', ['per' => (int) setting('loyalty_dh_per_point', 10), 'value' => money(Loyalty::value(100))])) ?></p>
                            <?php else: ?>
                                <p class="small text-muted-bwa mt-2 mb-0"><?= e(__('loyalty.disabled')) ?></p>
                            <?php endif; ?>
                        </div></div>
                    </div>
                    <?php if ($code !== null): ?>
                        <div class="col-md-6">
                            <div class="card-bwa h-100"><div class="card-body">
                                <h2 class="h6"><i class="bi bi-people me-1 text-gold"></i><?= e(__('loyalty.referral_title')) ?></h2>
                                <p class="small"><?= e(__('loyalty.referral_text', ['pct' => $pct, 'points' => (int) setting('referral_reward_points', 200)])) ?></p>
                                <label class="form-label small mb-1" for="ref-link"><?= e(__('loyalty.your_link')) ?></label>
                                <div class="input-group input-group-sm mb-2">
                                    <input class="form-control" id="ref-link" value="<?= e($link) ?>" readonly dir="ltr">
                                    <button class="btn btn-outline-bwa" type="button" data-copy-link="<?= e($link) ?>"><?= e(__('loyalty.copy')) ?></button>
                                </div>
                                <p class="small mb-2"><?= e(__('loyalty.your_code')) ?> : <code class="fs-6"><?= e($code) ?></code> · <?= e(__('loyalty.referred', ['n' => $referred])) ?></p>
                                <a class="btn btn-sm btn-bwa" target="_blank" rel="noopener" href="<?= e('https://wa.me/?text=' . rawurlencode(__('loyalty.share_message', ['pct' => $pct]) . ' ' . $link)) ?>"><i class="bi bi-whatsapp me-1"></i><?= e(__('loyalty.share_whatsapp')) ?></a>
                            </div></div>
                        </div>
                    <?php endif; ?>
                </div>
                <?php if ((bool) setting('birthday_enabled', false)): ?>
                    <div class="card-bwa mb-4"><div class="card-body">
                        <h2 class="h6"><i class="bi bi-cake2 me-1 text-gold"></i><?= e(__('loyalty.birthday_title')) ?></h2>
                        <p class="small"><?= e(__('loyalty.birthday_text', ['pct' => (int) setting('birthday_discount_percent', 15)])) ?></p>
                        <form method="post" action="<?= e(route('customer.birthday')) ?>" class="d-flex flex-wrap gap-2 align-items-end" novalidate>
                            <?= csrf_field() ?>
                            <div><label class="form-label small" for="birth_date"><?= e(__('loyalty.birth_date')) ?></label><input class="form-control form-control-sm<?= invalid('birth_date') ?>" type="date" id="birth_date" name="birth_date" max="<?= date('Y-m-d') ?>" value="<?= e((string) ($customer['birth_date'] ?? '')) ?>"></div>
                            <button class="btn btn-sm btn-outline-bwa" type="submit"><?= e(__('common.save')) ?></button>
                        </form>
                        <?php if (error('birth_date')): ?><div class="invalid-feedback d-block"><?= e(error('birth_date')) ?></div><?php endif; ?>
                    </div></div>
                <?php endif; ?>
                <div class="card-bwa"><div class="card-body">
                    <h2 class="h6"><?= e(__('loyalty.history')) ?></h2>
                    <?php if ($ledger === []): ?>
                        <p class="small text-muted-bwa mb-0"><?= e(__('loyalty.no_history')) ?></p>
                    <?php else: ?>
                        <ul class="list-unstyled mb-0">
                            <?php foreach ($ledger as $l): ?>
                                <li class="d-flex justify-content-between border-bottom py-2 small"><span><?= e(__('loyalty.k_' . $l['kind'])) ?><?= $l['order_number'] ? ' · ' . e($l['order_number']) : '' ?><span class="d-block text-muted-bwa"><?= e(format_date((string) $l['created_at'])) ?></span></span><strong class="<?= (int) $l['points'] < 0 ? 'text-danger' : 'text-success' ?>"><?= (int) $l['points'] > 0 ? '+' : '' ?><?= (int) $l['points'] ?></strong></li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </div></div>
            </div>
        </div>
    </div>
</section>
