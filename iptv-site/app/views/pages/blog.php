<?php defined('APP') || exit;
$h1 = 'Blog'; $sub = 'Setup guides, tips and news.'; $crumbs = ['Blog']; include __DIR__ . '/../partials/page-head.php'; ?>
<section class="section"><div class="wrap">
    <?php if (!$posts) : ?><p class="empty">No articles yet.</p><?php endif; ?>
    <div class="post-grid"><?php foreach ($posts as $p) : ?><article class="post-card"><time datetime="<?= e(substr((string) $p['published_at'], 0, 10)) ?>"><?= e(fmt_date($p['published_at'])) ?></time><h2 class="h3"><a href="<?= e(url('blog/' . $p['slug'])) ?>"><?= e($p['title']) ?></a></h2><p><?= e($p['excerpt']) ?></p><a class="more" href="<?= e(url('blog/' . $p['slug'])) ?>">Read more →</a></article><?php endforeach; ?></div>
    <?php if ($pages > 1) : ?><nav class="pager"><?php for ($i = 1; $i <= $pages; $i++) : ?><a href="<?= e(url('blog' . ($i > 1 ? '?page=' . $i : ''))) ?>"<?= $i === $page ? ' aria-current="page"' : '' ?>><?= $i ?></a><?php endfor; ?></nav><?php endif; ?>
</div></section>
