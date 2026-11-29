<?php
/** Home section: 8. How it works. Loads its own data so it can be placed anywhere by the page builder. */
$router = app()->router();
?>
<section class="section bg-white border-top border-bottom">
    <div class="container">
        <?= $this->insert('storefront/partials/section_head', ['eyebrow' => __('home.how_eyebrow'), 'title' => __('home.how_title'), 'center' => true]) ?>
        <div class="row g-4">
            <?php foreach ([1, 2, 3, 4] as $i): ?>
                <div class="col-sm-6 col-lg-3">
                    <div class="step-card">
                        <div class="step-number"><?= $i ?></div>
                        <h3 class="h5"><?= e(__('home.how_' . $i . '_title')) ?></h3>
                        <p class="text-muted-bwa small mb-0"><?= e(__('home.how_' . $i . '_text')) ?></p>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>
