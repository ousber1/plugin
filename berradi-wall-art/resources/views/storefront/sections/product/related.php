<?php
/** Product page section (related products). Vars: product page context (see storefront/product/show.php). */
?>
<section class="pb-5">
    <div class="container">
        <?= $this->insert('storefront/partials/upsell_product', ['p' => $p]) ?>
        <?php if ($related !== []): ?>
            <div class="pt-3">
                <?= $this->insert('storefront/partials/section_head', ['eyebrow' => __('product.related_eyebrow'), 'title' => __('product.related')]) ?>
                <?= $this->insert('storefront/partials/product_grid', ['items' => $related]) ?>
            </div>
        <?php endif; ?>
    </div>
</section>
