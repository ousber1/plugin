<?php
/** Home section: 10. Gallery of customer installations (published with consent). Loads its own data so it can be placed anywhere by the page builder. */
$router = app()->router();
$gallery = \App\Services\CatalogService::gallery(8);
?>
<?php if ($gallery !== []): ?>
    <section class="section bg-white border-top border-bottom">
        <div class="container">
            <?= $this->insert('storefront/partials/section_head', ['eyebrow' => __('home.gallery_eyebrow'), 'title' => __('home.gallery_title'), 'center' => true]) ?>
            <div class="gallery-masonry">
                <?php foreach ($gallery as $g): ?>
                    <figure class="gallery-item">
                        <img src="<?= e(upload_url($g['image'])) ?>" alt="<?= e($g['title'] ?? '') ?>" loading="lazy">
                        <?php if (!empty($g['title']) || !empty($g['city'])): ?><figcaption><?= e(trim(($g['title'] ?? '') . ($g['city'] ? ' · ' . $g['city'] : ''), ' ·')) ?></figcaption><?php endif; ?>
                    </figure>
                <?php endforeach; ?>
            </div>
        </div>
    </section>
<?php endif; ?>
