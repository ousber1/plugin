<?php
/**
 * v3.5 every occasion (or every recipient) that has products: "Voir toute la sélection" of the menus.
 * Vars: $type, $route, $tags, $images (tag id → product picture), $title, $intro, $crumbs, $seo.
 */
$this->layout('layouts/storefront', ['seo' => $seo]);
$T = \App\Services\Catalog\Tags::class;
?>
<section class="page-hero">
    <div class="container position-relative">
        <?= $this->insert('storefront/partials/breadcrumbs', ['crumbs' => $crumbs]) ?>
        <h1 class="page-title mt-4"><?= e($title) ?></h1>
        <p class="page-lead"><?= e($intro) ?></p>
    </div>
</section>
<section class="section-sm pt-4">
    <div class="container">
        <?php if ($tags === []): ?>
            <p class="text-muted-bwa"><?= e(__('shop.empty')) ?></p>
        <?php else: ?>
            <div class="tag-index" data-tag-index="<?= e($type) ?>">
                <?php foreach ($tags as $t): $img = $images[$t['id']] ?? null; ?>
                    <a class="tag-card" href="<?= e(route($route, ['slug' => $t['slug']])) ?>">
                        <span class="tag-card-img">
                            <?php if ($img !== null): ?><img src="<?= e(upload_url($img)) ?>" alt="" loading="lazy">
                            <?php else: ?><i class="bi bi-<?= e((string) ($t['icon'] ?: 'gift')) ?>" aria-hidden="true"></i><?php endif; ?>
                        </span>
                        <span class="tag-card-body">
                            <strong><?= e($T::label($type, $t)) ?></strong>
                            <small><?= e(__('gifts.n_products', ['count' => $t['product_count']])) ?></small>
                        </span>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</section>
