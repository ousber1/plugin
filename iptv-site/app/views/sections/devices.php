<?php defined('APP') || exit; ?>
<section<?= $attrs ?>><div class="wrap">
    <?php include __DIR__ . '/../partials/sec-head.php'; ?>
    <div class="device-row"><?php foreach (App\Settings::lines('devices', 3) as [$t, $ic]) : ?><a class="device-chip" href="<?= e(url('devices')) ?>"><?= icon($ic ?: 'tv', 26) ?><span><?= e($t) ?></span></a><?php endforeach; ?></div>
</div></section>
