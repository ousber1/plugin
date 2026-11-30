<?php
/** Approved customer reviews with the rating breakdown. Vars: $p */
$total = array_sum($p['rating_breakdown'] ?? []);
?>
<?php if ($p['reviews'] === []): ?>
    <p class="text-muted-bwa mb-0"><?= e(__('product.no_reviews')) ?></p>
    <p class="small text-muted-bwa mt-1 mb-0"><i class="bi bi-patch-check me-1"></i><?= e(__('pdp.reviews_verified_only')) ?></p>
<?php else: ?>
    <div class="row g-4">
        <div class="col-lg-4">
            <div class="rating-summary">
                <strong class="rs-avg"><?= e(number_format((float) $p['avg_rating'], 1, ',', '')) ?></strong>
                <?= $this->insert('storefront/partials/stars', ['rating' => (float) $p['avg_rating']]) ?>
                <span class="small text-muted-bwa d-block mt-1"><?= e(__('pdp.based_on', ['n' => $total])) ?></span>
                <ul class="rs-bars">
                    <?php foreach ($p['rating_breakdown'] as $stars => $n): $pct = $total > 0 ? (int) round($n * 100 / $total) : 0; ?>
                        <li><span><?= (int) $stars ?> <i class="bi bi-star-fill"></i></span><span class="rs-track" role="img" aria-label="<?= e(__('pdp.stars_share', ['stars' => $stars, 'pct' => $pct])) ?>"><span style="width:<?= $pct ?>%"></span></span><span class="rs-n"><?= (int) $n ?></span></li>
                    <?php endforeach; ?>
                </ul>
                <p class="small text-muted-bwa mb-0"><i class="bi bi-patch-check me-1"></i><?= e(__('pdp.reviews_verified_only')) ?></p>
            </div>
        </div>
        <div class="col-lg-8">
            <?php $withPhoto = array_values(array_filter($p['reviews'], fn ($r) => !empty($r['image_path']))); ?>
            <?php if ($withPhoto !== []): ?>
                <div class="review-photos mb-3">
                    <span class="filter-title d-block mb-2"><i class="bi bi-camera me-1"></i><?= e(__('reviews.customer_photos', ['n' => count($withPhoto)])) ?></span>
                    <div class="review-photo-strip">
                        <?php foreach (array_slice($withPhoto, 0, 8) as $r): ?>
                            <a href="<?= e(route('review.photo', ['id' => (int) $r['id'], 'variant' => 'full'])) ?>" target="_blank" rel="noopener"><img src="<?= e(route('review.photo', ['id' => (int) $r['id'], 'variant' => 'thumb'])) ?>" alt="<?= e(__('reviews.photo_by', ['name' => $r['author_name']])) ?>" loading="lazy"></a>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>
            <div class="row g-3">
                <?php foreach ($p['reviews'] as $r): ?>
                    <div class="col-md-6">
                        <div class="review-card h-100">
                            <?= $this->insert('storefront/partials/stars', ['rating' => (float) $r['rating']]) ?>
                            <?php if (!empty($r['title'])): ?><h3 class="h6 mt-2 mb-1" dir="auto"><?= e($r['title']) ?></h3><?php endif; ?>
                            <p class="mb-2" dir="auto"><?= e($r['body']) ?></p>
                            <?php if (!empty($r['image_path'])): ?><a class="review-photo" href="<?= e(route('review.photo', ['id' => (int) $r['id'], 'variant' => 'full'])) ?>" target="_blank" rel="noopener"><img src="<?= e(route('review.photo', ['id' => (int) $r['id'], 'variant' => 'thumb'])) ?>" alt="<?= e(__('reviews.photo_by', ['name' => $r['author_name']])) ?>" loading="lazy"></a><?php endif; ?>
                            <div class="small text-muted-bwa">
                                <?= e($r['author_name']) ?><?= $r['author_city'] ? ' · ' . e($r['author_city']) : '' ?> · <?= e(format_date($r['created_at'])) ?>
                                <?php if ((int) $r['is_verified_purchase'] === 1): ?><span class="ms-2 text-success"><i class="bi bi-patch-check"></i> <?= e(__('product.verified')) ?></span><?php endif; ?>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
<?php endif; ?>
