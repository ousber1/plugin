<?php defined('APP') || exit; ?>
<a class="p-back" href="<?= e(url('account/support')) ?>">← All tickets</a>
<div class="p-head row"><div><h1><?= e($t['subject']) ?></h1><p>Ticket #<?= (int) $t['id'] ?> · <?= e($t['category'] ?: 'General') ?><?= $t['order_number'] ? ' · Order ' . e($t['order_number']) : '' ?> · opened <?= e(fmt_date($t['created_at'], true)) ?></p></div>
    <?php include __DIR__ . '/../partials/ticket-status.php'; ?></div>
<section class="p-card thread">
    <div class="msg me"><div class="msg-meta"><strong>You</strong><time><?= e(fmt_date($t['created_at'], true)) ?></time></div><div class="msg-body"><?= nl2br(e($t['body'])) ?></div></div>
    <?php foreach ($replies as $r) : ?>
        <div class="msg <?= $r['is_staff'] ? 'staff' : 'me' ?>"><div class="msg-meta"><strong><?= $r['is_staff'] ? e(setting('site_name')) . ' support' : 'You' ?></strong><time><?= e(fmt_date($r['created_at'], true)) ?></time></div><div class="msg-body"><?= nl2br(e($r['body'])) ?></div></div>
    <?php endforeach; ?>
</section>
<form class="p-card form" method="post" action="<?= e(url('account/support/' . $t['id'] . '/reply')) ?>">
    <?= App\Csrf::field() ?>
    <label><?= $t['status'] === 'closed' ? 'Reply to reopen this ticket' : 'Your reply' ?><textarea name="message" rows="4" required maxlength="5000"></textarea></label>
    <div class="btn-row"><button class="btn btn-primary"><?= icon('send', 16) ?> Send reply</button></div>
</form>
<?php if ($t['status'] !== 'closed') : ?>
<form method="post" action="<?= e(url('account/support/' . $t['id'] . '/close')) ?>" class="right"><?= App\Csrf::field() ?><button class="link">Mark as solved and close</button></form>
<?php endif; ?>
