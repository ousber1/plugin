<?php defined('APP') || exit; require_once __DIR__ . '/../partials/icon.php';
$nav = ['account' => ['Dashboard', 'play'], 'account/subscriptions' => ['My Accounts', 'users'], 'account/devices' => ['Apps & Guides', 'grid'], 'account/plans' => ['Plans & Billing', 'card'], 'account/orders' => ['Transactions', 'receipt'], 'account/referrals' => ['Referrals & Gifts', 'gift'], 'account/support' => ['Support', 'support']];
$key = ['dashboard' => 'account', 'subscriptions' => 'account/subscriptions', 'devices' => 'account/devices', 'pricing' => 'account/plans', 'orders' => 'account/orders', 'referrals' => 'account/referrals', 'support' => 'account/support', 'profile' => ''][$active] ?? '';
$parts = preg_split('/\s+/', trim((string) $user['name'])) ?: [];
$initials = strtoupper(mb_substr($parts[0] ?? 'U', 0, 1) . (count($parts) > 1 ? mb_substr((string) end($parts), 0, 1) : ''));
$P = App\Portal::all();
$refDays = (int) setting('referral_days', '30');
?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/../partials/head.php'; ?>
    <script>try{var t=localStorage.getItem('portal_theme');if(t==='light'||t==='dark')document.documentElement.setAttribute('data-theme',t)}catch(e){}</script>
    <link rel="stylesheet" href="<?= e(asset('css/site.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/portal.css')) ?>">
</head>
<body class="app portal" data-app>
<header class="topbar">
    <button class="icon-btn burger-all" type="button" data-side-collapse aria-label="Toggle menu"><?= icon('menu') ?></button>
    <?php include __DIR__ . '/../partials/brand.php'; ?>
    <div class="top-actions">
        <button class="icon-btn ghost" type="button" data-theme-toggle aria-label="Switch light or dark theme"><span class="t-sun"><?= icon('sun') ?></span><span class="t-moon"><?= icon('moon') ?></span></button>
        <div class="pop">
            <button class="icon-btn ghost" type="button" data-pop aria-label="Notifications"><?= icon('bell') ?><?php if ($unread) : ?><span class="dot"><?= (int) $unread ?></span><?php endif; ?></button>
            <div class="pop-panel" hidden>
                <div class="pop-head"><strong>Notifications</strong><?php if ($unread) : ?><form method="post" action="<?= e(url('account/notifications/read')) ?>"><?= App\Csrf::field() ?><button class="link">Mark all read</button></form><?php endif; ?></div>
                <?php if (!$notes) : ?><p class="muted pad">You are all caught up.</p><?php endif; ?>
                <?php foreach ($notes as $n) : ?><div class="note<?= $n['read_at'] ? '' : ' unread' ?>"><strong><?= e($n['title']) ?></strong><span><?= e($n['body']) ?></span><time><?= e(fmt_date($n['created_at'], true)) ?></time></div><?php endforeach; ?>
            </div>
        </div>
        <div class="pop">
            <button class="user-chip" type="button" data-pop><span class="avatar sm"><?= e($initials) ?></span><span class="uname"><?= e($user['name']) ?></span><?= icon('chevron', 16) ?></button>
            <div class="pop-panel menu" hidden>
                <div class="menu-who"><strong><?= e($user['name']) ?></strong><small><?= e($user['email']) ?></small></div>
                <a href="<?= e(url('account/profile')) ?>"><?= icon('user', 18) ?> Profile</a>
                <a href="<?= e(url('account/orders')) ?>"><?= icon('receipt', 18) ?> Transactions</a>
                <?php if ($user['role'] === 'admin') : ?><a href="<?= e(url('admin')) ?>"><?= icon('cog', 18) ?> Admin panel</a><?php endif; ?>
                <form method="post" action="<?= e(url('logout')) ?>"><?= App\Csrf::field() ?><button><?= icon('logout', 18) ?> Sign out</button></form>
            </div>
        </div>
    </div>
</header>
<div class="body">
    <aside class="sidebar" id="portal-sidebar">
        <nav aria-label="Account">
            <?php foreach ($nav as $href => [$label, $ic]) : ?>
                <a href="<?= e(url($href)) ?>" class="side-link<?= $href === $key ? ' current' : '' ?>"<?= $href === $key ? ' aria-current="page"' : '' ?> title="<?= e($label) ?>"><?= icon($ic, 19) ?><span><?= e($label) ?></span></a>
            <?php endforeach; ?>
        </nav>
        <div class="side-cards">
            <?php if ($P['sidebar_ref_on'] === '1' && $refDays > 0) : ?>
            <div class="side-ref">
                <span class="side-ref-ic"><?= icon('gift', 20) ?></span>
                <strong>Get <em><?= $refDays ?> FREE</em> Days</strong>
                <small>for every referred friend</small>
                <a class="btn btn-gold btn-block btn-sm" href="<?= e(url('account/referrals')) ?>">Refer a friend</a>
            </div>
            <?php endif; ?>
            <?php if ($P['sidebar_gift_on'] === '1') : ?>
            <a class="side-gift" href="<?= e(url('account/plans?gift=1')) ?>"><span><?= icon('heart', 18) ?></span><div><strong>Gift a Subscription</strong><small>Buy for someone special</small></div></a>
            <?php endif; ?>
        </div>
    </aside>
    <div class="scrim" data-sidebar-close hidden></div>
    <main class="main" id="main"><div class="container portal-wrap">
        <?php include __DIR__ . '/../partials/flash.php'; ?>
        <?= $content ?>
    </div></main>
</div>
<div class="chat-dock">
    <span class="chat-hint" data-chat-hint hidden>Questions? We're here. <button type="button" aria-label="Hide" data-chat-hide><?= icon('x', 14) ?></button></span>
    <a class="chat-fab" href="<?= e(url('account/support?new=1')) ?>" aria-label="Contact support"><?= icon('chat', 24) ?></a>
</div>
<?php if ($active === 'devices') : ?><script src="<?= e(asset('vendor/qrcode-generator.js')) ?>" defer></script><?php endif; ?>
<script src="<?= e(asset('js/app.js')) ?>" defer></script>
<script src="<?= e(asset('js/portal.js')) ?>" defer></script>
</body>
</html>
