<?php defined('APP') || exit; ?>
<section<?= $attrs ?>><div class="wrap<?= $d['width'] === 'narrow' ? ' narrow' : '' ?>">
    <?php include __DIR__ . '/../partials/sec-head.php'; ?>
    <div class="prose"><?= App\View::markdown((string) $d['body']) ?></div>
</div></section>
