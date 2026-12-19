<?php defined('APP') || exit; ?>
<meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <?= App\Seo::head() ?>
    <link rel="stylesheet" href="<?= e(asset('css/base.css')) ?>">
    <link rel="icon" href="<?= e(asset('img/favicon.svg')) ?>" type="image/svg+xml">
    <meta name="theme-color" content="#0a0e17">
    <style>:root{--accent:<?= e(setting('accent', '#3b82f6')) ?>;--gold:<?= e(setting('gold', '#e7b85b')) ?>}</style>
<?php if ($ga = (string) setting('analytics_id')) : $gate = App\Ux::consentRequired(); ?>
    <?= $gate ? '<template data-consent>' : '' ?><script async src="https://www.googletagmanager.com/gtag/js?id=<?= e($ga) ?>"></script>
    <script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments)}gtag('js',new Date());gtag('config',<?= json_encode($ga) ?>);</script><?= $gate ? '</template>' : '' ?>
<?php endif; ?>
