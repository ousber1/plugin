<?php
/** Block: 2 to 4 columns (image, title, text, button). */
use App\Services\PageBuilder\Markup;

$items = array_values(array_filter($d['items'], fn ($i) => $i['title'] !== '' || $i['text'] !== '' || $i['image'] !== ''));
if ($items === []) {
    return;
}
$col = ['2' => 'col-md-6', '3' => 'col-md-6 col-lg-4', '4' => 'col-sm-6 col-lg-3'][$d['columns']] ?? 'col-md-4';
?>
<?php if ($d['title'] !== ''): ?><h2 class="section-title mb-4"><?= e($d['title']) ?></h2><?php endif; ?>
<div class="row g-4 pb-columns">
    <?php foreach ($items as $it): ?>
        <div class="<?= $col ?>">
            <div class="pb-column">
                <?php if ($it['image'] !== ''): ?><div class="pb-media pb-ratio-4x3 mb-3"><img src="<?= e(upload_url($it['image'])) ?>" alt="" loading="lazy"></div><?php endif; ?>
                <?php if ($it['title'] !== ''): ?><h3 class="h5"><?= e($it['title']) ?></h3><?php endif; ?>
                <div class="pb-prose small" dir="auto"><?= Markup::html($it['text']) ?></div>
                <?php if ($it['button'] !== '' && $it['url'] !== ''): ?><a class="btn-link-bwa mt-2 d-inline-block" href="<?= e(Markup::href($it['url'])) ?>"><?= e($it['button']) ?> <i class="bi bi-arrow-<?= is_rtl() ? 'left' : 'right' ?>"></i></a><?php endif; ?>
            </div>
        </div>
    <?php endforeach; ?>
</div>
