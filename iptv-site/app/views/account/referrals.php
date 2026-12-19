<?php defined('APP') || exit;
$link = abs_url('register?ref=' . $user['ref_code']);
$days = (int) setting('referral_days', '30');
$mask = static function (string $name): string {
    $p = preg_split('/\s+/', trim($name)) ?: [''];
    $f = mb_substr($p[0], 0, 1);
    return ($f !== '' ? mb_strtoupper($f) . '•••' : 'Friend') . (count($p) > 1 ? ' ' . mb_strtoupper(mb_substr((string) end($p), 0, 1)) . '.' : '');
};
$gl = ['issued' => ['Not used yet', 'info'], 'redeemed' => ['Redeemed', 'ok'], 'void' => ['Cancelled', 'muted']];
?>
<div class="p-head"><h1>Referrals & Gifts</h1><p>Invite friends, earn free days, and gift subscriptions</p></div>

<section class="p-card ref-hero">
    <div class="ref-hero-txt">
        <span class="p-ic ic-gold"><?= icon('gift', 22) ?></span>
        <h2>Get <em><?= $days ?> free days</em> for every friend</h2>
        <p>Share your link. When a friend signs up and their first payment is confirmed, you earn <?= $days ?> reward days — once per friend.</p>
    </div>
    <div class="ref-hero-fields">
        <label class="dev-lbl">Your referral link</label>
        <div class="copy-sm"><input readonly value="<?= e($link) ?>" aria-label="Referral link"><button class="btn btn-gold btn-sm" type="button" data-copy><?= icon('copy', 16) ?> Copy</button></div>
        <label class="dev-lbl">Your code</label>
        <div class="copy-sm"><input readonly value="<?= e($user['ref_code']) ?>" aria-label="Referral code"><button class="btn btn-gold btn-sm" type="button" data-copy><?= icon('copy', 16) ?> Copy</button></div>
    </div>
</section>

<div class="p-stats">
    <div class="p-stat"><span class="p-ic ic-blue"><?= icon('users', 20) ?></span><div><small>Total invited</small><strong><?= (int) $invited ?></strong></div></div>
    <div class="p-stat"><span class="p-ic ic-green"><?= icon('check', 20) ?></span><div><small>Converted</small><strong><?= (int) $converted ?></strong></div></div>
    <div class="p-stat"><span class="p-ic ic-amber"><?= icon('clock', 20) ?></span><div><small>Pending</small><strong><?= max(0, (int) $invited - (int) $converted) ?></strong></div></div>
    <div class="p-stat"><span class="p-ic ic-indigo"><?= icon('gift', 20) ?></span><div><small>Days earned</small><strong><?= (int) $user['reward_days'] ?></strong></div></div>
</div>
<?php if ((int) $user['reward_days'] > 0) : ?><div class="p-notice"><?= icon('info', 18) ?><div><strong>Use your reward days</strong><p>Open a ticket and tell us which account should receive your <?= (int) $user['reward_days'] ?> days. <a href="<?= e(url('account/support?new=1')) ?>">Open a ticket</a></p></div></div><?php endif; ?>

<div class="p-two">
    <section class="p-card">
        <div class="p-card-head"><h2>Referral history</h2></div>
        <?php if (!$history) : ?><div class="p-empty sm"><?= icon('users', 30) ?><p>No referrals yet</p><small class="muted">Share your link to get started</small></div>
        <?php else : ?><ul class="p-list"><?php foreach ($history as $h) : ?><li><div class="li-row"><span><strong><?= e($mask((string) $h['name'])) ?></strong><small>Joined <?= e(fmt_date($h['created_at'])) ?></small></span><span class="pill pill-<?= $h['ref_rewarded'] ? 'ok' : 'warn' ?>"><?= $h['ref_rewarded'] ? '+' . $days . ' days' : 'Pending' ?></span></div></li><?php endforeach; ?></ul><?php endif; ?>
    </section>
    <section class="p-card" id="redeem">
        <div class="p-card-head"><h2>Redeem a gift code</h2></div>
        <form class="form" method="post" action="<?= e(url('account/referrals/redeem')) ?>">
            <?= App\Csrf::field() ?>
            <label>Gift code<input name="code" required maxlength="20" placeholder="XXXX-XXXX-XXXX" autocomplete="off" class="mono"></label>
            <label>Use it for
                <select name="target"><option value="new">A new account</option><?php foreach ($renewable as $r) : ?><option value="<?= (int) $r['id'] ?>">Renew “<?= e($r['nickname']) ?>”</option><?php endforeach; ?></select>
            </label>
            <button class="btn btn-primary"><?= icon('gift', 16) ?> Redeem</button>
        </form>
    </section>
</div>

<section class="p-card">
    <div class="p-card-head"><h2>Gifts you bought</h2><a class="btn btn-primary btn-sm" href="<?= e(url('account/plans?gift=1')) ?>"><?= icon('heart', 16) ?> Gift a subscription</a></div>
    <?php foreach ($giftOrders as $o) : ?><div class="p-notice info"><?= icon('clock', 18) ?><div><p>Gift order <a href="<?= e(url('order/' . $o['number'])) ?>"><?= e($o['number']) ?></a> is <?= e(strtolower(App\Orders::statusLabel($o['status']))) ?>. The code appears here once the payment is confirmed.</p></div></div><?php endforeach; ?>
    <?php if (!$gifts) : ?><div class="p-empty sm"><?= icon('heart', 30) ?><p>No gifts yet</p><small class="muted">Buy any plan as a gift and get a single-use code to share.</small></div>
    <?php else : ?>
    <table class="table">
        <thead><tr><th>Code</th><th>Plan</th><th>Status</th><th>Expires</th><th>Sent to</th></tr></thead>
        <tbody><?php foreach ($gifts as $g) : $sn = json_decode($g['plan_snapshot'], true); [$l, $c] = $gl[$g['status']] ?? [$g['status'], 'muted']; ?>
            <tr>
                <td data-l="Code"><?php if ($g['status'] === 'issued') : ?><div class="copy-sm mini"><input readonly value="<?= e(App\Gifts::format($g['code'])) ?>" aria-label="Gift code"><button type="button" class="icon-btn sm" data-copy aria-label="Copy gift code"><?= icon('copy', 15) ?></button></div><?php else : ?><code class="muted"><?= e(substr(App\Gifts::format($g['code']), 0, 4)) ?>-••••-••••</code><?php endif; ?></td>
                <td data-l="Plan"><?= e(($sn['name'] ?? '') . ' · ' . (int) ($sn['months'] ?? 0) . ' mo') ?></td>
                <td data-l="Status"><span class="pill pill-<?= $c ?>"><?= e($l) ?></span></td>
                <td data-l="Expires"><?= e(fmt_date($g['expires_at'])) ?></td>
                <td data-l="Sent to"><?= e($g['recipient_email'] ?: '—') ?></td>
            </tr>
        <?php endforeach; ?></tbody>
    </table>
    <?php endif; ?>
</section>
