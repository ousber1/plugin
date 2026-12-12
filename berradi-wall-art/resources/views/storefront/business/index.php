<?php
$this->layout('layouts/storefront', ['seo' => $seo]);
$status = $account['business_status'] ?? 'none';
?>
<section class="page-hero">
    <div class="container">
        <?= $this->insert('storefront/partials/breadcrumbs', ['crumbs' => [[__('nav.home'), '/'], [__('b2b.nav'), null]]]) ?>
        <span class="eyebrow d-block mt-4"><?= e(__('b2b.eyebrow')) ?></span>
        <h1 class="page-title mt-2"><?= e(__('b2b.page_title')) ?></h1>
        <p class="page-lead"><?= e(__('b2b.page_intro')) ?></p>
    </div>
</section>
<section class="section-sm">
    <div class="container">
        <div class="row g-4 b2b-cards">
            <div class="col-md-4"><a class="card-bwa h-100 d-block p-4 b2b-card" href="<?= e(route('business.quote')) ?>"><i class="bi bi-envelope-paper"></i><h2 class="h5 mt-3"><?= e(__('b2b.quote_title')) ?></h2><p class="small text-muted-bwa mb-0"><?= e(__('b2b.quote_card')) ?></p></a></div>
            <div class="col-md-4"><a class="card-bwa h-100 d-block p-4 b2b-card" href="<?= e(route('business.order')) ?>"><i class="bi bi-boxes"></i><h2 class="h5 mt-3"><?= e(__('b2b.bulk_title')) ?></h2><p class="small text-muted-bwa mb-0"><?= e(__('b2b.bulk_card')) ?></p></a></div>
            <div class="col-md-4"><a class="card-bwa h-100 d-block p-4 b2b-card" href="#pro"><i class="bi bi-briefcase"></i><h2 class="h5 mt-3"><?= e(__('b2b.pro_title')) ?></h2><p class="small text-muted-bwa mb-0"><?= e(__('b2b.pro_card')) ?></p></a></div>
        </div>
        <ul class="b2b-points list-unstyled row g-3 mt-4">
            <?php foreach (['invoice', 'tiers', 'logo', 'delivery'] as $k): ?><li class="col-sm-6 col-lg-3"><i class="bi bi-check2-circle text-gold me-2"></i><?= e(__('b2b.point_' . $k)) ?></li><?php endforeach; ?>
        </ul>

        <div class="card-bwa mt-4" id="pro">
            <div class="card-body p-4">
                <h2 class="h4 mb-2"><?= e(__('b2b.pro_title')) ?></h2>
                <?php if ($account === null): ?>
                    <p class="mb-3"><?= e(__('b2b.pro_login')) ?></p>
                    <a class="btn btn-bwa" href="<?= e(route('customer.login')) ?>"><?= e(__('auth.login')) ?></a>
                    <a class="btn btn-outline-bwa ms-2" href="<?= e(route('customer.register')) ?>"><?= e(__('auth.register')) ?></a>
                <?php elseif ($status === 'approved'): ?>
                    <p class="mb-0"><i class="bi bi-patch-check-fill text-success me-1"></i><?= e(__('b2b.pro_active', ['company' => (string) $account['company_name'], 'pct' => rtrim(rtrim((string) $account['business_discount'], '0'), '.')])) ?></p>
                <?php elseif ($status === 'pending'): ?>
                    <p class="mb-0"><i class="bi bi-hourglass-split text-gold me-1"></i><?= e(__('b2b.pro_pending')) ?></p>
                <?php else: ?>
                    <?php if ($status === 'rejected'): ?><p class="small text-muted-bwa"><?= e(__('b2b.pro_rejected')) ?></p><?php endif; ?>
                    <p class="text-muted-bwa"><?= e(__('b2b.pro_help')) ?></p>
                    <form method="post" action="<?= e(route('business.apply')) ?>" novalidate data-once>
                        <?= csrf_field() ?>
                        <div class="row">
                            <div class="col-md-5"><?= $this->insert('partials/field', ['name' => 'company_name', 'label' => __('b2b.company'), 'required' => true, 'value' => (string) ($account['company_name'] ?? ''), 'attrs' => 'maxlength="150" autocomplete="organization"']) ?></div>
                            <div class="col-md-3"><?= $this->insert('partials/field', ['name' => 'ice', 'label' => 'ICE', 'value' => (string) ($account['ice'] ?? ''), 'attrs' => 'inputmode="numeric" maxlength="15"', 'help' => __('b2b.ice_help')]) ?></div>
                            <div class="col-md-4"><?= $this->insert('partials/field', ['name' => 'business_sector', 'label' => __('b2b.sector'), 'type' => 'select', 'required' => true, 'value' => (string) ($account['business_sector'] ?? 'corporate'),
                                'options' => array_combine($sectors, array_map(fn ($s) => __('b2b.sector_' . $s), $sectors))]) ?></div>
                        </div>
                        <button class="btn btn-bwa" type="submit"><?= e(__('b2b.pro_apply')) ?></button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>
</section>
