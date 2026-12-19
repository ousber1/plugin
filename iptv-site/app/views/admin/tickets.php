<?php defined('APP') || exit; $tl = ['open' => 'Open', 'answered' => 'Answered', 'closed' => 'Closed']; ?>
<div class="a-title"><div><h1>Support tickets</h1><p>Customer tickets and contact-form messages. Replies are shown in the customer portal and sent by email.</p></div></div>
<nav class="a-tabs">
    <?php foreach (['open' => ['Open', $tc['o']], 'answered' => ['Answered', $tc['a']], 'closed' => ['Closed', $tc['c']], 'all' => ['All', $tc['t']]] as $k => [$l, $n]) : ?>
        <a href="<?= e(url('admin/messages?status=' . $k)) ?>"<?= $st === $k ? ' aria-current="page"' : '' ?>><?= e($l) ?> (<?= (int) $n ?>)</a>
    <?php endforeach; ?>
</nav>
<section class="a-card">
    <form class="a-filters" method="get"><input type="hidden" name="status" value="<?= e($st) ?>"><input type="search" name="q" value="<?= e($q) ?>" placeholder="Search subject, email, name or #id"><button class="btn btn-ghost btn-sm">Search</button></form>
    <?php if (!$rows) : ?><p class="muted">No tickets here.</p><?php else : ?>
    <div class="t-wrap"><table class="a-table">
        <thead><tr><th>#</th><th>Subject</th><th>Customer</th><th>Category</th><th>Replies</th><th>Updated</th><th>Status</th></tr></thead>
        <tbody><?php foreach ($rows as $r) : ?><tr<?= $r['is_read'] ? '' : ' class="unread"' ?>>
            <td>#<?= (int) $r['id'] ?></td>
            <td><a href="<?= e(url('admin/messages/' . $r['id'])) ?>"><strong><?= e($r['subject']) ?></strong></a><?= $r['is_read'] ? '' : ' <span class="pill pill-info">New</span>' ?></td>
            <td><?= e($r['name']) ?><small class="muted d-block"><?= e($r['email']) ?><?= $r['user_id'] ? '' : ' · contact form' ?></small></td>
            <td><?= e($r['category'] ?: '—') ?></td>
            <td><?= (int) $r['replies'] ?></td>
            <td><small><?= e(fmt_date($r['updated_at'] ?: $r['created_at'], true)) ?></small></td>
            <td><span class="pill pill-<?= ['open' => 'warn', 'answered' => 'ok', 'closed' => ''][$r['status']] ?? '' ?>"><?= e($tl[$r['status']] ?? $r['status']) ?></span></td>
        </tr><?php endforeach; ?></tbody>
    </table></div><?php endif; ?>
</section>
