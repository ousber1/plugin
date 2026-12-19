<?php defined('APP') || exit; ?>
<div class="page-title"><div><h1>Support</h1><p class="muted">We reply by email, usually within a few hours.</p></div></div>
<div class="grid-2">
    <form class="card form" method="post" action="<?= e(url('account/support')) ?>">
        <?= App\Csrf::field() ?>
        <h2>New message</h2>
        <label>Subject<input name="subject" required maxlength="190" placeholder="e.g. Help setting up my TV"></label>
        <label>Message<textarea name="message" rows="6" required placeholder="Include your order number and device if relevant."></textarea></label>
        <button class="btn btn-primary">Send</button>
    </form>
    <section class="card">
        <h2>Other ways to reach us</h2>
        <ul class="list plain">
            <?php if ($m = setting('support_email')) : ?><li><?= icon('mail', 18) ?> <a href="mailto:<?= e($m) ?>"><?= e($m) ?></a></li><?php endif; ?>
            <?php if ($w = setting('support_whatsapp')) : ?><li><?= icon('chat', 18) ?> <a href="https://wa.me/<?= e(preg_replace('/\D/', '', $w)) ?>" target="_blank" rel="noopener">WhatsApp <?= e($w) ?></a></li><?php endif; ?>
            <?php if ($t = setting('telegram_url')) : ?><li><?= icon('chat', 18) ?> <a href="<?= e($t) ?>" target="_blank" rel="noopener">Telegram</a></li><?php endif; ?>
            <li><?= icon('doc', 18) ?> <a href="<?= e(url('faq')) ?>">Read the FAQ</a></li>
        </ul>
        <h2 class="mt">Your messages</h2>
        <?php if (!$messages) : ?><p class="muted">No messages yet.</p><?php endif; ?>
        <ul class="list"><?php foreach ($messages as $m) : ?><li><span><strong><?= e($m['subject']) ?></strong><small class="muted"><?= e(fmt_date($m['created_at'], true)) ?></small></span></li><?php endforeach; ?></ul>
    </section>
</div>
