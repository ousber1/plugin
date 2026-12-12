<!doctype html>
<html lang="<?= e(locale()) ?>" dir="<?= e(is_rtl() ? 'rtl' : 'ltr') ?>">
<head>
    <?= $this->insert('partials/head', ['seo' => $seo ?? null, 'title' => $title ?? '', 'metaDescription' => $metaDescription ?? null, 'noindex' => $noindex ?? false, 'storefront' => true]) ?>
    <?= $this->section('head') ?>
</head>
<?php $adminBar = \App\Services\AdminBar::visible($__data ?? []); ?>
<body class="d-flex flex-column min-vh-100 <?= e(\App\Core\App::instance()->isInstalled() ? \App\Services\Theme::bodyClass() : '') ?><?= !empty($pagePreview) ? ' pb-preview' : '' ?><?= $adminBar ? ' has-adminbar' : '' ?><?= \App\Core\App::instance()->isInstalled() && empty($pagePreview) ? e(\App\Services\Marketing\Widgets::bodyClass()) : '' ?>">
    <?php if ($adminBar): ?><?= $this->insert('partials/admin_bar', ['vars' => $__data]) ?><?php endif; ?>
    <a class="visually-hidden-focusable position-absolute p-2 bg-white" href="#main"><?= e(__('common.skip_to_content')) ?></a>
    <?= $this->insert('partials/storefront_header') ?>
    <?php if (empty($pagePreview)): ?><?= $this->insert('storefront/partials/occasion_strip') ?><?php endif; ?>
    <?php if (empty($pagePreview) && \App\Services\Marketing\Widgets::on('category_chips')): ?><?= $this->insert('partials/category_chips') ?><?php endif; ?>
    <?= $this->insert('partials/alerts') ?>
    <main id="main" class="flex-grow-1">
        <?= $this->section('content') ?>
    </main>
    <?= $this->insert('partials/storefront_footer', ['pagePreview' => $pagePreview ?? false]) ?>
    <?php $tracking = empty($pagePreview) ? \App\Services\Tracking\TrackingService::pageConfig() : null; // never track the staff preview ?>
    <?php if ($tracking !== null): ?>
        <script type="application/json" id="bwa-tracking"><?= json_encode($tracking, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
        <?php if ($tracking['consentRequired']): ?><?= $this->insert('partials/consent_banner') ?><?php endif; ?>
    <?php endif; ?>
    <?php if (app()->router()->has('compare.index')): ?>
        <div class="compare-bar" data-compare-bar data-url="<?= e(route('compare.index')) ?>" data-max="4" data-full="<?= e(__('wish.compare_full')) ?>" hidden>
            <i class="bi bi-layout-three-columns"></i><span data-compare-text data-one="<?= e(__('wish.compare_bar_one')) ?>" data-many="<?= e(__('wish.compare_bar')) ?>"></span>
            <a class="btn btn-gold btn-sm" href="#" data-compare-go><?= e(__('wish.compare_go')) ?></a>
            <button type="button" class="btn btn-link btn-sm text-white" data-compare-clear><?= e(__('wish.compare_clear')) ?></button>
        </div>
    <?php endif; ?>
    <script src="<?= e(asset('vendor/bootstrap/bootstrap.bundle.min.js')) ?>"></script>
    <script src="<?= e(asset('js/app.js')) ?>"></script>
    <script src="<?= e(asset('js/storefront.js')) ?>"></script>
    <script src="<?= e(asset('js/checkout.js')) ?>"></script>
    <?php if ($tracking !== null): ?><script src="<?= e(asset('js/tracking.js')) ?>"></script><?php endif; ?>
    <?= $this->section('scripts') ?>
    <?php if (!empty($pagePreview)): ?><script src="<?= e(asset('js/page-preview.js')) ?>"></script><?php endif; ?>
</body>
</html>
