<?php defined('APP') || exit; ?>
<div class="a-title"><div><h1>Customers</h1><p><?= count($rows) ?> shown</p></div></div>
<section class="a-card">
    <form class="a-filters" method="get"><input type="search" name="q" value="<?= e(query('q')) ?>" placeholder="Name or email"><button class="btn btn-primary btn-sm">Search</button></form>
    <div class="t-wrap"><table class="a-table">
        <thead><tr><th>Customer</th><th>Active subs</th><th>Spent</th><th>Reward days</th><th>Status</th><th>Joined</th></tr></thead>
        <tbody><?php if (!$rows) : ?><tr><td colspan="6" class="muted">No customers.</td></tr><?php endif; ?>
        <?php foreach ($rows as $r) : ?><tr>
            <td><a href="<?= e(url('admin/customers/' . $r['id'])) ?>"><strong><?= e($r['name']) ?></strong></a><small class="muted d-block"><?= e($r['email']) ?></small></td>
            <td><?= (int) $r['active_subs'] ?></td><td><?= e(money($r['spent'])) ?></td><td><?= (int) $r['reward_days'] ?></td>
            <td><span class="pill pill-<?= $r['status'] === 'active' ? 'ok' : 'bad' ?>"><?= e($r['status']) ?></span></td>
            <td><?= e(fmt_date($r['created_at'])) ?></td>
        </tr><?php endforeach; ?></tbody>
    </table></div>
</section>
