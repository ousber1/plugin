<?php defined('APP') || exit; $link = abs_url('register?ref=' . $user['ref_code']); ?>
<div class="page-title"><div><h1>Referrals</h1><p class="muted">Invite friends and earn free days.</p></div></div>
<section class="card ref-card big">
    <span class="ref-ic"><?= icon('gift', 28) ?></span>
    <h2>Give your friends a great deal, get <?= (int) setting('referral_days', '30') ?> days</h2>
    <p>When someone signs up with your link and pays for their first plan, you earn <?= (int) setting('referral_days', '30') ?> reward days. Contact support to apply them to one of your accounts.</p>
    <div class="grid-2 tight">
        <div><small>Your referral link</small><div class="copy-field"><input readonly value="<?= e($link) ?>" aria-label="Referral link"><button class="btn btn-gold btn-sm" type="button" data-copy><?= icon('copy', 16) ?> Copy</button></div></div>
        <div><small>Your code</small><div class="copy-field"><input readonly value="<?= e($user['ref_code']) ?>" aria-label="Referral code"><button class="btn btn-gold btn-sm" type="button" data-copy><?= icon('copy', 16) ?> Copy</button></div></div>
    </div>
</section>
<div class="stat-row">
    <div class="card stat"><small>Friends invited</small><strong><?= (int) $invited ?></strong></div>
    <div class="card stat"><small>Made a purchase</small><strong><?= (int) $converted ?></strong></div>
    <div class="card stat"><small>Days earned</small><strong><?= (int) $user['reward_days'] ?></strong></div>
</div>
<section class="card"><h2>How it works</h2><ol class="steps small"><li><span>1</span><p>Share your link or code.</p></li><li><span>2</span><p>Your friend creates an account and buys a plan.</p></li><li><span>3</span><p>You earn reward days once their payment is confirmed (once per friend).</p></li></ol></section>
