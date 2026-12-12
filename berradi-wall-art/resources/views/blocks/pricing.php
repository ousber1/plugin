<?php
/** Block: offers / packs with prices entered by the owner. */
use App\Services\PageBuilder\Markup;

$items = array_values(array_filter($d['items'], fn ($i) => $i['name'] !== ''));
if ($items === []) {
    return;
}
?>
<?php if ($d['title'] !== ''): ?><h2 class="section-title mb-4"><?= e($d['title']) ?></h2><?php endif; ?>
<div class="row g-4 justify-content-center pb-pricing">
    <?php foreach ($items as $it): $features = array_values(array_filter(array_map('trim', explode("\n", (string) $it['features'])))); ?>
        <div class="col-md-6 col-lg-<?= count($items) >= 4 ? 3 : 4 ?>">
            <div class="pb-plan<?= $it['featured'] ? ' is-featured' : '' ?>">
                <?php if ($it['featured']): ?><span class="pb-plan-badge"><?= e(__('pb.recommended')) ?></span><?php endif; ?>
                <h3 class="h5"><?= e($it['name']) ?></h3>
                <?php if ($it['price'] !== ''): ?><p class="pb-plan-price"><strong><?= e($it['price']) ?></strong><?php if ($it['period'] !== ''): ?> <small><?= e($it['period']) ?></small><?php endif; ?></p><?php endif; ?>
                <?php if ($features !== []): ?><ul><?php foreach ($features as $ft): ?><li><i class="bi bi-check2"></i><?= e($ft) ?></li><?php endforeach; ?></ul><?php endif; ?>
                <?php if ($it['button'] !== '' && $it['url'] !== ''): ?><a class="btn <?= $it['featured'] ? 'btn-gold' : 'btn-outline-bwa' ?> w-100 mt-auto" href="<?= e(Markup::href($it['url'])) ?>"><?= e($it['button']) ?></a><?php endif; ?>
            </div>
        </div>
    <?php endforeach; ?>
</div>
