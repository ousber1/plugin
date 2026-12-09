<?php
/** Block: icon boxes / cards / numbered steps. */
use App\Services\PageBuilder\Markup;

$items = array_values(array_filter($d['items'], fn ($i) => $i['title'] !== '' || $i['text'] !== ''));
if ($items === []) {
    return;
}
$col = ['2' => 'col-md-6', '3' => 'col-md-6 col-lg-4', '4' => 'col-6 col-lg-3'][$d['columns']] ?? 'col-6 col-lg-3';
?>
<?php if ($d['title'] !== ''): // v3.7: {brand} is replaced by the shop name, *word* is highlighted ?><h2 class="section-title mb-4"><?= \App\Services\HeroStudio::titleHtml(str_replace('{brand}', brand(), $d['title'])) ?></h2><?php endif; ?>
<div class="row g-3 g-lg-4 pb-features pb-look-<?= e($d['look']) ?>">
    <?php foreach ($items as $i => $it): ?>
        <div class="<?= $col ?>">
            <<?= $it['url'] !== '' ? 'a href="' . e(Markup::href($it['url'])) . '"' : 'div' ?> class="pb-feature">
                <span class="pb-feature-icon"><?php if ($d['look'] === 'numbers'): ?><?= $i + 1 ?><?php else: ?><i class="bi bi-<?= e($it['icon']) ?>"></i><?php endif; ?></span>
                <?php if ($it['title'] !== ''): ?><strong class="pb-feature-title"><?= e($it['title']) ?></strong><?php endif; ?>
                <?php if ($it['text'] !== ''): ?><span class="pb-feature-text"><?= nl2br(e($it['text'])) ?></span><?php endif; ?>
            </<?= $it['url'] !== '' ? 'a' : 'div' ?>>
        </div>
    <?php endforeach; ?>
</div>
