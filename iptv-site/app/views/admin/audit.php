<?php defined('APP') || exit; $pages = max(1, (int) ceil($total / 50)); ?>
<div class="a-title"><div><h1>Audit log</h1><p>Every sensitive action: who, when, what and from where. Secrets are never recorded.</p></div></div>
<form class="a-filters" method="get" action="<?= e(url('admin/audit')) ?>">
    <input type="search" name="q" value="<?= e(query('q')) ?>" placeholder="Search target, details, IP or email…">
    <select name="action"><option value="">All actions</option><?php foreach ($actions as $a) : ?><option value="<?= e($a['action']) ?>"<?= query('action') === $a['action'] ? ' selected' : '' ?>><?= e(ucfirst(str_replace('_', ' ', $a['action']))) ?> (<?= (int) $a['n'] ?>)</option><?php endforeach; ?></select>
    <button class="btn btn-primary btn-sm">Filter</button>
</form>
<section class="a-card">
    <?php if (!$rows) : ?><p class="muted">No entries.</p><?php else : ?>
    <div class="t-wrap"><table class="a-table">
        <thead><tr><th>When (UTC)</th><th>Action</th><th>Target</th><th>By</th><th>Details</th><th>IP</th></tr></thead>
        <tbody><?php foreach ($rows as $r) : ?><tr>
            <td class="nowrap"><?= e(fmt_date($r['created_at'], true)) ?></td>
            <td><span class="pill"><?= e(ucfirst(str_replace('_', ' ', $r['action']))) ?></span></td>
            <td><?= e($r['target']) ?></td>
            <td><?= $r['user_id'] ? e($r['email'] ?? ('#' . $r['user_id'])) : '<span class="muted">System</span>' ?></td>
            <td><small class="muted mono"><?= e(mb_substr((string) $r['context'], 0, 160)) ?></small></td>
            <td><small class="muted"><?= e($r['ip']) ?></small></td>
        </tr><?php endforeach; ?></tbody>
    </table></div>
    <?php if ($pages > 1) : ?><nav class="pager"><?php for ($i = 1; $i <= min($pages, 50); $i++) : ?><a href="<?= e(url('admin/audit?' . http_build_query(['q' => query('q'), 'action' => query('action'), 'page' => $i]))) ?>"<?= $i === $page ? ' aria-current="page"' : '' ?>><?= $i ?></a><?php endfor; ?></nav><?php endif; ?>
    <?php endif; ?>
</section>
