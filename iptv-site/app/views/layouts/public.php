<?php defined('APP') || exit; $u = App\Auth::user(); $path = '/' . trim(substr((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), strlen(base_path())), '/'); ?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/../partials/head.php'; ?>
    <link rel="stylesheet" href="<?= e(asset('css/site.css')) ?>">
</head>
<body class="site">
<a class="skip" href="#main">Skip to content</a>
<header class="site-header">
    <div class="wrap header-row">
        <?php include __DIR__ . '/../partials/brand.php'; ?>
        <button class="nav-toggle" type="button" aria-label="Menu" aria-expanded="false" data-nav-toggle><span></span><span></span><span></span></button>
        <nav class="site-nav" aria-label="Main" data-nav>
            <?php foreach (['/' => 'Home', '/pricing' => 'Pricing', '/features' => 'Features', '/devices' => 'Devices', '/faq' => 'FAQ', '/blog' => 'Blog', '/contact' => 'Contact'] as $href => $label) : ?>
                <a href="<?= e(url(ltrim($href, '/'))) ?>"<?= ($path === $href || ($href !== '/' && str_starts_with($path, $href))) ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
            <?php endforeach; ?>
            <span class="nav-cta">
                <?php if ($u) : ?>
                    <a class="btn btn-primary btn-sm" href="<?= e(url($u['role'] === 'admin' ? 'admin' : 'account')) ?>">My dashboard</a>
                <?php else : ?>
                    <a class="btn btn-ghost btn-sm" href="<?= e(url('login')) ?>">Sign in</a>
                    <a class="btn btn-primary btn-sm" href="<?= e(url('register')) ?>">Get started</a>
                <?php endif; ?>
            </span>
        </nav>
    </div>
</header>
<main id="main">
    <div class="wrap"><?php include __DIR__ . '/../partials/flash.php'; ?></div>
    <?= $content ?>
</main>
<footer class="site-footer">
    <div class="wrap footer-grid">
        <div>
            <?php include __DIR__ . '/../partials/brand.php'; ?>
            <p class="muted"><?= e(setting('tagline')) ?></p>
            <p class="pay-badges" aria-label="Accepted payments"><span>₿ Bitcoin</span><span>₮ USDT</span><span>Ξ Ethereum</span><span>Ł Litecoin</span></p>
        </div>
        <nav aria-label="Product"><strong>Product</strong><a href="<?= e(url('pricing')) ?>">Pricing</a><a href="<?= e(url('features')) ?>">Features</a><a href="<?= e(url('devices')) ?>">Devices</a><a href="<?= e(url('blog')) ?>">Blog</a></nav>
        <nav aria-label="Support"><strong>Support</strong><a href="<?= e(url('faq')) ?>">FAQ</a><a href="<?= e(url('contact')) ?>">Contact</a><a href="<?= e(url('account')) ?>">My account</a><?php if (setting('telegram_url')) : ?><a href="<?= e(setting('telegram_url')) ?>" rel="noopener" target="_blank">Telegram</a><?php endif; ?></nav>
        <nav aria-label="Legal"><strong>Legal</strong><a href="<?= e(url('terms')) ?>">Terms of Service</a><a href="<?= e(url('privacy')) ?>">Privacy Policy</a><a href="<?= e(url('refund-policy')) ?>">Refund Policy</a><a href="<?= e(url('about')) ?>">About us</a></nav>
    </div>
    <div class="wrap footer-bottom muted">© <?= gmdate('Y') ?> <?= e(setting('site_name')) ?>. All rights reserved.</div>
</footer>
<script src="<?= e(asset('js/app.js')) ?>" defer></script>
</body>
</html>
