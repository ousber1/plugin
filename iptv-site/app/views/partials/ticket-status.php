<?php defined('APP') || exit;
$tl = ['open' => ['Open', 'info'], 'answered' => ['Answered', 'ok'], 'closed' => ['Closed', 'muted']][$t['status'] ?? 'open'] ?? ['Open', 'info'];
?><span class="pill pill-<?= $tl[1] ?>"><?= !empty($t['user_unread']) ? 'New reply' : e($tl[0]) ?></span>
