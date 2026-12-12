<?php
/** Home section: 3. Custom photo wall art. Loads its own data so it can be placed anywhere by the page builder. */
$router = app()->router();
$builderUrl = $router->has('builder.index') ? route('builder.index') : null;
$waCustom = whatsapp_link(null, __('home.whatsapp_custom_message'));
$customCta = $builderUrl ?? ($waCustom !== '' ? $waCustom : route('page.contact'));
$arrow = is_rtl() ? 'left' : 'right';
?>
<section class="section custom-section">
    <div class="container">
        <div class="row align-items-center g-4 g-lg-5">
            <div class="col-lg-6 order-lg-2">
                <span class="eyebrow"><?= e(__('home.custom_eyebrow')) ?></span>
                <h2 class="section-title mt-2"><?= e(__('home.custom_title')) ?></h2>
                <hr class="gold-rule">
                <p class="text-muted-bwa mb-4"><?= e(__('home.custom_text')) ?></p>
                <ul class="check-list mb-5">
                    <?php foreach ([1, 2, 3, 4] as $i): ?><li><i class="bi bi-check2"></i><?= e(__('home.custom_point_' . $i)) ?></li><?php endforeach; ?>
                </ul>
                <a href="<?= e($customCta) ?>" class="btn btn-bwa btn-lg" <?= $builderUrl ? '' : 'target="_blank" rel="noopener"' ?>>
                    <?= $builderUrl ? e(__('home.custom_cta')) : '<i class="bi bi-whatsapp me-2"></i>' . e(__('home.custom_cta_whatsapp')) ?>
                </a>
            </div>
            <div class="col-lg-6 order-lg-1">
                <div class="photo-to-art" aria-hidden="true">
                    <div class="pta-photo"><i class="bi bi-camera"></i><span><?= e(__('home.your_photo')) ?></span></div>
                    <div class="pta-arrow"><i class="bi bi-arrow-<?= $arrow ?>"></i></div>
                    <div class="pta-canvas"><span><?= e(__('home.your_art')) ?></span></div>
                </div>
            </div>
        </div>
    </div>
</section>
