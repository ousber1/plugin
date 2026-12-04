<?php $this->layout('layouts/storefront', ['seo' => $seo]); ?>
<section class="page-hero">
    <div class="container">
        <span class="eyebrow d-block"><i class="bi bi-heart me-1"></i><?= e(__('wish.eyebrow')) ?></span>
        <h1 class="page-title mt-2"><?= e(__('wish.title')) ?></h1>
        <p class="page-lead"><?= e(__('wish.intro')) ?></p>
    </div>
</section>
<section class="section-sm">
    <div class="container">
        <?php if ($items === []): ?>
            <div class="empty-state text-center py-5">
                <i class="bi bi-heart display-5 text-gold"></i>
                <p class="mt-3 mb-4"><?= e(__('wish.empty')) ?></p>
                <a class="btn btn-bwa" href="<?= e(route('shop.index')) ?>"><?= e(__('wish.browse')) ?></a>
            </div>
        <?php else: ?>
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <span class="small text-muted-bwa"><?= e(__('wish.count', ['n' => count($items)])) ?></span>
                <span class="d-flex gap-2">
                    <button type="button" class="btn btn-outline-bwa btn-sm" data-compare-all="<?= e(implode(',', array_slice(array_column($items, 'id'), 0, 4))) ?>"><i class="bi bi-layout-three-columns me-1"></i><?= e(__('wish.compare_these')) ?></button>
                    <?php if (\App\Services\Auth::customer() === null && app()->router()->has('customer.login')): ?><a class="btn btn-link btn-sm" href="<?= e(route('customer.login')) ?>"><?= e(__('wish.login_keep')) ?></a><?php endif; ?>
                </span>
            </div>
            <?= $this->insert('storefront/partials/product_grid', ['items' => $items]) ?>
        <?php endif; ?>
    </div>
</section>
<?= $this->insert('storefront/sections/product/recent', ['p' => ['id' => 0]]) ?>
