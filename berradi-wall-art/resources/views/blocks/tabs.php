<?php
/** Block: tabs. */
use App\Services\PageBuilder\Markup;

$items = array_values(array_filter($d['items'], fn ($i) => $i['title'] !== ''));
if ($items === []) {
    return;
}
?>
<?php if ($d['title'] !== ''): ?><h2 class="section-title mb-4"><?= e($d['title']) ?></h2><?php endif; ?>
<div class="pb-tabs pb-tabs-<?= e($d['look']) ?>">
    <ul class="nav" role="tablist">
        <?php foreach ($items as $i => $it): ?>
            <li class="nav-item" role="presentation"><button class="nav-link<?= $i === 0 ? ' active' : '' ?>" id="<?= e($id . '-t' . $i) ?>" data-bs-toggle="tab" data-bs-target="#<?= e($id . '-p' . $i) ?>" type="button" role="tab" aria-controls="<?= e($id . '-p' . $i) ?>" aria-selected="<?= $i === 0 ? 'true' : 'false' ?>"><?= e($it['title']) ?></button></li>
        <?php endforeach; ?>
    </ul>
    <div class="tab-content">
        <?php foreach ($items as $i => $it): ?>
            <div class="tab-pane fade<?= $i === 0 ? ' show active' : '' ?> pb-prose" id="<?= e($id . '-p' . $i) ?>" role="tabpanel" aria-labelledby="<?= e($id . '-t' . $i) ?>" dir="auto"><?= Markup::html($it['body']) ?></div>
        <?php endforeach; ?>
    </div>
</div>
