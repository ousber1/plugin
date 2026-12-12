<?php
/** Block (v3.0): horizontal slider of real products (arrows on desktop, swipe on mobile). */
use App\Services\CatalogService;

$n = (int) $d['count'];
switch ($d['source']) {
    case 'category':
        $cat = (int) $d['category_id'] > 0 ? CatalogService::category((int) $d['category_id']) : null;
        $items = $cat ? CatalogService::listing(['category' => $cat['slug']], $n, 1)->items : [];
        break;
    case 'family':
        $items = CatalogService::listing(['family' => $d['family']], $n, 1)->items;
        break;
    default:
        $items = CatalogService::byFlag($d['source'], $n, $d['source'] === 'new' ? 'newest' : 'featured');
}
if ($items === []) {
    return;
}
?>
<div class="pb-pslider" data-pslider>
    <div class="pb-pslider-head">
        <?php if ($d['title'] !== ''): ?><h2 class="section-title m-0"><?= e($d['title']) ?></h2><?php endif; ?>
        <div class="pb-pslider-nav">
            <button type="button" class="pb-pslider-btn" data-pslider-prev aria-label="<?= e(__('pb.prev')) ?>"><i class="bi bi-chevron-<?= is_rtl() ? 'right' : 'left' ?>"></i></button>
            <button type="button" class="pb-pslider-btn" data-pslider-next aria-label="<?= e(__('pb.next')) ?>"><i class="bi bi-chevron-<?= is_rtl() ? 'left' : 'right' ?>"></i></button>
        </div>
    </div>
    <div class="pb-pslider-track" data-pslider-track tabindex="0">
        <?php foreach ($items as $p): ?><div class="pb-pslider-item"><?= $this->insert('storefront/partials/product_card', ['p' => $p]) ?></div><?php endforeach; ?>
    </div>
</div>
