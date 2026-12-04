<?php
/** Block: product lists in tabs (best sellers, new, on sale, a universe, a category). */
use App\Services\CatalogService;

$tabs = [];
foreach ($d['items'] as $it) {
    if ($it['label'] === '') {
        continue;
    }
    $n = (int) $d['count'];
    $items = match ($it['source']) {
        'family' => CatalogService::listing(['family' => $it['family']], $n, 1)->items,
        'category' => ($c = (int) $it['category_id'] > 0 ? CatalogService::category((int) $it['category_id']) : null) ? CatalogService::listing(['category' => $c['slug']], $n, 1)->items : [],
        default => CatalogService::byFlag($it['source'], $n, $it['source'] === 'new' ? 'newest' : 'featured'),
    };
    if ($items !== []) {
        $tabs[] = ['label' => $it['label'], 'items' => $items];
    }
}
if ($tabs === []) {
    return;
}
$rowClass = ['2' => 'row-cols-2', '3' => 'row-cols-2 row-cols-md-3', '4' => 'row-cols-2 row-cols-md-3 row-cols-xl-4', '5' => 'row-cols-2 row-cols-md-3 row-cols-xl-5'][$d['columns']] ?? 'row-cols-2 row-cols-md-4';
?>
<div class="pb-ptabs">
    <div class="pb-ptabs-head">
        <?php if ($d['title'] !== ''): ?><h2 class="section-title mb-0"><?= e($d['title']) ?></h2><?php endif; ?>
        <ul class="nav" role="tablist">
            <?php foreach ($tabs as $i => $tb): ?>
                <li class="nav-item" role="presentation"><button class="nav-link<?= $i === 0 ? ' active' : '' ?>" data-bs-toggle="tab" data-bs-target="#<?= e($id . '-' . $i) ?>" type="button" role="tab" aria-selected="<?= $i === 0 ? 'true' : 'false' ?>"><?= e($tb['label']) ?></button></li>
            <?php endforeach; ?>
        </ul>
    </div>
    <div class="tab-content">
        <?php foreach ($tabs as $i => $tb): ?>
            <div class="tab-pane fade<?= $i === 0 ? ' show active' : '' ?>" id="<?= e($id . '-' . $i) ?>" role="tabpanel"><?= $this->insert('storefront/partials/product_grid', ['items' => $tb['items'], 'rowClass' => $rowClass]) ?></div>
        <?php endforeach; ?>
    </div>
</div>
