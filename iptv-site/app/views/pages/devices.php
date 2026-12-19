<?php defined('APP') || exit; require_once __DIR__ . '/../partials/icon.php';
$h1 = 'Supported devices'; $sub = 'Set up your subscription in a few minutes. Your login details are in your dashboard after activation.'; $crumbs = ['Devices'];
include __DIR__ . '/../partials/page-head.php'; ?>
<section class="section"><div class="wrap">
    <div class="guide-grid">
        <?php foreach (App\Settings::lines('devices', 3) as [$t, $ic, $txt]) : ?>
            <article class="guide"><span class="f-ic"><?= icon($ic ?: 'tv', 24) ?></span><h2 class="h3"><?= e($t) ?></h2><p><?= e($txt) ?></p></article>
        <?php endforeach; ?>
    </div>
    <div class="note-box"><?= icon('shield', 20) ?><p>Use apps from official app stores only. Never share your login details. Each plan allows the number of simultaneous connections shown on the pricing page.</p></div>
</div></section>
