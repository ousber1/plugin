<?php defined('APP') || exit; $c = $edit ?: ['id' => 0, 'code' => '', 'type' => 'percent', 'value' => '', 'max_uses' => '', 'once_per_user' => 1, 'new_only' => 0, 'plan_ids' => '', 'starts_at' => '', 'ends_at' => '', 'active' => 1, 'note' => ''];
$sel = array_filter(explode(',', (string) $c['plan_ids'])); $planNames = array_column($plans, 'name', 'id'); ?>
<div class="a-title"><div><h1>Promo codes</h1><p>Discounts customers enter at checkout. Usage is counted when an order is paid.</p></div></div>
<div class="a-grid">
    <section class="a-card span2">
        <div class="a-card-head"><h2>All codes</h2></div>
        <?php if (!$rows) : ?><p class="muted">No promo codes yet. Create one on the right.</p><?php else : ?>
        <div class="t-wrap"><table class="a-table">
            <thead><tr><th>Code</th><th>Discount</th><th>Used</th><th>Valid</th><th>Status</th><th></th></tr></thead>
            <tbody><?php foreach ($rows as $r) : ?><tr>
                <td><strong class="mono"><?= e($r['code']) ?></strong><?php if ($r['note']) : ?><small class="muted d-block"><?= e($r['note']) ?></small><?php endif; ?></td>
                <td><?= $r['type'] === 'percent' ? (float) $r['value'] . '%' : e(money($r['value'])) ?><small class="muted d-block"><?= $r['plan_ids'] ? e(implode(', ', array_map(static fn($i) => $planNames[$i] ?? '#' . $i, explode(',', $r['plan_ids'])))) : 'All plans' ?><?= $r['new_only'] ? ' · new accounts' : '' ?></small></td>
                <td><?= (int) $r['used'] ?><?= $r['max_uses'] !== null ? ' / ' . (int) $r['max_uses'] : '' ?><small class="muted d-block"><?= e(money($r['given'])) ?> given</small></td>
                <td><small><?= $r['starts_at'] ? e(fmt_date($r['starts_at'])) : 'Now' ?> → <?= $r['ends_at'] ? e(fmt_date($r['ends_at'])) : 'No end' ?></small></td>
                <td><?= $r['active'] ? '<span class="pill pill-ok">Active</span>' : '<span class="pill">Off</span>' ?></td>
                <td><div class="inline-actions"><a class="btn btn-ghost btn-sm" href="<?= e(url('admin/coupons?edit=' . $r['id'])) ?>">Edit</a>
                    <form method="post" action="<?= e(url('admin/coupons')) ?>"><?= App\Csrf::field() ?><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><button class="btn btn-ghost btn-sm" name="do" value="toggle"><?= $r['active'] ? 'Turn off' : 'Turn on' ?></button><button class="btn btn-ghost btn-sm" name="do" value="delete" data-confirm="Delete <?= e($r['code']) ?>?">Delete</button></form></div></td>
            </tr><?php endforeach; ?></tbody>
        </table></div><?php endif; ?>
    </section>
    <section class="a-card">
        <h2><?= $c['id'] ? 'Edit ' . e($c['code']) : 'New promo code' ?></h2>
        <form class="form" method="post" action="<?= e(url('admin/coupons')) ?>"><?= App\Csrf::field() ?><input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
            <label>Code<input name="code" value="<?= e($c['code']) ?>" required maxlength="40" pattern="[A-Za-z0-9_-]{2,40}" placeholder="e.g. WELCOME10" style="text-transform:uppercase"></label>
            <div class="row2"><label>Type<select name="type"><option value="percent"<?= $c['type'] === 'percent' ? ' selected' : '' ?>>Percent off</option><option value="fixed"<?= $c['type'] === 'fixed' ? ' selected' : '' ?>>Fixed amount off</option></select></label><label>Value<input type="number" name="value" step="0.01" min="0.01" value="<?= e($c['value']) ?>" required></label></div>
            <div class="row2"><label>Starts<input type="date" name="starts_at" value="<?= e(substr((string) $c['starts_at'], 0, 10)) ?>"></label><label>Ends<input type="date" name="ends_at" value="<?= e(substr((string) $c['ends_at'], 0, 10)) ?>"></label></div>
            <label>Total uses allowed <small class="muted">(empty = unlimited)</small><input type="number" name="max_uses" min="1" value="<?= e((string) $c['max_uses']) ?>"></label>
            <fieldset><legend>Plans <small class="muted">(none ticked = all)</small></legend><?php foreach ($plans as $p) : ?><label class="check"><input type="checkbox" name="plan_ids[]" value="<?= (int) $p['id'] ?>"<?= in_array((string) $p['id'], $sel, true) ? ' checked' : '' ?>> <?= e($p['name']) ?></label><?php endforeach; ?></fieldset>
            <label class="check"><input type="checkbox" name="once_per_user" value="1"<?= $c['once_per_user'] ? ' checked' : '' ?>> Once per customer</label>
            <label class="check"><input type="checkbox" name="new_only" value="1"<?= $c['new_only'] ? ' checked' : '' ?>> New accounts only (not renewals)</label>
            <label class="check"><input type="checkbox" name="active" value="1"<?= $c['active'] ? ' checked' : '' ?>> Active</label>
            <label>Internal note<input name="note" value="<?= e($c['note']) ?>" maxlength="190"></label>
            <div class="btn-row"><button class="btn btn-primary">Save code</button><?php if ($c['id']) : ?><a class="btn btn-ghost" href="<?= e(url('admin/coupons')) ?>">Cancel</a><?php endif; ?></div>
            <p class="hint small">Percent discounts are capped at 90% and every order costs at least 1.00, because crypto gateways reject tiny payments.</p>
        </form>
    </section>
</div>
