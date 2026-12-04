<?php
/** Block: "shop the look" — a photo with points linked to real products. */
if ($d['image'] === '') {
    if ($preview) {
        echo '<p class="pb-empty mb-0">' . e(__('pb.hotspots_empty')) . '</p>';
    }
    return;
}
$points = [];
foreach ($d['items'] as $it) {
    $prod = \App\Services\CatalogService::byIds($it['product_ids'])[0] ?? null;
    if ($prod !== null) {
        $points[] = ['x' => (int) $it['x'], 'y' => (int) $it['y'], 'p' => $prod];
    }
}
?>
<?php if ($d['title'] !== ''): ?><h2 class="section-title mb-4"><?= e($d['title']) ?></h2><?php endif; ?>
<div class="pb-hotspots">
    <img src="<?= e(upload_url($d['image'])) ?>" alt="<?= e($d['title']) ?>" loading="lazy">
    <?php foreach ($points as $i => $pt): $pp = $pt['p']; $url = route('product.show', ['slug' => $pp['slug']]); ?>
        <div class="pb-spot" style="left:<?= $pt['x'] ?>%;top:<?= $pt['y'] ?>%">
            <button type="button" class="pb-spot-dot" data-pb-spot aria-expanded="false" aria-label="<?= e($pp['title']) ?>"><span><?= $i + 1 ?></span></button>
            <a class="pb-spot-card<?= $pt['x'] > 60 ? ' to-left' : '' ?><?= $pt['y'] > 65 ? ' to-top' : '' ?>" href="<?= e($url) ?>" hidden>
                <?php if (!empty($pp['main_image'])): ?><img src="<?= e(upload_url((string) $pp['main_image'])) ?>" alt="" loading="lazy"><?php endif; ?>
                <span><strong><?= e($pp['title']) ?></strong><em><?= e(money($pp['display_price'])) ?></em></span>
            </a>
        </div>
    <?php endforeach; ?>
</div>
<?php if ($points !== []): ?>
    <ol class="pb-spot-list">
        <?php foreach ($points as $i => $pt): ?><li><a href="<?= e(route('product.show', ['slug' => $pt['p']['slug']])) ?>"><span><?= $i + 1 ?></span><?= e($pt['p']['title']) ?> — <?= e(money($pt['p']['display_price'])) ?></a></li><?php endforeach; ?>
    </ol>
<?php endif; ?>
