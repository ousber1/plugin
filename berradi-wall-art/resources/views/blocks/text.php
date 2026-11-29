<?php
/** Block: formatted text. */
use App\Services\PageBuilder\Markup;

$html = Markup::html($d['body']);
if ($html === '' && $d['title'] === '') {
    return;
}
?>
<div class="pb-text">
    <?php if ($d['title'] !== ''): ?><h2 class="section-title h3 mb-3"><?= e($d['title']) ?></h2><?php endif; ?>
    <div class="pb-prose<?= $d['columns'] === '2' ? ' pb-cols-2' : '' ?>" dir="auto"><?= $html ?></div>
</div>
