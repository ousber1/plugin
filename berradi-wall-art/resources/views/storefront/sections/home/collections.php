<?php
/** Home section: 4. Collections. Loads its own data so it can be placed anywhere by the page builder. */
$router = app()->router();
$collections = \App\Services\CatalogService::collections(true, 4);
?>
<?php if ($collections !== []): ?>
    <section class="section bg-white border-top border-bottom">
        <div class="container">
            <?= $this->insert('storefront/partials/section_head', ['eyebrow' => __('collections.eyebrow'), 'title' => __('home.collections_title'), 'link' => route('collections.index')]) ?>
            <div class="row g-4">
                <?php $featuredFirst = count($collections) === 3; // 6 + 3 + 3 fills one row; otherwise equal tiles ?>
                <?php foreach ($collections as $i => $c): ?>
                    <?php $big = $featuredFirst && $i === 0; ?>
                    <div class="col-6 <?= $big ? 'col-lg-6' : 'col-lg-' . (count($collections) >= 4 ? 3 : (count($collections) === 3 ? 3 : 12 / max(1, count($collections)))) ?>"><?= $this->insert('storefront/partials/collection_tile', ['c' => $c, 'large' => $big]) ?></div>
                <?php endforeach; ?>
            </div>
        </div>
    </section>
<?php endif; ?>
