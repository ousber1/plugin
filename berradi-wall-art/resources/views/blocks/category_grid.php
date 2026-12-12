<?php
/** Block (v3.0): grid of the catalogue's categories (only those with products), with their real product count. */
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
<div class="pb-catgrid is-<?= e($d['look']) ?><?= $d['look'] !== 'list' ? ' pb-g pb-g-' . e($d['columns']) : '' ?>">
    <?php foreach ($cats as $c): ?>
        <a class="pb-catgrid-item" href="<?= e($c['url']) ?>">
            <?php if ($d['look'] !== 'list'): ?><span class="pb-catgrid-img"><?php if ($c['image']): ?><img src="<?= e(upload_url($c['image'])) ?>" alt="" loading="lazy"><?php else: ?><i class="bi bi-stars" aria-hidden="true"></i><?php endif; ?></span><?php endif; ?>
            <span class="pb-catgrid-body">
                <strong><?= e($c['name']) ?></strong>
                <?php if ($d['show_count']): ?><small><?= e(__('pb.products_count', ['count' => (string) (int) $c['count']])) ?></small><?php endif; ?>
            </span>
            <i class="bi bi-arrow-<?= is_rtl() ? 'left' : 'right' ?> pb-catgrid-go" aria-hidden="true"></i>
        </a>
    <?php endforeach; ?>
</div>
