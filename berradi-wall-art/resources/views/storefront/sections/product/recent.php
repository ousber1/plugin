<?php
/** Product page section: products this visitor viewed recently (Apparence → Widgets). */
if (!\App\Services\Marketing\Widgets::on('recently_viewed')) {
    return;
}
$recent = \App\Services\Marketing\Widgets::recentlyViewed((int) $p['id'], 4);
if ($recent === []) {
    return;
}
?>
<section class="pb-5">
    <div class="container">
        <?= $this->insert('storefront/partials/section_head', ['title' => __('widgets.recently_viewed')]) ?>
        <?= $this->insert('storefront/partials/product_grid', ['items' => $recent]) ?>
    </div>
</section>
