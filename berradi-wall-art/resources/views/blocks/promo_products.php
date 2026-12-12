<?php
/** Block (v3.1): a promotional panel (your image or a tinted panel) next to real products. */
use App\Services\CatalogService;
use App\Services\PageBuilder\Markup;

switch ($d['source']) {
    case 'category':
        $cat = (int) $d['category_id'] > 0 ? CatalogService::category((int) $d['category_id']) : null;
        $items = $cat ? CatalogService::listing(['category' => $cat['slug']], 4, 1)->items : [];
        break;
    case 'family':
        $items = CatalogService::listing(['family' => $d['family']], 4, 1)->items;
        break;
    default:
        $items = CatalogService::byFlag($d['source'], 4, $d['source'] === 'new' ? 'newest' : 'featured');
}
if ($items === []) {
    return;
}
$href = $d['url'] !== '' ? Markup::href($d['url']) : '';
?>
<div class="pb-promoprod<?= $d['side'] === 'end' ? ' is-end' : '' ?>">
    <div class="pb-promoprod-panel<?= $d['image'] !== '' ? ' has-image' : '' ?>"<?= $d['image'] !== '' ? ' style="background-image:url(\'' . e(upload_url($d['image'])) . '\')"' : '' ?>>
        <div class="pb-promoprod-text">
            <?php if ($d['eyebrow'] !== ''): ?><span class="eyebrow"><?= e($d['eyebrow']) ?></span><?php endif; ?>
            <?php if ($d['title'] !== ''): ?><h2 class="pb-promoprod-title"><?= e($d['title']) ?></h2><?php endif; ?>
            <?php if ($href !== '' && $d['button'] !== ''): ?><a class="btn btn-bwa" href="<?= e($href) ?>"><?= e($d['button']) ?></a><?php endif; ?>
        </div>
    </div>
    <div class="pb-promoprod-grid">
        <?php foreach ($items as $p): ?><div><?= $this->insert('storefront/partials/product_card', ['p' => $p]) ?></div><?php endforeach; ?>
    </div>
</div>
