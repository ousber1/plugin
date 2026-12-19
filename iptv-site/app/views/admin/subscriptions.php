<?php defined('APP') || exit; $st = query('status'); ?>
<div class="a-title"><div><h1>Subscriptions</h1><p>Soonest expiry first.</p></div></div>
<section class="a-card">
    <nav class="a-tabs"><?php foreach (['' => 'All', 'active' => 'Active', 'pending' => 'Activating', 'review' => 'In review', 'expired' => 'Expired', 'suspended' => 'Suspended'] as $k => $l) : ?><a href="<?= e(url('admin/subscriptions' . ($k ? '?status=' . $k : ''))) ?>"<?= $st === $k ? ' aria-current="page"' : '' ?>><?= e($l) ?></a><?php endforeach; ?></nav>
    <div class="t-wrap"><table class="a-table">
        <thead><tr><th>#</th><th>Customer</th><th>Name / plan</th><th>MegaOTT ID</th><th>Status</th><th>Expires</th><th>Actions</th></tr></thead>
        <tbody><?php if (!$rows) : ?><tr><td colspan="7" class="muted">None.</td></tr><?php endif; ?>
        <?php foreach ($rows as $s) : ?><tr>
            <td><?= (int) $s['id'] ?></td><td><a href="<?= e(url('admin/customers/' . $s['user_id'])) ?>"><?= e($s['email']) ?></a></td>
            <td><?= e($s['nickname']) ?><small class="muted d-block"><?= e($s['plan_name']) ?></small></td>
            <td><?= e($s['provider_id'] ?: '—') ?></td><td><?php include __DIR__ . '/../partials/sub-status.php'; ?></td><td><?= e(fmt_date($s['expires_at'])) ?></td>
            <td><form class="inline-actions" method="post" action="<?= e(url('admin/subscriptions/' . $s['id'])) ?>"><?= App\Csrf::field() ?>
                <?php if ($s['status'] === 'active') : ?><button class="btn btn-ghost btn-xs" name="do" value="suspend" data-confirm="Suspend this line?">Suspend</button><?php elseif ($s['status'] === 'suspended') : ?><button class="btn btn-ghost btn-xs" name="do" value="activate">Re-activate</button><?php endif; ?>
                <?php if ($s['provider_id']) : ?><button class="btn btn-ghost btn-xs" name="do" value="refresh">Sync expiry</button><?php endif; ?>
                <input type="date" name="expiry" aria-label="Set expiry"><button class="btn btn-ghost btn-xs" name="do" value="expiry">Set</button>
            </form></td>
        </tr><?php endforeach; ?></tbody>
    </table></div>
</section>
