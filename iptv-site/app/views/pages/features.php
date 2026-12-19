<?php defined('APP') || exit; require_once __DIR__ . '/../partials/icon.php';
$h1 = 'Features'; $sub = 'What is included with every ' . setting('site_name') . ' plan.'; $crumbs = ['Features'];
include __DIR__ . '/../partials/page-head.php'; $ics = ['bolt', 'tv', 'star', 'clock', 'lock', 'support']; ?>
<section class="section"><div class="wrap">
    <div class="feature-grid">
        <?php foreach (App\Settings::lines('features') as $i => [$t, $d]) : ?><div class="feature"><span class="f-ic"><?= icon($ics[$i % 6], 22) ?></span><h2 class="h3"><?= e($t) ?></h2><p><?= e($d) ?></p></div><?php endforeach; ?>
    </div>
    <div class="cta-inline"><a class="btn btn-primary btn-lg" href="<?= e(url('pricing')) ?>">Compare plans</a></div>
</div></section>
