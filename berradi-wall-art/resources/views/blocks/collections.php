<?php
/** Block: the shop's collections. */
$cols = \App\Services\CatalogService::collections(false, (int) $d['count']);
if ($cols === []) {
    return;
}
?>
<?php if ($d['title'] !== ''): ?><h2 class="section-title mb-4"><?= e($d['title']) ?></h2><?php endif; ?>
<div class="row g-3 g-lg-4">
    <?php foreach ($cols as $c): ?>
        <div class="col-6 col-lg-<?= count($cols) >= 4 ? 3 : 12 / max(1, count($cols)) ?>"><?= $this->insert('storefront/partials/collection_tile', ['c' => $c, 'large' => false]) ?></div>
    <?php endforeach; ?>
</div>
