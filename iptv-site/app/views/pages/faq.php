<?php defined('APP') || exit;
$h1 = 'Frequently asked questions'; $sub = 'Can\'t find an answer? Contact us and we will help.'; $crumbs = ['FAQ'];
include __DIR__ . '/../partials/page-head.php'; ?>
<section class="section"><div class="wrap narrow">
    <div class="faq"><?php foreach (App\Settings::lines('faq') as [$q, $a]) : ?><details><summary><?= e($q) ?></summary><p><?= e($a) ?></p></details><?php endforeach; ?></div>
    <p class="center"><a class="btn btn-outline" href="<?= e(url('contact')) ?>">Contact support</a></p>
</div></section>
