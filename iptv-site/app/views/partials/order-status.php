<?php defined('APP') || exit;
$cls = ['paid' => 'ok', 'pending' => 'info', 'awaiting_review' => 'warn', 'partially_paid' => 'warn', 'expired' => 'muted', 'cancelled' => 'muted', 'refunded' => 'bad'][$o['status']] ?? 'muted';
?><span class="pill pill-<?= $cls ?>"><?= e(App\Orders::statusLabel($o['status'])) ?></span>
