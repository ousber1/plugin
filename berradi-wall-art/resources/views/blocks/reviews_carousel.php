<?php
/** Block: approved customer reviews in a scrolling row, with the shop's real average. */
$reviews = array_values(array_filter(\App\Services\CatalogService::featuredReviews((int) $d['count'] * 2), fn ($r) => (int) $r['rating'] >= (int) $d['min_rating']));
$reviews = array_slice($reviews, 0, (int) $d['count']);
if ($reviews === []) {
    return;
}
$stats = \App\Services\CatalogService::reviewStats();
?>
<?php if ($d['title'] !== ''): ?><h2 class="section-title mb-2"><?= e($d['title']) ?></h2><?php endif; ?>
<?php if ((int) $stats['count'] > 0): ?>
    <p class="pb-rc-score"><?= $this->insert('storefront/partials/stars', ['rating' => (float) $stats['avg']]) ?> <strong><?= e(number_format((float) $stats['avg'], 1, ',', '')) ?>/5</strong> · <?= e(__('gifts.reviews_count', ['n' => (int) $stats['count']])) ?></p>
<?php endif; ?>
<div class="pb-slider" data-pb-slider>
    <div class="pb-slider-track">
        <?php foreach ($reviews as $r): ?>
            <figure class="pb-slide pb-slide-3 pb-rc-card mb-0">
                <?= $this->insert('storefront/partials/stars', ['rating' => (float) $r['rating']]) ?>
                <?php if (!empty($r['title'])): ?><strong class="d-block mt-2" dir="auto"><?= e($r['title']) ?></strong><?php endif; ?>
                <blockquote class="mt-2 mb-3" dir="auto"><?= e(\App\Helpers\Str::limit((string) $r['body'], 220)) ?></blockquote>
                <figcaption class="small text-muted-bwa"><span class="pb-rc-avatar" aria-hidden="true"><?= e(mb_strtoupper(mb_substr(trim((string) $r['author_name']), 0, 1))) ?></span><strong class="text-dark"><?= e($r['author_name']) ?></strong><?= $r['author_city'] ? ' · ' . e($r['author_city']) : '' ?><?= !empty($r['is_verified_purchase']) ? ' · <i class="bi bi-patch-check text-success"></i> ' . e(__('gifts.verified')) : '' ?></figcaption>
            </figure>
        <?php endforeach; ?>
    </div>
    <button type="button" class="pb-slider-btn prev" data-dir="-1" aria-label="<?= e(__('pb.previous')) ?>"><i class="bi bi-chevron-left"></i></button>
    <button type="button" class="pb-slider-btn next" data-dir="1" aria-label="<?= e(__('pb.next')) ?>"><i class="bi bi-chevron-right"></i></button>
</div>
