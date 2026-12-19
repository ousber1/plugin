<?php defined('APP') || exit;
$u = App\Auth::user();
$path = '/' . trim(substr((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), strlen(base_path())), '/');
$menu = array_filter(App\Settings::lines('nav_menu'), static fn($m) => $m[0] !== '');
$foot = [];
foreach (App\Settings::lines('footer_menu', 3) as [$col, $label, $href]) {
    if ($col !== '' && $label !== '') {
        $foot[$col][] = [$label, $href];
    }
}
$social = array_filter(['Facebook' => setting('social_facebook'), 'Instagram' => setting('social_instagram'), 'X' => setting('social_x'), 'YouTube' => setting('social_youtube'), 'TikTok' => setting('social_tiktok'), 'Telegram' => setting('telegram_url')]);
$overlay = !empty($overlay);
$floating = setting('header_style', 'floating') === 'floating';
$isActive = static function (string $href) use ($path): bool {
    $p = (string) parse_url($href, PHP_URL_PATH);
    if ($p === '' || str_contains($href, '#')) {
        return false;
    }
    $p = '/' . trim($p, '/');
    return $p === '/' ? $path === '/' : ($path === $p || str_starts_with($path, $p . '/'));
};
?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/../partials/head.php'; ?>
    <link rel="stylesheet" href="<?= e(asset('css/site.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/sections.css')) ?>">
    <?php include __DIR__ . '/../partials/theme.php'; ?>
</head>
<body class="site<?= $overlay ? ' over-hero' : '' ?><?= $floating ? ' hdr-floating' : ' hdr-solid' ?><?= !empty($editor) ? ' in-editor' : '' ?>">
<a class="skip" href="#main">Skip to content</a>
<?php if (setting('announce_on') === '1' && trim((string) setting('announce_text')) !== '') : $an = (string) setting('announce_url'); ?>
<div class="announce" style="--an:<?= e(preg_match('/^#[0-9a-fA-F]{6}$/', (string) setting('announce_color')) ? setting('announce_color') : '#7c5cff') ?>">
    <?php if ($an !== '') : ?><a href="<?= e(App\Builder::href(App\Builder::safeUrl($an))) ?>"><?= e(setting('announce_text')) ?> <span aria-hidden="true">→</span></a><?php else : ?><span><?= e(setting('announce_text')) ?></span><?php endif; ?>
</div>
<?php endif; ?>
<header class="site-header" data-header>
    <div class="wrap header-row">
        <?php include __DIR__ . '/../partials/brand.php'; ?>
        <button class="nav-toggle" type="button" aria-label="Menu" aria-expanded="false" data-nav-toggle><span></span><span></span><span></span></button>
        <nav class="site-nav" aria-label="Main" data-nav>
            <span class="nav-links">
            <?php foreach ($menu as [$label, $href]) : ?>
                <a href="<?= e(App\Builder::href(App\Builder::safeUrl($href))) ?>"<?= $isActive($href) ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
            <?php endforeach; ?>
            </span>
            <span class="nav-cta">
                <?php if ($u) : ?>
                    <a class="btn btn-primary btn-sm" href="<?= e(url($u['role'] === 'admin' ? 'admin' : 'account')) ?>">My dashboard</a>
                <?php else : ?>
                    <a class="nav-signin" href="<?= e(url('login')) ?>">Sign in</a>
                    <?php if (setting('header_cta_text') !== '') : ?><a class="btn btn-primary btn-sm" href="<?= e(App\Builder::href(App\Builder::safeUrl((string) setting('header_cta_url')))) ?>"><?= e(setting('header_cta_text')) ?> <span aria-hidden="true">→</span></a><?php endif; ?>
                <?php endif; ?>
            </span>
        </nav>
    </div>
</header>
<main id="main">
    <div class="wrap flash-wrap"><?php include __DIR__ . '/../partials/flash.php'; ?></div>
    <?= $content ?>
</main>
<footer class="site-footer">
    <div class="wrap footer-grid" style="--cols:<?= count($foot) ?>">
        <div class="footer-about">
            <?php include __DIR__ . '/../partials/brand.php'; ?>
            <p class="muted"><?= e(setting('footer_about') ?: setting('tagline')) ?></p>
            <p class="pay-badges" aria-label="Accepted payments"><span>₿ Bitcoin</span><span>₮ USDT</span><span>Ξ Ethereum</span><span>Ł Litecoin</span></p>
            <?php if ($social) : ?><p class="social"><?php foreach ($social as $n => $href) : ?><a href="<?= e(App\Builder::safeUrl((string) $href)) ?>" rel="noopener" target="_blank"><?= e($n) ?></a><?php endforeach; ?></p><?php endif; ?>
        </div>
        <?php foreach ($foot as $col => $links) : ?>
        <nav aria-label="<?= e($col) ?>"><strong><?= e($col) ?></strong><?php foreach ($links as [$label, $href]) : ?><a href="<?= e(App\Builder::href(App\Builder::safeUrl($href))) ?>"><?= e($label) ?></a><?php endforeach; ?></nav>
        <?php endforeach; ?>
    </div>
    <div class="wrap footer-bottom muted">© <?= gmdate('Y') ?> <?= e(setting('site_name')) ?>. All rights reserved.</div>
</footer>
<?php if (setting('chat_on', '1') === '1' && setting('chat_url') !== '' && empty($editor)) : ?>
<div class="chat-fab" data-chat>
    <?php if (setting('chat_text') !== '') : ?><span class="chat-bubble" data-chat-bubble><?= e(setting('chat_text')) ?><button type="button" aria-label="Close" data-chat-close>×</button></span><?php endif; ?>
    <a class="chat-btn" href="<?= e(App\Builder::href(App\Builder::safeUrl((string) setting('chat_url')))) ?>" aria-label="<?= e(setting('chat_text') ?: 'Contact support') ?>"><?= icon('chat', 24) ?></a>
</div>
<?php endif; ?>
<script src="<?= e(asset('js/app.js')) ?>" defer></script>
<?php include __DIR__ . '/../partials/ux.php'; ?>
<?php include __DIR__ . '/../partials/beacon.php'; ?>
<?php if (empty($editor) && (string) setting('body_code') !== '') : ?><?= App\Ux::consentRequired() ? '<template data-consent>' . setting('body_code') . '</template>' : (string) setting('body_code') ?><?php endif; ?>
</body>
</html>
