<?php defined('APP') || exit;
$items = $d['source'] === 'custom' ? array_map(static fn($i) => [$i['q'], $i['a']], array_filter($d['items'] ?? [], static fn($i) => $i['q'] !== '')) : App\Settings::lines('faq'); ?>
<section<?= $attrs ?>><div class="wrap narrow">
    <?php include __DIR__ . '/../partials/sec-head.php'; ?>
    <div class="faq"><?php foreach ($items as [$q, $a]) : ?><details><summary><?= e($q) ?></summary><p><?= nl2br(e($a)) ?></p></details><?php endforeach; ?></div>
</div></section>
