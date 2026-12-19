<?php defined('APP') || exit; $pl = json_decode((string) $job['payload'], true) ?: []; ?>
<div class="a-title"><div><h1>Job #<?= (int) $job['id'] ?> · <?= e($job['type']) ?></h1><p>State: <strong><?= e(str_replace('_', ' ', $job['state'])) ?></strong> · step <?= e($job['step']) ?> · <?= (int) $job['attempts'] ?> attempt(s)</p></div><a class="btn btn-ghost btn-sm" href="<?= e(url('admin/jobs')) ?>">← Queue</a></div>
<div class="a-grid">
    <section class="a-card span2">
        <h2>Details</h2>
        <dl class="dl">
            <div><dt>Order</dt><dd><?= $job['number'] ? '<a href="' . e(url('admin/orders/' . $job['number'])) . '">' . e($job['number']) . '</a>' : '—' ?></dd></div>
            <div><dt>Customer</dt><dd><?= e($sub['email'] ?? '') ?></dd></div>
            <div><dt>Account</dt><dd>#<?= (int) ($sub['id'] ?? 0) ?> “<?= e($sub['nickname'] ?? '') ?>” · <?= e($sub['status'] ?? '') ?> · MegaOTT ID <?= e(($sub['provider_id'] ?? '') ?: '—') ?></dd></div>
            <div><dt>Plan</dt><dd><?= e($pl['plan'] ?? '') ?> · <?= (int) ($pl['months'] ?? 0) ?> mo · package <?= e(($pl['package'] ?? '') ?: 'not mapped') ?> · <?= (int) ($pl['connections'] ?? 1) ?> conn.</dd></div>
            <?php if (!empty($pl['username'])) : ?><div><dt>Reserved username</dt><dd class="mono"><?= e($pl['username']) ?></dd></div><?php endif; ?>
            <?php if ($job['pre_expiry']) : ?><div><dt>Expiry before renewal</dt><dd><?= e($job['pre_expiry']) ?></dd></div><?php endif; ?>
            <div><dt>Current expiry</dt><dd><?= e(fmt_date($sub['expires_at'] ?? null)) ?></dd></div>
            <?php if ($job['review_reason']) : ?><div><dt>Review reason</dt><dd class="warn-t"><?= e($job['review_reason']) ?></dd></div><?php endif; ?>
            <?php if ($job['last_error']) : ?><div><dt>Last error</dt><dd><?= e($job['last_error']) ?></dd></div><?php endif; ?>
        </dl>
    </section>
    <section class="a-card">
        <?php if (in_array($job['state'], ['needs_review', 'failed'], true)) : ?>
            <h2>Retry</h2>
            <p class="muted small">Safe: creates are re-checked by username first; renewals compare the expiry before and after.</p>
            <form method="post" action="<?= e(url('admin/jobs/' . $job['id'])) ?>"><?= App\Csrf::field() ?><button class="btn btn-ghost btn-block" name="do" value="retry">Retry with MegaOTT</button></form>
        <?php endif; ?>
        <?php if ($job['state'] !== 'succeeded') : ?>
            <h2 class="mt">Complete manually</h2>
            <p class="muted small">After creating or extending the line in your panel, enter the confirmed details. Leave login fields empty to keep existing ones.</p>
            <form method="post" action="<?= e(url('admin/jobs/' . $job['id'])) ?>" class="form"><?= App\Csrf::field() ?><input type="hidden" name="do" value="complete">
                <div class="row2"><label>Confirmed expiry<input type="date" name="expiry" required></label><label>MegaOTT ID<input name="provider_id" inputmode="numeric" value="<?= e($sub['provider_id'] ?? '') ?>"></label></div>
                <label>Server URL<input name="server"></label>
                <div class="row2"><label>Username<input name="username" autocomplete="off"></label><label>Password<input name="password" autocomplete="off"></label></div>
                <div class="row2"><label>M3U URL<input name="m3u"></label><label>Connections<input type="number" name="connections" min="1" value="<?= (int) ($pl['connections'] ?? 1) ?>"></label></div>
                <label>Reason (audit log)<input name="reason" required></label>
                <button class="btn btn-primary btn-block">Mark as activated</button>
            </form>
            <form method="post" action="<?= e(url('admin/jobs/' . $job['id'])) ?>" class="form mt"><?= App\Csrf::field() ?><input type="hidden" name="do" value="cancel"><label>Cancel reason<input name="reason" required></label><button class="btn btn-ghost btn-block" data-confirm="Cancel this job?">Cancel job</button></form>
        <?php else : ?><p class="muted"><?= icon('check', 16) ?> Completed.</p><?php endif; ?>
    </section>
</div>
