<?php defined('APP') || exit; ?>
<div class="a-title"><div><a class="muted small" href="<?= e(url('admin/messages')) ?>">← Support tickets</a><h1><?= e($t['subject']) ?></h1><p>#<?= (int) $t['id'] ?> · <?= e($t['category'] ?: 'Contact form') ?> · opened <?= e(fmt_date($t['created_at'], true)) ?></p></div></div>
<div class="a-grid">
    <section class="a-card span2">
        <div class="thread">
            <article class="t-msg cust"><header><strong><?= e($t['name']) ?></strong><time><?= e(fmt_date($t['created_at'], true)) ?></time></header><p><?= nl2br(e($t['body'])) ?></p></article>
            <?php foreach ($replies as $r) : $cls = $r['is_staff'] == 2 ? 'note' : ($r['is_staff'] ? 'staff' : 'cust'); ?>
                <article class="t-msg <?= $cls ?>"><header><strong><?= $r['is_staff'] ? e($r['author'] ?: 'Staff') : e($t['name']) ?></strong><?php if ($cls === 'note') : ?><span class="pill pill-warn">Internal note</span><?php endif; ?><time><?= e(fmt_date($r['created_at'], true)) ?></time></header><p><?= nl2br(e($r['body'])) ?></p></article>
            <?php endforeach; ?>
        </div>
        <form class="form" method="post" action="<?= e(url('admin/messages/' . $t['id'])) ?>">
            <?= App\Csrf::field() ?>
            <label>Message<textarea name="message" rows="5" maxlength="5000" required placeholder="Write a reply to the customer, or an internal note for your team. Never include passwords."></textarea></label>
            <div class="btn-row">
                <button class="btn btn-primary" name="do" value="reply">Send reply</button>
                <label class="check"><input type="checkbox" name="close" value="1"> Close after replying</label>
                <button class="btn btn-ghost" name="do" value="note">Add internal note</button>
            </div>
        </form>
    </section>
    <aside class="a-card">
        <h2>Details</h2>
        <dl class="dl">
            <div><dt>Customer</dt><dd><?= e($t['name']) ?><br><a href="mailto:<?= e($t['email']) ?>"><?= e($t['email']) ?></a><?= $t['user_id'] ? '<br><a href="' . e(url('admin/customers/' . $t['user_id'])) . '">Open customer</a>' : '' ?></dd></div>
            <?php if ($t['order_number']) : ?><div><dt>Order</dt><dd><a href="<?= e(url('admin/orders/' . $t['order_number'])) ?>"><?= e($t['order_number']) ?></a></dd></div><?php endif; ?>
            <?php if ($sub) : ?><div><dt>Account</dt><dd><?= e($sub['nickname']) ?> · <?= e($sub['status']) ?><br><small class="muted">Expires <?= e(fmt_date($sub['expires_at'])) ?></small></dd></div><?php endif; ?>
        </dl>
        <form class="form" method="post" action="<?= e(url('admin/messages/' . $t['id'])) ?>"><?= App\Csrf::field() ?><input type="hidden" name="do" value="status">
            <label>Status<select name="status" onchange="this.form.submit()"><?php foreach (['open' => 'Open', 'answered' => 'Answered', 'closed' => 'Closed'] as $k => $l) : ?><option value="<?= $k ?>"<?= $t['status'] === $k ? ' selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></label>
            <noscript><button class="btn btn-ghost btn-sm">Update</button></noscript>
        </form>
        <?php if ($others) : ?><h3>Other tickets</h3><ul class="a-list"><?php foreach ($others as $o) : ?><li><a href="<?= e(url('admin/messages/' . $o['id'])) ?>">#<?= (int) $o['id'] ?> <?= e($o['subject']) ?></a><small class="muted"> · <?= e($o['status']) ?></small></li><?php endforeach; ?></ul><?php endif; ?>
    </aside>
</div>
