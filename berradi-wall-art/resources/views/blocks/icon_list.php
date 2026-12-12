<?php
/** Block: list with icons. */
use App\Services\PageBuilder\Markup;

$items = array_values(array_filter($d['items'], fn ($i) => $i['text'] !== ''));
if ($items === []) {
    return;
}
?>
<?php if ($d['title'] !== ''): ?><h2 class="section-title h3 mb-3"><?= e($d['title']) ?></h2><?php endif; ?>
<ul class="pb-icon-list is-<?= e($d['direction']) ?>">
    <?php foreach ($items as $it): ?>
        <li><i class="bi bi-<?= e($it['icon']) ?> pb-accent-text"></i><?= $it['url'] !== '' ? '<a href="' . e(Markup::href($it['url'])) . '">' . e($it['text']) . '</a>' : '<span>' . e($it['text']) . '</span>' ?></li>
    <?php endforeach; ?>
</ul>
