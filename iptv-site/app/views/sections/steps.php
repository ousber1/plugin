<?php defined('APP') || exit; ?>
<section<?= $attrs ?>><div class="wrap">
    <?php include __DIR__ . '/../partials/sec-head.php'; ?>
    <ol class="steps"><?php foreach ($d['items'] ?? [] as $i => $s) : ?><li><span><?= $i + 1 ?></span><h3><?= e($s['title']) ?></h3><p><?= e($s['text']) ?></p></li><?php endforeach; ?></ol>
</div></section>
