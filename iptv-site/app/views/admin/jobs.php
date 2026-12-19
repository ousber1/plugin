<?php defined('APP') || exit; $cls = ['needs_review' => 'warn', 'failed' => 'bad', 'working' => 'info', 'pending' => 'info', 'succeeded' => 'ok']; ?>
<div class="a-title"><div><h1>Activation queue</h1><p>MegaOTT mode: <strong><?= App\MegaOtt::live() ? 'Live' : 'Manual (staff complete each job)' ?></strong></p></div>
    <form method="post" action="<?= e(url('admin/provider')) ?>"><?= App\Csrf::field() ?><button class="btn btn-primary btn-sm" name="do" value="run_queue"><?= icon('refresh', 16) ?> Run queue now</button></form></div>
<section class="a-card"><div class="t-wrap"><table class="a-table">
    <thead><tr><th>Job</th><th>Order</th><th>Customer</th><th>Type</th><th>State</th><th>Attempts</th><th>Note</th><th>Updated</th></tr></thead>
    <tbody><?php if (!$rows) : ?><tr><td colspan="8" class="muted">No jobs yet. A job is created when an order is paid.</td></tr><?php endif; ?>
    <?php foreach ($rows as $j) : ?><tr>
        <td><a href="<?= e(url('admin/jobs/' . $j['id'])) ?>"><strong>#<?= (int) $j['id'] ?></strong></a></td>
        <td><?= $j['number'] ? '<a href="' . e(url('admin/orders/' . $j['number'])) . '">' . e($j['number']) . '</a>' : '—' ?></td>
        <td><?= e($j['email'] ?? '') ?><small class="muted d-block"><?= e($j['nickname'] ?? '') ?></small></td>
        <td><?= e($j['type']) ?></td><td><span class="pill pill-<?= $cls[$j['state']] ?? 'muted' ?>"><?= e(str_replace('_', ' ', $j['state'])) ?></span></td>
        <td><?= (int) $j['attempts'] ?></td><td class="small"><?= e($j['review_reason'] ?: $j['last_error']) ?></td><td><?= e(fmt_date($j['updated_at'], true)) ?></td>
    </tr><?php endforeach; ?></tbody>
</table></div></section>
