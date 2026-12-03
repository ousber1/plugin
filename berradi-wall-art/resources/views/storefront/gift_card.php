<?php $this->layout('layouts/storefront', ['seo' => $seo]); ?>
<section class="page-hero">
    <div class="container">
        <span class="eyebrow d-block"><i class="bi bi-gift me-1"></i><?= e(__('giftcard.page_eyebrow')) ?></span>
        <h1 class="page-title mt-2"><?= e(__('giftcard.page_title')) ?></h1>
        <p class="page-lead"><?= e(__('giftcard.page_intro')) ?></p>
    </div>
</section>
<section class="section-sm">
    <div class="container" style="max-width:860px">
        <div class="row g-4">
            <div class="col-md-6">
                <div class="card-bwa h-100"><div class="card-body p-4">
                    <form method="post" action="<?= e(route('gift_card.check')) ?>" novalidate>
                        <?= csrf_field() ?>
                        <?= $this->insert('partials/field', ['name' => 'code', 'label' => __('giftcard.code'), 'required' => true, 'placeholder' => 'BWA-XXXX-XXXX-XXXX']) ?>
                        <button class="btn btn-bwa" type="submit"><?= e(__('giftcard.check')) ?></button>
                    </form>
                    <?php if ($card !== null): ?>
                        <div class="alert alert-success mt-3 mb-0">
                            <strong class="d-block fs-5"><?= e(__('giftcard.balance_is', ['balance' => money((string) $card['balance'])])) ?></strong>
                            <span class="small"><?= e($card['expires_at'] ? __('giftcard.valid_until', ['date' => format_date((string) $card['expires_at'])]) : __('giftcard.no_expiry')) ?></span>
                        </div>
                    <?php endif; ?>
                </div></div>
            </div>
            <div class="col-md-6">
                <div class="card-bwa h-100 gift-card-offer"><div class="card-body p-4">
                    <h2 class="h5"><i class="bi bi-envelope-heart text-gold me-1"></i><?= e(__('giftcard.buy_title')) ?></h2>
                    <p class="small"><?= e(__('giftcard.buy_text')) ?></p>
                    <?php $wa = whatsapp_link(null, __('giftcard.buy_message')); ?>
                    <?php if ($wa !== ''): ?><a class="btn btn-outline-bwa" href="<?= e($wa) ?>" target="_blank" rel="noopener"><i class="bi bi-whatsapp me-1"></i><?= e(__('giftcard.buy_whatsapp')) ?></a>
                    <?php else: ?><a class="btn btn-outline-bwa" href="<?= e(route('page.contact')) ?>"><?= e(__('giftcard.buy_whatsapp')) ?></a><?php endif; ?>
                </div></div>
            </div>
        </div>
    </div>
</section>
