<?php defined('APP') || exit; $gl = ['issued' => ['Not used', 'info'], 'redeemed' => ['Redeemed', 'ok'], 'void' => ['Cancelled', '']]; ?>
<div class="a-title"><div><h1>Gift codes</h1><p>Codes are issued automatically when a gift order is paid. Each code works once and expires. Refunding a gift order cancels an unused code.</p></div></div>
<nav class="a-tabs"><?php foreach (['' => 'All', 'issued' => 'Not used', 'redeemed' => 'Redeemed', 'void' => 'Cancelled'] as $k => $l) : ?><a href="<?= e(url('admin/gifts' . ($k ? '?status=' . $k : ''))) ?>"<?= $st === $k ? ' aria-current="page"' : '' ?>><?= e($l) ?></a><?php endforeach; ?></nav>
<section class="a-card">
    <?php if (!$rows) : ?><p class="muted">No gift codes yet. Customers buy gifts from Plans & Billing → “Gift a subscription”.</p><?php else : ?>
    <div class="t-wrap"><table class="a-table">
        <thead><tr><th>Code</th><th>Plan</th><th>Bought by</th><th>Status</th><th>Redeemed by</th><th>Expires</th><th></th></tr></thead>
        <tbody><?php foreach ($rows as $g) : $sn = json_decode($g['plan_snapshot'], true); [$l, $c] = $gl[$g['status']] ?? [$g['status'], '']; ?><tr>
            <td><code><?= e(substr(App\Gifts::format($g['code']), 0, 4)) ?>-••••-<?= e(substr($g['code'], -4)) ?></code><small class="muted d-block"><a href="<?= e(url('admin/orders/' . $g['number'])) ?>"><?= e($g['number']) ?></a></small></td>
            <td><?= e($sn['name'] ?? '') ?> · <?= (int) ($sn['months'] ?? 0) ?> mo</td>
            <td><?= e($g['buyer_email']) ?><?= $g['recipient_email'] ? '<small class="muted d-block">for ' . e($g['recipient_email']) . '</small>' : '' ?></td>
            <td><span class="pill pill-<?= $c ?>"><?= e($l) ?></span></td>
            <td><?= $g['redeemer_email'] ? e($g['redeemer_email']) . '<small class="muted d-block"><a href="' . e(url('admin/orders/' . $g['redeem_number'])) . '">' . e($g['redeem_number']) . '</a> · ' . e(fmt_date($g['redeemed_at'], true)) . '</small>' : '—' ?></td>
            <td><small><?= e(fmt_date($g['expires_at'])) ?></small></td>
            <td><?php if ($g['status'] === 'issued') : ?><form class="inline-actions" method="post" action="<?= e(url('admin/gifts/' . $g['id'] . '/void')) ?>"><?= App\Csrf::field() ?><input name="reason" placeholder="Reason" required maxlength="190"><button class="btn btn-ghost btn-sm" data-confirm="Cancel this gift code?">Cancel code</button></form><?php endif; ?></td>
        </tr><?php endforeach; ?></tbody>
    </table></div><?php endif; ?>
</section>
