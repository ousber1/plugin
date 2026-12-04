<?php
/** Block: categories of the catalogue (only those with products), as photo tiles or round icons. */
$menu = \App\Services\Catalog\Navigation::menu();
$fams = $d['family'] === 'all' ? ['wall', 'gift', 'laser'] : [$d['family']];
$cats = [];
foreach ($fams as $fam) {
    foreach ($menu[$fam]['categories'] ?? [] as $c) {
        if ($c['count'] > 0) {
            $cats[] = $c;
        }
    }
}
$cats = array_slice($cats, 0, (int) $d['count']);
if ($cats === []) {
    return;
}
?>
<?php if ($d['title'] !== ''): ?><h2 class="section-title mb-4"><?= e($d['title']) ?></h2><?php endif; ?>
<?php if ($d['look'] === 'circles'): ?>
    <div class="type-row" data-scroll-row>
        <?php foreach ($cats as $c): ?>
            <a class="type-circle" href="<?= e($c['url']) ?>">
                <span class="tc-img"><?php if ($c['image']): ?><img src="<?= e(upload_url($c['image'])) ?>" alt="" loading="lazy"><?php else: ?><i class="bi bi-stars"></i><?php endif; ?></span>
                <span class="tc-label"><?= e($c['name']) ?></span>
            </a>
        <?php endforeach; ?>
    </div>
<?php else: ?>
    <div class="category-scroller">
        <?php foreach ($cats as $c): ?>
            <a href="<?= e($c['url']) ?>" class="category-tile">
                <?php if ($c['image']): ?><img src="<?= e(upload_url($c['image'])) ?>" alt="<?= e($c['name']) ?>" loading="lazy"><?php else: ?><span class="tile-monogram"><?= e(mb_substr((string) $c['name'], 0, 1)) ?></span><?php endif; ?>
                <span class="tile-label"><?= e($c['name']) ?><small><?= e(__('collections.pieces', ['count' => (int) $c['count']])) ?></small></span>
            </a>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
