<?php defined('APP') || exit; ?>
<div class="a-title"><div><h1>Messages</h1><p>Contact form and customer support messages. Reply by email.</p></div></div>
<section class="a-card">
<?php if (!$rows) : ?><p class="muted">No messages.</p><?php endif; ?>
<div class="msgs"><?php foreach ($rows as $m) : ?>
    <article class="msg<?= $m['is_read'] ? '' : ' unread' ?>">
        <header><strong><?= e($m['subject']) ?></strong><time class="muted small"><?= e(fmt_date($m['created_at'], true)) ?></time></header>
        <p class="small muted"><?= e($m['name']) ?> · <a href="mailto:<?= e($m['email']) ?>?subject=<?= e(rawurlencode('Re: ' . $m['subject'])) ?>"><?= e($m['email']) ?></a><?= $m['user_id'] ? ' · <a href="' . e(url('admin/customers/' . $m['user_id'])) . '">customer</a>' : '' ?></p>
        <p><?= nl2br(e($m['body'])) ?></p>
    </article>
<?php endforeach; ?></div>
</section>
