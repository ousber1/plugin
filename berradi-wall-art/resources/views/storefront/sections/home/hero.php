<?php
/** Home section: 1-2. Hero. Loads its own data so it can be placed anywhere by the page builder. */
$router = app()->router();
$heroBanners = \App\Services\CatalogService::banners('hero', 3);
$builderUrl = $router->has('builder.index') ? route('builder.index') : null;
$waCustom = whatsapp_link(null, __('home.whatsapp_custom_message'));
$customCta = $builderUrl ?? ($waCustom !== '' ? $waCustom : route('page.contact'));
?>
<?php if ($heroBanners !== []): ?>
    <section class="hero hero-banners">
        <div id="heroCarousel" class="carousel slide carousel-fade w-100" data-bs-ride="carousel" data-bs-interval="7000">
            <div class="carousel-inner">
                <?php foreach ($heroBanners as $i => $b): ?>
                    <div class="carousel-item<?= $i === 0 ? ' active' : '' ?>">
                        <?php if (!empty($b['image'])): ?>
                            <picture>
                                <?php if (!empty($b['mobile_image'])): ?><source media="(max-width: 767px)" srcset="<?= e(upload_url($b['mobile_image'])) ?>"><?php endif; ?>
                                <img class="hero-bg" src="<?= e(upload_url($b['image'])) ?>" alt="" <?= $i === 0 ? 'fetchpriority="high"' : 'loading="lazy"' ?>>
                            </picture>
                        <?php endif; ?>
                        <div class="container hero-content">
                            <span class="eyebrow text-gold"><?= e(__('home.hero_eyebrow')) ?></span>
                            <?php if ($i === 0): ?><h1 class="mt-3 mb-4"><?= e($b['title']) ?></h1><?php else: ?><p class="h1 mt-3 mb-4"><?= e($b['title']) ?></p><?php endif; ?>
                            <?php if (!empty($b['subtitle'])): ?><p class="lead mb-5"><?= e($b['subtitle']) ?></p><?php endif; ?>
                            <?php if (!empty($b['link_url'])): ?><a href="<?= e($b['link_url']) ?>" class="btn btn-gold btn-lg"><?= e($b['button_text'] ?: __('home.discover')) ?></a><?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
            <?php if (count($heroBanners) > 1): ?>
                <div class="carousel-indicators">
                    <?php foreach ($heroBanners as $i => $b): ?><button type="button" data-bs-target="#heroCarousel" data-bs-slide-to="<?= $i ?>" class="<?= $i === 0 ? 'active' : '' ?>" aria-label="<?= $i + 1 ?>"></button><?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </section>
<?php else: ?>
    <section class="hero">
        <div class="container position-relative">
            <div class="row align-items-center g-4 g-lg-5">
                <div class="col-lg-6">
                    <span class="eyebrow text-gold"><?= e(__('home.hero_eyebrow')) ?></span>
                    <h1 class="mt-3 mb-4"><?= __('home.hero_title_html') ?></h1>
                    <p class="lead mb-5"><?= e(__('home.hero_lead')) ?></p>
                    <div class="d-flex flex-wrap gap-3">
                        <a href="<?= e($customCta) ?>" class="btn btn-gold btn-lg" <?= $builderUrl ? '' : 'target="_blank" rel="noopener"' ?>><?= e(__('home.cta_create')) ?></a>
                        <a href="<?= e(route('shop.index')) ?>" class="btn btn-outline-light-bwa btn-lg"><?= e(__('home.cta_shop')) ?></a>
                    </div>
                </div>
                <div class="col-lg-6">
                    <div class="hero-frame" aria-hidden="true">
                        <span class="frame-caption"><?= e(__('home.frame_caption')) ?></span>
                    </div>
                </div>
            </div>
        </div>
    </section>
<?php endif; ?>
