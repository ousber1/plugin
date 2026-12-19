<?php defined('APP') || exit;
/** Status pill for a subscription: $s */
$map = ['active' => ['Active', 'ok'], 'pending' => ['Activating', 'info'], 'review' => ['Being checked', 'warn'], 'expired' => ['Expired', 'bad'], 'suspended' => ['Suspended', 'bad'], 'cancelled' => ['Cancelled', 'muted']];
[$lbl, $cls] = $map[$s['status']] ?? [ucfirst($s['status']), 'muted'];
?><span class="pill pill-<?= $cls ?>"><?= e($lbl) ?></span>
