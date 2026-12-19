<?php defined('APP') || exit; ?>
<section class="page-head"><div class="wrap">
    <?php if (!empty($crumbs)) : ?><nav class="crumbs" aria-label="Breadcrumb"><a href="<?= e(url('')) ?>">Home</a><?php foreach ($crumbs as $c) : ?> <span>/</span> <span><?= e($c) ?></span><?php endforeach; ?></nav><?php endif; ?>
    <h1><?= e($h1) ?></h1>
    <?php if (!empty($sub)) : ?><p class="lead"><?= e($sub) ?></p><?php endif; ?>
</div></section>
