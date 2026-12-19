<?php defined('APP') || exit; $items = array_filter($d['items'] ?? [], static fn($s) => trim((string) $s['value']) !== ''); ?>
<section<?= $attrs ?>><div class="wrap"><dl class="numband"><?php foreach ($items as $s) : ?><div><dd><?= e($s['value']) ?></dd><dt><?= e($s['label']) ?></dt></div><?php endforeach; ?></dl></div></section>
