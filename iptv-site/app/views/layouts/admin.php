<?php defined('APP') || exit; require_once __DIR__ . '/../partials/icon.php';
$nav = [
    'Overview' => [
        'dashboard' => ['admin', 'Dashboard', 'home', 0], 'analytics' => ['admin/analytics', 'Visitor analytics', 'eye', 0], 'stats' => ['admin/stats', 'Visitor log & heatmaps', 'users', 0], 'reports' => ['admin/reports', 'Sales reports', 'chart', 0],
    ],
    'SEO & growth' => [
        'seo' => ['admin/seo', 'SEO dashboard', 'star', 0], 'seo-meta' => ['admin/seo/meta', 'Titles & meta', 'doc', 0], 'searchconsole' => ['admin/seo/search', 'Search Console', 'globe', 0],
        'redirects' => ['admin/seo/redirects', 'Redirects & 404', 'refresh', $counts['notfound'] ?? 0], 'seo-links' => ['admin/seo/links', 'Broken links', 'external', 0], 'seo-settings' => ['admin/seo/settings', 'SEO settings', 'cog', 0],
        'speed' => ['admin/speed', 'Speed & optimization', 'bolt', 0], 'ux' => ['admin/ux', 'User experience', 'sparkle', 0],
    ],
    'Sales' => [
        'orders' => ['admin/orders', 'Orders', 'receipt', $counts['orders']], 'customers' => ['admin/customers', 'Customers', 'users', 0], 'subscriptions' => ['admin/subscriptions', 'Subscriptions', 'tv', 0],
        'jobs' => ['admin/jobs', 'Activation queue', 'queue', $counts['jobs']], 'plans' => ['admin/plans', 'Plans & Prices', 'card', 0], 'coupons' => ['admin/coupons', 'Promo codes', 'gift', 0], 'gifts' => ['admin/gifts', 'Gift codes', 'heart', 0],
        'messages' => ['admin/messages', 'Support tickets', 'support', $counts['messages']],
    ],
    'Website' => [
        'pages' => ['admin/pages', 'Pages & builder', 'grid', 0], 'appearance' => ['admin/settings?tab=appearance', 'Appearance & menus', 'star', 0], 'media' => ['admin/media', 'Media library', 'box', 0],
        'posts' => ['admin/posts', 'Blog (SEO)', 'doc', 0], 'portal' => ['admin/portal', 'Customer portal', 'users', 0],
    ],
    'System' => [
        'settings' => ['admin/settings', 'Settings', 'cog', 0], 'audit' => ['admin/audit', 'Audit log', 'shield', 0], 'system' => ['admin/system', 'System status', 'monitor', 0],
    ],
];
if ($active === 'settings' && ($tab ?? '') === 'appearance') {
    $active = 'appearance';
}
?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/../partials/head.php'; ?>
    <link rel="stylesheet" href="<?= e(asset('css/admin.css')) ?>">
</head>
<body class="adm" data-app>
<aside class="a-side">
    <div class="a-brand"><?php include __DIR__ . '/../partials/brand.php'; ?></div>
    <nav>
        <?php foreach ($nav as $group => $items) : ?>
            <p class="a-group"><?= e($group) ?></p>
            <?php foreach ($items as $k => [$href, $label, $ic, $badge]) : ?>
                <a href="<?= e(url($href)) ?>" class="a-link<?= $k === $active ? ' current' : '' ?>"<?= $k === $active ? ' aria-current="page"' : '' ?>><?= icon($ic, 19) ?><span><?= e($label) ?></span><?php if ($badge) : ?><b class="badge"><?= (int) $badge ?></b><?php endif; ?></a>
            <?php endforeach; ?>
        <?php endforeach; ?>
    </nav>
</aside>
<div class="a-body">
    <header class="a-top">
        <button class="icon-btn burger" type="button" data-sidebar-toggle aria-label="Menu"><?= icon('menu') ?></button>
        <form class="a-search" method="get" action="<?= e(url('admin/orders')) ?>"><input type="search" name="q" placeholder="Search orders, customers, TXID…" aria-label="Search"></form>
        <a class="btn btn-primary btn-sm" href="<?= e(url('')) ?>" target="_blank" rel="noopener">View site <?= icon('external', 16) ?></a>
        <div class="a-user"><span class="avatar"><?= e(strtoupper(mb_substr((string) $user['name'], 0, 1))) ?></span><span><strong><?= e($user['name']) ?></strong><small>Administrator</small></span>
            <form method="post" action="<?= e(url('logout')) ?>"><?= App\Csrf::field() ?><button class="icon-btn" aria-label="Sign out"><?= icon('logout', 18) ?></button></form></div>
    </header>
    <main class="a-main" id="main">
        <?php if (setting('maint_on', '0') === '1') : ?><div class="a-alert warn">Maintenance mode is on — visitors see the maintenance page. <a href="<?= e(url('admin/ux?tab=maint')) ?>">Turn it off</a></div><?php endif; ?>
        <?php include __DIR__ . '/../partials/flash.php'; ?>
        <?= $content ?>
    </main>
</div>
<div class="scrim" data-sidebar-close hidden></div>
<script src="<?= e(asset('js/app.js')) ?>" defer></script>
</body>
</html>
