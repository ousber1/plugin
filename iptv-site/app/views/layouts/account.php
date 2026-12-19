<?php defined('APP') || exit; require_once __DIR__ . '/../partials/icon.php';
$nav = ['account' => ['Dashboard', 'play'], 'account/subscriptions' => ['My Subscriptions', 'users'], 'account/devices' => ['Apps & Guides', 'grid'], 'account/plans' => ['Plans & Billing', 'card'], 'account/orders' => ['Transactions', 'receipt'], 'account/referrals' => ['Referrals', 'gift'], 'account/support' => ['Support', 'support']];
$key = ['dashboard' => 'account', 'subscriptions' => 'account/subscriptions', 'devices' => 'account/devices', 'pricing' => 'account/plans', 'orders' => 'account/orders', 'referrals' => 'account/referrals', 'support' => 'account/support', 'profile' => ''][$active] ?? '';
$initials = strtoupper(mb_substr((string) $user['name'], 0, 1) ?: 'U');
?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/../partials/head.php'; ?>
    <link rel="stylesheet" href="<?= e(asset('css/site.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
</head>
<body class="app" data-app>
<header class="topbar">
    <button class="icon-btn burger" type="button" data-sidebar-toggle aria-label="Menu"><?= icon('menu') ?></button>
    <?php include __DIR__ . '/../partials/brand.php'; ?>
    <div class="top-actions">
        <div class="pop">
            <button class="icon-btn" type="button" data-pop aria-label="Notifications"><?= icon('bell') ?><?php if ($unread) : ?><span class="dot"><?= (int) $unread ?></span><?php endif; ?></button>
            <div class="pop-panel" hidden>
                <div class="pop-head"><strong>Notifications</strong><?php if ($unread) : ?><form method="post" action="<?= e(url('account/notifications/read')) ?>"><?= App\Csrf::field() ?><button class="link">Mark all read</button></form><?php endif; ?></div>
                <?php if (!$notes) : ?><p class="muted pad">You are all caught up.</p><?php endif; ?>
                <?php foreach ($notes as $n) : ?><div class="note<?= $n['read_at'] ? '' : ' unread' ?>"><strong><?= e($n['title']) ?></strong><span><?= e($n['body']) ?></span><time><?= e(fmt_date($n['created_at'], true)) ?></time></div><?php endforeach; ?>
            </div>
        </div>
        <div class="pop">
            <button class="user-btn" type="button" data-pop><span class="avatar"><?= e($initials) ?></span><span class="uname"><?= e($user['name']) ?></span></button>
            <div class="pop-panel menu" hidden>
                <a href="<?= e(url('account/profile')) ?>"><?= icon('user', 18) ?> Profile</a>
                <?php if ($user['role'] === 'admin') : ?><a href="<?= e(url('admin')) ?>"><?= icon('cog', 18) ?> Admin panel</a><?php endif; ?>
                <form method="post" action="<?= e(url('logout')) ?>"><?= App\Csrf::field() ?><button><?= icon('logout', 18) ?> Sign out</button></form>
            </div>
        </div>
    </div>
</header>
<div class="body">
    <aside class="sidebar">
        <nav>
            <?php foreach ($nav as $href => [$label, $ic]) : ?>
                <a href="<?= e(url($href)) ?>" class="side-link<?= $href === $key ? ' current' : '' ?>"<?= $href === $key ? ' aria-current="page"' : '' ?>><?= icon($ic, 19) ?><span><?= e($label) ?></span></a>
            <?php endforeach; ?>
        </nav>
        <div class="promos">
            <div class="promo"><span class="promo-ic"><?= icon('gift') ?></span><strong>Invite friends</strong><small>Share your referral link</small><a class="btn btn-gold btn-block" href="<?= e(url('account/referrals')) ?>">Refer a friend</a></div>
        </div>
    </aside>
    <div class="scrim" data-sidebar-close hidden></div>
    <main class="main" id="main"><div class="container">
        <?php include __DIR__ . '/../partials/flash.php'; ?>
        <?= $content ?>
    </div></main>
</div>
<a class="chat-fab" href="<?= e(url('account/support')) ?>" aria-label="Support"><?= icon('chat', 24) ?></a>
<script src="<?= e(asset('js/app.js')) ?>" defer></script>
</body>
</html>
