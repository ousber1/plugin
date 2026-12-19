<?php defined('APP') || exit; ?>
<div class="p-head row"><div><h1>Support</h1><p>Private tickets with our team — we reply here and by email</p></div>
    <button type="button" class="btn btn-primary" data-open-ticket><?= icon('plus', 18) ?> New ticket</button></div>

<form class="p-card form ticket-new" method="post" action="<?= e(url('account/support')) ?>" id="new-ticket"<?= $open || !$tickets ? '' : ' hidden' ?>>
    <?= App\Csrf::field() ?>
    <h2>New ticket</h2>
    <div class="form-grid">
        <label>Category<select name="category"><?php foreach ($categories as $c) : ?><option><?= e($c) ?></option><?php endforeach; ?></select></label>
        <label>Subject<input name="subject" required maxlength="190" placeholder="e.g. Help setting up my TV"></label>
        <?php if ($subs) : ?><label>Account <small class="muted">(optional)</small><select name="subscription_id"><option value="">—</option><?php foreach ($subs as $s) : ?><option value="<?= (int) $s['id'] ?>"><?= e($s['nickname']) ?></option><?php endforeach; ?></select></label><?php endif; ?>
        <?php if ($orderNums) : ?><label>Order <small class="muted">(optional)</small><select name="order_number"><option value="">—</option><?php foreach ($orderNums as $o) : ?><option><?= e($o['number']) ?></option><?php endforeach; ?></select></label><?php endif; ?>
    </div>
    <label>Message<textarea name="message" rows="6" required minlength="5" maxlength="5000" placeholder="Describe the problem and your device. Never send passwords."></textarea></label>
    <button class="btn btn-primary"><?= icon('send', 16) ?> Send ticket</button>
</form>

<div class="p-two wide-left">
    <section class="p-card">
        <div class="p-card-head"><h2>Your tickets</h2></div>
        <?php if (!$tickets) : ?><div class="p-empty sm"><?= icon('support', 30) ?><p>No support tickets</p></div>
        <?php else : ?><ul class="p-list"><?php foreach ($tickets as $t) : ?>
            <li><a href="<?= e(url('account/support/' . $t['id'])) ?>"><span><strong><?= e($t['subject']) ?></strong><small>#<?= (int) $t['id'] ?> · <?= e($t['category'] ?: 'General') ?> · <?= (int) $t['replies'] ?> repl<?= (int) $t['replies'] === 1 ? 'y' : 'ies' ?> · <?= e(fmt_date($t['updated_at'] ?: $t['created_at'], true)) ?></small></span><span class="end"><?php include __DIR__ . '/../partials/ticket-status.php'; ?></span></a></li>
        <?php endforeach; ?></ul><?php endif; ?>
    </section>
    <section class="p-card">
        <div class="p-card-head"><h2>Other ways to reach us</h2></div>
        <ul class="p-contact">
            <?php if ($m = setting('support_email')) : ?><li><?= icon('mail', 18) ?> <a href="mailto:<?= e($m) ?>"><?= e($m) ?></a></li><?php endif; ?>
            <?php if ($w = setting('support_whatsapp')) : ?><li><?= icon('chat', 18) ?> <a href="https://wa.me/<?= e(preg_replace('/\D/', '', $w)) ?>" target="_blank" rel="noopener">WhatsApp</a></li><?php endif; ?>
            <?php if ($tg = setting('telegram_url')) : ?><li><?= icon('send', 18) ?> <a href="<?= e($tg) ?>" target="_blank" rel="noopener">Telegram</a></li><?php endif; ?>
            <li><?= icon('doc', 18) ?> <a href="<?= e(url('faq')) ?>">Frequently asked questions</a></li>
            <li><?= icon('grid', 18) ?> <a href="<?= e(url('account/devices')) ?>">Setup guides</a></li>
        </ul>
    </section>
</div>
