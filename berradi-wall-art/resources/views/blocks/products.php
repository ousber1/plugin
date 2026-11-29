<?php
/** Block: products from the live catalogue (best sellers, new, on sale, a category, a universe, a recipient / occasion, or chosen by hand). */
use App\Services\CatalogService;

$n = (int) $d['count'];
$link = null;
switch ($d['source']) {
    case 'manual':
        $items = CatalogService::byIds($d['product_ids']);
        break;
    case 'category':
        $cat = (int) $d['category_id'] > 0 ? CatalogService::category((int) $d['category_id']) : null;
        $items = $cat ? CatalogService::listing(['category' => $cat['slug']], $n, 1)->items : [];
        $link = $cat ? route('shop.category', ['slug' => $cat['slug']]) : null;
        break;
    case 'family':
        $items = CatalogService::listing(['family' => $d['family']], $n, 1)->items;
        $route = ['wall' => 'shop.wall', 'gift' => 'shop.gifts', 'laser' => 'shop.laser'][$d['family']] ?? null;
        $link = $route && app()->router()->has($route) ? route($route) : null;
        break;
    case 'recipient':
    case 'occasion':
        $slug = preg_match('/^[a-z0-9-]{1,80}$/', (string) $d['tag_slug']) ? (string) $d['tag_slug'] : '';
        $items = $slug !== '' ? CatalogService::listing([$d['source'] === 'recipient' ? 'for' : 'occasion' => $slug], $n, 1)->items : [];
        $route = $d['source'] === 'recipient' ? 'shop.recipient' : 'shop.occasion';
        $link = $slug !== '' && app()->router()->has($route) ? route($route, ['slug' => $slug]) : null;
        break;
    default:
        $items = CatalogService::byFlag($d['source'], $n, $d['source'] === 'new' ? 'newest' : 'featured');
        $link = route(['best_seller' => 'shop.best_sellers', 'new' => 'shop.new', 'promo' => 'shop.offers'][$d['source']] ?? 'shop.index');
}
$items = array_slice($items, 0, $n);
if (!empty($ctx['p']['id'])) {
    $items = array_values(array_filter($items, fn ($p) => (int) $p['id'] !== (int) $ctx['p']['id'])); // not the product being viewed
}
if ($items === []) {
    return;
}
$rowClass = ['2' => 'row-cols-2', '3' => 'row-cols-2 row-cols-md-3', '4' => 'row-cols-2 row-cols-md-3 row-cols-xl-4', '5' => 'row-cols-2 row-cols-md-3 row-cols-xl-5'][$d['columns']] ?? 'row-cols-2 row-cols-md-4';
?>
<?= $this->insert('storefront/partials/section_head', ['title' => $d['title'], 'lead' => $d['subtitle'] !== '' ? $d['subtitle'] : null, 'link' => $d['link'] ? $link : null]) ?>
<?php if ($d['display'] === 'slider'): ?>
    <div class="pb-slider" data-pb-slider>
        <div class="pb-slider-track">
            <?php foreach ($items as $p): ?><div class="pb-slide pb-slide-<?= e($d['columns']) ?>"><?= $this->insert('storefront/partials/product_card', ['p' => $p]) ?></div><?php endforeach; ?>
        </div>
        <button type="button" class="pb-slider-btn prev" data-dir="-1" aria-label="<?= e(__('pb.previous')) ?>"><i class="bi bi-chevron-left"></i></button>
        <button type="button" class="pb-slider-btn next" data-dir="1" aria-label="<?= e(__('pb.next')) ?>"><i class="bi bi-chevron-right"></i></button>
    </div>
<?php else: ?>
    <?= $this->insert('storefront/partials/product_grid', ['items' => $items, 'rowClass' => $rowClass]) ?>
<?php endif; ?>
