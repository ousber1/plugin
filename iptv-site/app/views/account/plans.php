<?php defined('APP') || exit;
$P = App\Portal::all();
$renewId = (int) query('renew');
$isGift  = query('gift') === '1';
$target  = null;
foreach ($renewable as $r) {
    if ((int) $r['id'] === $renewId) {
        $target = $r;
    }
}
$mode = $isGift ? 'gift' : ($target ? 'renew' : 'new');
$suffix = $mode === 'gift' ? '?gift=1' : ($mode === 'renew' ? '?renew=' . (int) $target['id'] : '');
$opts = [['new', url('account/plans'), 'plus', 'New account', 'First-time streaming setup']];
foreach ($renewable as $r) {
    $opts[] = ['renew' . $r['id'], url('account/plans?renew=' . $r['id']), 'refresh', 'Renew “' . $r['nickname'] . '”', ($r['status'] === 'expired' ? 'Expired ' : 'Expires ') . fmt_date($r['expires_at']) . ' · keeps the same login'];
}
$opts[] = ['gift', url('account/plans?gift=1'), 'heart', 'Gift a subscription', 'Get a code to give to someone special'];
$curKey = $mode === 'renew' ? 'renew' . $target['id'] : $mode;
$cur = array_values(array_filter($opts, fn($o) => $o[0] === $curKey))[0] ?? $opts[0];
$price = static function (float $v): string {
    $m = money($v);
    return preg_match('/^(.*?)([.,]\d{2})(\D*)$/u', $m, $x) ? e($x[1]) . '<sup>' . e($x[2]) . '</sup>' . e($x[3]) : e($m);
};
$base = 0.0;
foreach ($plans as $p) {
    if ((int) $p['months'] === 1) {
        $base = (float) $p['price'];
    }
}
?>
<div class="p-head"><h1>Plans & Billing</h1><p>Choose a plan that works for you</p></div>

<details class="p-target" data-target-pick>
    <summary><span class="p-target-ic"><?= icon($cur[2], 18) ?></span><span><strong><?= e($cur[3]) ?></strong><small><?= e($cur[4]) ?></small></span><?php if (count($opts) > 1) : ?><span class="p-target-chg">Change <?= icon('chevron', 14) ?></span><?php endif; ?></summary>
    <div class="p-target-list">
        <?php foreach ($opts as $o) : ?><a href="<?= e($o[1]) ?>" class="<?= $o[0] === $curKey ? 'on' : '' ?>"><?= icon($o[2], 16) ?><span><strong><?= e($o[3]) ?></strong><small><?= e($o[4]) ?></small></span></a><?php endforeach; ?>
    </div>
</details>

<?php if (!$plans) : ?><div class="p-card p-empty"><p>No plans are available right now.</p></div><?php endif; ?>
<div class="pk-grid">
<?php foreach ($plans as $p) :
    $months  = max(1, (int) $p['months']);
    $monthly = (float) $p['price'] / $months;
    $ref     = $p['baseline_monthly'] ? (float) $p['baseline_monthly'] : $base;
    $save    = ($months > 1 && $ref > $monthly) ? (int) round((1 - $monthly / $ref) * 100) : 0; ?>
    <article class="pk<?= $p['featured'] ? ' featured' : '' ?>">
        <?php if ($p['badge']) : ?><span class="pk-badge"><?= e($p['badge']) ?></span><?php endif; ?>
        <h3><?= e($p['name']) ?></h3>
        <p class="pk-term"><?= $months ?> Month<?= $months > 1 ? 's' : '' ?><?= (int) $p['connections'] > 1 ? ' · ' . (int) $p['connections'] . ' connections' : '' ?></p>
        <p class="pk-price"><?= $price((float) $p['price']) ?></p>
        <?php if ($save > 0) : ?><p class="pk-save">Save <?= $save ?>% — <?= e(money($monthly)) ?>/mo</p><?php else : ?><p class="pk-mo"><?= e(money($monthly)) ?>/mo</p><?php endif; ?>
        <a class="btn <?= $p['featured'] ? 'btn-white' : 'btn-primary' ?> btn-block" href="<?= e(url('checkout/' . $p['slug'] . $suffix)) ?>"><?= $mode === 'gift' ? 'Buy as gift' : ($mode === 'renew' ? 'Renew' : 'Subscribe') ?></a>
        <small class="pk-note">One-time payment · No auto-renewal</small>
    </article>
<?php endforeach; ?>
</div>

<div class="pk-links">
    <details><summary>Have a promo code?</summary>
        <p class="muted small">Enter it at checkout after choosing a plan<?= $plans ? '' : '' ?>.</p>
        <?php if ($plans) : ?><form class="inline-form" method="get" action="<?= e(url('checkout/' . $plans[0]['slug'])) ?>" data-promo-form><?php if ($mode === 'gift') : ?><input type="hidden" name="gift" value="1"><?php elseif ($mode === 'renew') : ?><input type="hidden" name="renew" value="<?= (int) $target['id'] ?>"><?php endif; ?>
            <select name="_plan" aria-label="Plan" data-promo-plan><?php foreach ($plans as $p) : ?><option value="<?= e(url('checkout/' . $p['slug'])) ?>"><?= e($p['name']) ?></option><?php endforeach; ?></select>
            <input name="coupon" maxlength="40" placeholder="Promo code" required autocomplete="off"><button class="btn btn-ghost btn-sm">Apply</button></form><?php endif; ?>
    </details>
    <?php if ($canRefer) : ?>
    <details><summary>Were you referred by someone?</summary>
        <form class="inline-form" method="post" action="<?= e(url('account/referral-code')) ?>"><?= App\Csrf::field() ?><input name="ref" maxlength="16" placeholder="Friend's referral code" required autocomplete="off"><button class="btn btn-ghost btn-sm">Add</button></form>
        <p class="muted small">Your friend earns reward days after your first purchase.</p>
    </details>
    <?php endif; ?>
</div>

<?php if ($P['included']) : ?>
<details class="p-card inc" open>
    <summary><span class="p-ic ic-blue"><?= icon('sparkle', 18) ?></span><span><strong><?= e($P['included_title']) ?></strong><small><?= e($P['included_sub']) ?></small></span><?= icon('chevron', 18) ?></summary>
    <div class="inc-grid"><?php foreach ($P['included'] as $f) : ?><div class="inc-item"><?= icon('check', 16) ?><div><strong><?= e($f['title']) ?></strong><small><?= e($f['text']) ?></small></div></div><?php endforeach; ?></div>
</details>
<?php endif; ?>

<?php if ($P['secure_text'] !== '') : ?>
<section class="p-card secure"><h3><?= icon('shield', 18) ?> <?= e($P['secure_title']) ?></h3><p><?= e($P['secure_text']) ?></p></section>
<?php endif; ?>

<?php if ($P['guides']) : ?>
<h2 class="sec-h"><?= e($P['guides_title']) ?></h2>
<div class="guide-grid">
    <?php foreach ($P['guides'] as $g) : ?>
        <?php if ($g['url'] !== '') : ?><a class="p-card guide" href="<?= e($g['url']) ?>" target="_blank" rel="noopener"><?php else : ?><div class="p-card guide"><?php endif; ?>
            <span class="p-ic ic-blue"><?= icon($g['icon'], 18) ?></span><strong><?= e($g['name']) ?></strong><?php if ($g['url'] !== '') : ?><span class="guide-go">guide <?= icon('external', 14) ?></span><?php endif; ?>
        <?= $g['url'] !== '' ? '</a>' : '</div>' ?>
    <?php endforeach; ?>
</div>
<?php endif; ?>
