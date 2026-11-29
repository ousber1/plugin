<?php
/** Block: products this visitor viewed recently (only shown when there are some). */
$items = \App\Services\Marketing\Widgets::recentlyViewed(isset($ctx['p']['id']) ? (int) $ctx['p']['id'] : null, (int) $d['count']);
if ($items === []) {
    if ($preview) {
        echo '<p class="pb-empty mb-0">' . e(__('pb.recent_empty')) . '</p>';
    }
    return;
}
?>
<?= $this->insert('storefront/partials/section_head', ['title' => $d['title'] !== '' ? $d['title'] : __('widgets.recently_viewed')]) ?>
<?= $this->insert('storefront/partials/product_grid', ['items' => $items]) ?>
