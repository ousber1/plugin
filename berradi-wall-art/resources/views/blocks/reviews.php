<?php
/** Block: approved customer reviews (real reviews only, never invented). */
$reviews = \App\Services\CatalogService::featuredReviews((int) $d['count']);
if ($reviews === []) {
    return;
}
$stats = \App\Services\CatalogService::reviewStats();
?>
<?= $this->insert('storefront/partials/section_head', ['title' => $d['title'], 'center' => true,
    'lead' => $d['summary'] && $stats['count'] > 0 ? __('home.reviews_stats', ['avg' => (string) $stats['avg'], 'count' => $stats['count']]) : null]) ?>
<div class="row g-4">
    <?php foreach ($reviews as $r): ?>
        <div class="col-md-6 col-lg-4">
            <figure class="review-card h-100 mb-0">
                <?= $this->insert('storefront/partials/stars', ['rating' => (float) $r['rating']]) ?>
                <blockquote class="mt-3 mb-3" dir="auto"><?= e($r['body']) ?></blockquote>
                <figcaption class="small text-muted-bwa"><strong class="text-dark"><?= e($r['author_name']) ?></strong><?= $r['author_city'] ? ' · ' . e($r['author_city']) : '' ?></figcaption>
            </figure>
        </div>
    <?php endforeach; ?>
</div>
