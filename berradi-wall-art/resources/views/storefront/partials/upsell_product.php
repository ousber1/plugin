<?php
/** v2.3 product page: packs containing this product, then "Souvent achetés ensemble". Var: $p (product) */
use App\Helpers\Money;
use App\Services\Marketing\Bundles;

if (!(bool) setting('upsell_product_enabled', true)) {
    return;
}
$packs = Bundles::forProduct((int) $p['id']);
$self = Bundles::buyable((int) $p['id']);
$together = $packs === [] ? Bundles::boughtTogether($p, 3) : [];
if ($packs === [] && $together === []) {
    return;
}
?>
<div class="upsell-product pt-3 pb-4">
    <?php foreach (array_slice($packs, 0, 2) as $pk): ?>
        <div class="pack-card card-bwa mb-3">
            <div class="card-body">
                <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
                    <div>
                        <p class="eyebrow mb-1"><?= e(__('packs.eyebrow')) ?></p>
                        <h2 class="h5 mb-1"><?= e($pk['name']) ?></h2>
                        <?php if ($pk['description'] !== ''): ?><p class="small text-muted-bwa mb-0"><?= e($pk['description']) ?></p><?php endif; ?>
                    </div>
                    <span class="badge-status is-success fs-6">−<?= e($pk['percent']) ?> %</span>
                </div>
                <div class="pack-items">
                    <?php foreach ($pk['items'] as $i => $it): ?>
                        <?php if ($i > 0): ?><span class="pack-plus" aria-hidden="true">+</span><?php endif; ?>
                        <a class="pack-item" href="<?= e($it['url']) ?>">
                            <span class="pack-img"><?php if ($it['image']): ?><img src="<?= e($it['image']) ?>" alt="" loading="lazy"><?php else: ?><i class="bi bi-image"></i><?php endif; ?></span>
                            <span class="pack-name"><?= $it['quantity'] > 1 ? (int) $it['quantity'] . ' × ' : '' ?><?= e($it['title']) ?><?= $it['variant_name'] !== '' ? '<small>' . e($it['variant_name']) . '</small>' : '' ?></span>
                            <span class="pack-price"><?= e(money($it['unit_price'])) ?></span>
                        </a>
                    <?php endforeach; ?>
                </div>
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mt-3 pt-3 border-top">
                    <div>
                        <span class="h5 mb-0 me-2"><?= e(money($pk['price'])) ?></span><del class="text-muted-bwa"><?= e(money($pk['full'])) ?></del>
                        <div class="small text-success"><?= e(__('packs.you_save', ['amount' => money($pk['saving'])])) ?></div>
                    </div>
                    <?php if ($pk['one_click']): ?>
                        <form method="post" action="<?= e(route('cart.add_many')) ?>"><?= csrf_field() ?><input type="hidden" name="pack" value="<?= (int) $pk['id'] ?>">
                            <button class="btn btn-bwa" type="submit"><i class="bi bi-bag-plus me-1"></i><?= e(__('packs.add_pack')) ?></button></form>
                    <?php else: ?>
                        <p class="small text-muted-bwa mb-0 pack-note"><i class="bi bi-info-circle me-1"></i><?= e(__('packs.add_one_by_one')) ?></p>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    <?php endforeach; ?>

    <?php if ($together !== []):
        $all = array_merge($self !== null ? [$self] : [], $together);
        $sum = 0;
        foreach ($all as $it) {
            $sum += $it['one_click'] ? Money::toCents($it['unit_price']) : 0;
        } ?>
        <form method="post" action="<?= e(route('cart.add_many')) ?>" class="fbt card-bwa" data-fbt>
            <?= csrf_field() ?>
            <div class="card-body">
                <h2 class="h5 mb-3"><?= e(__('packs.together_title')) ?></h2>
                <div class="fbt-row">
                    <?php foreach ($all as $i => $it): $isSelf = $i === 0 && $self !== null; ?>
                        <?php if ($i > 0): ?><span class="pack-plus" aria-hidden="true">+</span><?php endif; ?>
                        <label class="fbt-item<?= $it['one_click'] ? '' : ' is-choose' ?>">
                            <?php if ($it['one_click']): ?>
                                <input class="form-check-input" type="checkbox" name="items[]" value="<?= (int) $it['product_id'] ?><?= $it['variant_id'] ? ':' . (int) $it['variant_id'] : '' ?>" data-cents="<?= Money::toCents($it['unit_price']) ?>" checked>
                            <?php endif; ?>
                            <span class="pack-img"><?php if ($it['image']): ?><img src="<?= e($it['image']) ?>" alt="" loading="lazy"><?php else: ?><i class="bi bi-image"></i><?php endif; ?></span>
                            <span class="pack-name"><?= $isSelf ? '<em>' . e(__('packs.this_item')) . '</em> ' : '' ?><?= e($it['title']) ?></span>
                            <span class="pack-price"><?= e(money($it['unit_price'])) ?></span>
                            <?php if (!$it['one_click'] && !$isSelf): ?><a class="small" href="<?= e($it['url']) ?>"><?= e(__('packs.choose')) ?></a><?php endif; ?>
                        </label>
                    <?php endforeach; ?>
                </div>
                <?php if ($sum > 0): ?>
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mt-3 pt-3 border-top">
                        <div><?= e(__('packs.together_total')) ?> <strong data-fbt-total data-locale-money="<?= e(money('0')) ?>"><?= e(money(Money::fromCents($sum))) ?></strong></div>
                        <button class="btn btn-outline-bwa" type="submit" data-fbt-btn><i class="bi bi-bag-plus me-1"></i><?= e(__('packs.add_selected')) ?></button>
                    </div>
                <?php endif; ?>
            </div>
        </form>
    <?php endif; ?>
</div>
