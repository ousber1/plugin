<?php
/** Block: one product highlighted (real product, live price). */
use App\Services\PageBuilder\Markup;

$items = \App\Services\CatalogService::byIds($d['product_ids']);
if ($items === []) {
    if ($preview) {
        echo '<p class="pb-empty mb-0">' . e(__('pb.spotlight_empty')) . '</p>';
    }
    return;
}
$p = $items[0];
$url = route('product.show', ['slug' => $p['slug']]);
?>
<div class="row align-items-center g-4 g-lg-5 pb-spotlight">
    <div class="col-lg-6<?= $d['image_side'] === 'end' ? ' order-lg-2' : '' ?>">
        <a class="pb-media pb-ratio-1x1" href="<?= e($url) ?>"><?php if (!empty($p['main_image'])): ?><img src="<?= e(upload_url((string) $p['main_image'])) ?>" alt="<?= e($p['title']) ?>" loading="lazy"><?php endif; ?></a>
    </div>
    <div class="col-lg-6">
        <?php if ($d['eyebrow'] !== ''): ?><span class="eyebrow pb-accent-text"><?= e($d['eyebrow']) ?></span><?php endif; ?>
        <h2 class="section-title mt-2"><?= e($p['title']) ?></h2>
        <p class="pb-spot-price"><?php if (!empty($p['on_sale'])): ?><del class="text-muted-bwa me-2"><?= e(money($p['compare_price'] ?? '0')) ?></del><?php endif; ?><strong><?= e(money($p['display_price'])) ?></strong></p>
        <div class="pb-prose mb-4" dir="auto"><?= $d['text'] !== '' ? Markup::html($d['text']) : '<p>' . e((string) ($p['short_description'] ?? '')) . '</p>' ?></div>
        <a class="btn btn-bwa btn-lg" href="<?= e($url) ?>"><?= e($d['button'] !== '' ? $d['button'] : __('gifts.see_product')) ?></a>
    </div>
</div>
