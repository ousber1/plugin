<?php defined('APP') || exit; require_once __DIR__ . '/../partials/icon.php';
$h1 = 'Contact us'; $sub = 'Questions about plans, payments or setup? Send us a message.'; $crumbs = ['Contact'];
include __DIR__ . '/../partials/page-head.php'; ?>
<section class="section"><div class="wrap contact-grid">
    <form class="card form" method="post" action="<?= e(url('contact')) ?>">
        <?= App\Csrf::field() ?>
        <div class="hp" aria-hidden="true"><label>Website <input name="website" tabindex="-1" autocomplete="off"></label></div>
        <div class="row2">
            <label>Your name<input name="name" required maxlength="80" value="<?= e($user['name'] ?? '') ?>" autocomplete="name"></label>
            <label>Email<input type="email" name="email" required value="<?= e($user['email'] ?? '') ?>" autocomplete="email"></label>
        </div>
        <label>Subject<input name="subject" maxlength="190"></label>
        <label>Message<textarea name="message" rows="6" required minlength="10"></textarea></label>
        <button class="btn btn-primary">Send message</button>
    </form>
    <aside class="contact-side">
        <?php if ($m = setting('support_email')) : ?><div class="info"><?= icon('mail', 22) ?><h3>Email</h3><p><a href="mailto:<?= e($m) ?>"><?= e($m) ?></a></p></div><?php endif; ?>
        <?php if ($w = setting('support_whatsapp')) : ?><div class="info"><?= icon('chat', 22) ?><h3>WhatsApp</h3><p><a href="https://wa.me/<?= e(preg_replace('/\D/', '', $w)) ?>" rel="noopener" target="_blank"><?= e($w) ?></a></p></div><?php endif; ?>
        <?php if ($t = setting('telegram_url')) : ?><div class="info"><?= icon('chat', 22) ?><h3>Telegram</h3><p><a href="<?= e($t) ?>" rel="noopener" target="_blank">Message us on Telegram</a></p></div><?php endif; ?>
        <div class="info"><?= icon('clock', 22) ?><h3>Response time</h3><p>We usually reply within a few hours.</p></div>
    </aside>
</div></section>
