<?php
/** Product page section (description, specifications, delivery, reviews). Vars: product page context (see storefront/product/show.php). */
?>
<section class="pb-4">
    <div class="container">
        <div class="product-tabs mt-2">
            <ul class="nav settings-tabs border-bottom" role="tablist">
                <li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tab-desc" type="button" role="tab"><?= e(__('product.description')) ?></button></li>
                <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-specs" type="button" role="tab"><?= e(__('product.specifications')) ?></button></li>
                <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-delivery" type="button" role="tab"><?= e(__('product.delivery_returns')) ?></button></li>
                <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-reviews" type="button" role="tab" id="reviews"><?= e(__('product.reviews')) ?> (<?= (int) $p['review_count'] ?>)</button></li>
            </ul>
            <div class="tab-content py-4">
                <div class="tab-pane fade show active product-description" id="tab-desc" role="tabpanel">
                    <?php if (!empty($p['description'])): ?>
                        <?= nl2br(e($p['description'])) ?>
                    <?php else: ?>
                        <p class="text-muted-bwa"><?= e($p['short_description'] ?: __('product.no_description')) ?></p>
                    <?php endif; ?>
                </div>
                <div class="tab-pane fade" id="tab-specs" role="tabpanel">
                    <table class="table spec-table">
                        <tbody>
                        <tr><th><?= e(__('shop.product_type')) ?></th><td><?= e(__('shop.type_' . $p['product_type'])) ?></td></tr>
                        <?php if ($sizes): ?><tr><th><?= e(__('product.sizes_available')) ?></th><td><?= e(implode(' · ', $sizes)) ?></td></tr><?php endif; ?>
                        <?php if ($variants): ?><tr><th><?= e(__('product.material')) ?></th><td><?= e(implode(' · ', array_unique($materials))) ?></td></tr><?php endif; ?>
                        <?php if ($variants): ?><tr><th><?= e(__('product.frame')) ?></th><td><?= e(implode(' · ', array_unique($frames))) ?></td></tr><?php endif; ?>
                        <?php if ((int) $p['max_panels'] > 1): ?><tr><th><?= e(__('product.panels')) ?></th><td><?= (int) $p['min_panels'] ?>–<?= (int) $p['max_panels'] ?></td></tr><?php endif; ?>
                        <tr><th><?= e(__('product.customizable')) ?></th><td><?= e((int) $p['is_customizable'] === 1 ? __('common.yes') : __('common.no')) ?></td></tr>
                        <tr><th><?= e(__('product.sku')) ?></th><td><?= e($p['sku']) ?></td></tr>
                        </tbody>
                    </table>
                </div>
                <div class="tab-pane fade" id="tab-delivery" role="tabpanel">
                    <p><?= e(__('product.delivery_text', ['production' => (int) setting('production_days', 3), 'min' => (int) setting('shipping_min_days', 2), 'max' => (int) setting('shipping_max_days', 5)])) ?></p>
                    <?php if ((string) setting('shipping_free_threshold', '') !== ''): ?>
                        <p><?= e(__('product.free_shipping_from', ['amount' => money((string) setting('shipping_free_threshold'))])) ?></p>
                    <?php endif; ?>
                    <p class="mb-0"><?= e(__('product.returns_text')) ?></p>
                </div>
                <div class="tab-pane fade" id="tab-reviews" role="tabpanel">
                    <?php if ($p['reviews'] === []): ?>
                        <p class="text-muted-bwa mb-0"><?= e(__('product.no_reviews')) ?></p>
                    <?php else: ?>
                        <div class="row g-3">
                            <?php foreach ($p['reviews'] as $r): ?>
                                <div class="col-md-6">
                                    <div class="review-card">
                                        <?= $this->insert('storefront/partials/stars', ['rating' => (float) $r['rating']]) ?>
                                        <?php if (!empty($r['title'])): ?><h3 class="h6 mt-2 mb-1" dir="auto"><?= e($r['title']) ?></h3><?php endif; ?>
                                        <p class="mb-2" dir="auto"><?= e($r['body']) ?></p>
                                        <div class="small text-muted-bwa">
                                            <?= e($r['author_name']) ?><?= $r['author_city'] ? ' · ' . e($r['author_city']) : '' ?> · <?= e(format_date($r['created_at'])) ?>
                                            <?php if ((int) $r['is_verified_purchase'] === 1): ?><span class="ms-2 text-success"><i class="bi bi-patch-check"></i> <?= e(__('product.verified')) ?></span><?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</section>
