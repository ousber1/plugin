<?php defined('APP') || exit; $plans = $ctx['plans'] ?? []; ?>
<section<?= $attrs ?>><div class="wrap">
    <?php include __DIR__ . '/../partials/sec-head.php'; ?>
    <?php if (!$plans) : ?><p class="center muted">Plans will appear here once you activate them in Admin → Plans & Prices.</p><?php else : ?>
    <div class="plan-grid"><?php foreach ($plans as $p) { include __DIR__ . '/../partials/plan-card.php'; } ?></div>
    <?php endif; ?>
    <?php if ($d['note'] !== '') : ?><p class="center muted small sb-note"><?= e($d['note']) ?></p><?php endif; ?>
</div></section>
