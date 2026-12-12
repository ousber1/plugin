<?php
/** Block (v3.1): the shop in figures, computed from the real catalogue and approved reviews. Zero values are not shown. */
$db = \App\Core\Database::instance();
$nums = [];
try {
    if ($d['show_products']) {
        $n = (int) $db->value('SELECT COUNT(*) FROM products WHERE is_active = 1 AND deleted_at IS NULL');
        if ($n > 0) { $nums[] = ['value' => (string) $n, 'label' => __('pb.num_products'), 'icon' => 'box-seam']; }
    }
    if ($d['show_categories']) {
        $n = (int) $db->value('SELECT COUNT(*) FROM categories WHERE is_active = 1');
        if ($n > 0) { $nums[] = ['value' => (string) $n, 'label' => __('pb.num_categories'), 'icon' => 'grid']; }
    }
    $stats = ($d['show_rating'] || $d['show_reviews']) ? \App\Services\CatalogService::reviewStats() : ['avg' => 0, 'count' => 0];
    if ($d['show_rating'] && $stats['count'] > 0) {
        $nums[] = ['value' => number_format((float) $stats['avg'], 1, locale() === 'ar' ? '.' : ',', '') . '/5', 'label' => __('pb.num_rating'), 'icon' => 'star-fill'];
    }
    if ($d['show_reviews'] && $stats['count'] > 0) {
        $nums[] = ['value' => (string) $stats['count'], 'label' => __('pb.num_reviews'), 'icon' => 'chat-heart'];
    }
} catch (\Throwable) {
    $nums = [];
}
if ($nums === []) {
    return;
}
?>
<?php if ($d['title'] !== ''): ?><h2 class="section-title mb-4"><?= e($d['title']) ?></h2><?php endif; ?>
<div class="pb-numbers">
    <?php foreach ($nums as $n): ?>
        <div class="pb-number"><i class="bi bi-<?= e($n['icon']) ?>" aria-hidden="true"></i><strong><?= e($n['value']) ?></strong><span><?= e($n['label']) ?></span></div>
    <?php endforeach; ?>
</div>
