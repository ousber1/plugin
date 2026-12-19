<?php defined('APP') || exit;
$h1 = $title; $crumbs = [$title]; include __DIR__ . '/../partials/page-head.php'; ?>
<section class="section"><div class="wrap narrow prose">
<?php if (isset($html)) : ?><?= $html ?><?php else : ?>
    <?php foreach (preg_split('/\n\s*\n/', trim($text)) as $para) : ?><p><?= nl2br(rich($para)) ?></p><?php endforeach; ?>
<?php endif; ?>
</div></section>
