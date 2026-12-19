<?php defined('APP') || exit; $posts = App\DB::all('SELECT slug, title, excerpt, published_at FROM posts WHERE published = 1 ORDER BY published_at DESC LIMIT ' . max(1, min(12, (int) $d['count']))); if (!$posts) { return; } ?>
<section<?= $attrs ?>><div class="wrap">
    <?php include __DIR__ . '/../partials/sec-head.php'; ?>
    <div class="post-grid"><?php foreach ($posts as $p) : ?><article class="post-card"><time><?= e(fmt_date($p['published_at'])) ?></time><h3><a href="<?= e(url('blog/' . $p['slug'])) ?>"><?= e($p['title']) ?></a></h3><p><?= e($p['excerpt']) ?></p></article><?php endforeach; ?></div>
</div></section>
