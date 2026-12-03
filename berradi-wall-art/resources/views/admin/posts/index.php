<?php $this->layout('layouts/admin', ['title' => __('blog.admin_title')]); ?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <span class="small text-muted-bwa"><?= e(__('blog.admin_intro')) ?></span>
    <div class="d-flex gap-2"><a class="btn btn-sm btn-outline-bwa" href="<?= e(route('blog.index')) ?>" target="_blank" rel="noopener"><i class="bi bi-box-arrow-up-right me-1"></i><?= e(__('blog.view_blog')) ?></a>
    <a class="btn btn-sm btn-bwa" href="<?= e(route('admin.posts.create')) ?>"><i class="bi bi-plus-lg me-1"></i><?= e(__('blog.new')) ?></a></div>
</div>
<?php if ($rows === []): ?>
    <div class="admin-card"><div class="card-body"><div class="empty-state"><i class="bi bi-journal-richtext"></i><?= e(__('blog.admin_none')) ?></div></div></div>
<?php else: ?>
    <div class="admin-card"><div class="table-responsive"><table class="table admin-table mb-0">
        <thead><tr><th><?= e(__('blog.a_title')) ?></th><th><?= e(__('blog.a_category')) ?></th><th><?= e(__('blog.a_status')) ?></th><th><?= e(__('blog.a_date')) ?></th><th class="text-end"><?= e(__('blog.a_views')) ?></th></tr></thead>
        <tbody>
        <?php foreach ($rows as $r): $live = $r['status'] === 'published' && $r['published_at'] !== null && strtotime((string) $r['published_at']) <= time(); ?>
            <tr>
                <td><a class="fw-semibold" href="<?= e(route('admin.posts.edit', ['id' => $r['id']])) ?>"><?= e($r['title']) ?></a><span class="d-block small text-muted-bwa">/blog/<?= e($r['slug']) ?></span></td>
                <td class="small"><?= e(__('blog.cat_' . $r['category'])) ?></td>
                <td><span class="badge-status <?= $live ? 'is-success' : 'is-muted' ?>"><?= e(__($r['status'] === 'draft' ? 'blog.s_draft' : ($live ? 'blog.s_live' : 'blog.s_scheduled'))) ?></span></td>
                <td class="small"><?= $r['published_at'] ? e(format_date((string) $r['published_at'])) : '—' ?></td>
                <td class="text-end small"><?= (int) $r['views'] ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div></div>
<?php endif; ?>
