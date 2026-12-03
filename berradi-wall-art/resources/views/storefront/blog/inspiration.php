<?php $this->layout('layouts/storefront', ['seo' => $seo]); ?>
<section class="page-hero">
    <div class="container">
        <span class="eyebrow d-block"><i class="bi bi-camera me-1"></i><?= e(__('blog.insp_eyebrow')) ?></span>
        <h1 class="page-title mt-2"><?= e(__('blog.insp_title')) ?></h1>
        <p class="page-lead"><?= e(__('blog.insp_intro')) ?></p>
    </div>
</section>
<section class="section-sm">
    <div class="container">
        <?php if ($photos === []): ?>
            <div class="empty-state text-center py-5"><i class="bi bi-camera display-5 text-gold"></i><p class="mt-3"><?= e(__('blog.insp_none')) ?></p></div>
        <?php else: ?>
            <div class="insp-grid">
                <?php foreach ($photos as $ph): ?>
                    <figure class="insp-tile">
                        <a href="<?= e(route('review.photo', ['id' => (int) $ph['id'], 'variant' => 'full'])) ?>" target="_blank" rel="noopener"><img src="<?= e(route('review.photo', ['id' => (int) $ph['id'], 'variant' => 'thumb'])) ?>" alt="<?= e(__('reviews.photo_by', ['name' => $ph['author_name']])) ?>" loading="lazy"></a>
                        <figcaption>
                            <?= $this->insert('storefront/partials/stars', ['rating' => (float) $ph['rating']]) ?>
                            <span class="d-block small mt-1" dir="auto">« <?= e(mb_strimwidth((string) $ph['body'], 0, 110, '…')) ?> »</span>
                            <span class="d-block small text-muted-bwa"><?= e((string) $ph['author_name']) ?><?= $ph['author_city'] ? ' · ' . e((string) $ph['author_city']) : '' ?></span>
                            <a class="small" href="<?= e(route('product.show', ['slug' => $ph['slug']])) ?>"><?= e((string) $ph['title']) ?> <i class="bi bi-arrow-<?= is_rtl() ? 'left' : 'right' ?>"></i></a>
                        </figcaption>
                    </figure>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        <?php if ($posts !== []): ?>
            <div class="mt-5"><?= $this->insert('storefront/partials/section_head', ['title' => __('blog.cat_inspiration')]) ?>
                <div class="post-grid"><?php foreach (array_slice($posts, 0, 3) as $post): ?><?= $this->insert('storefront/blog/_card', ['post' => $post]) ?><?php endforeach; ?></div></div>
        <?php endif; ?>
    </div>
</section>
