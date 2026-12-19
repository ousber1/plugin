<?php defined('APP') || exit; ?>
<section<?= $attrs ?>><div class="wrap narrow">
    <?php include __DIR__ . '/../partials/sec-head.php'; ?>
    <div class="cmp-wrap"><table class="cmp">
        <thead><tr><th scope="col"><span class="sr-only">Feature</span></th><th scope="col" class="us"><?= e($d['col_us']) ?></th><th scope="col"><?= e($d['col_them']) ?></th></tr></thead>
        <tbody><?php foreach ($d['rows'] ?? [] as $r) : ?><tr><th scope="row"><?= e($r['label']) ?></th><td class="us"><?= icon('check', 16) ?> <?= e($r['us']) ?></td><td><?= e($r['them']) ?></td></tr><?php endforeach; ?></tbody>
    </table></div>
</div></section>
