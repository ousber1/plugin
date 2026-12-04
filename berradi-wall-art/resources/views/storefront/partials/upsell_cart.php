<?php
/** v2.3 "Complétez votre commande": missing items of a started pack and the add-ons chosen by the owner. Var: $upsell */
$packs = $upsell['packs'] ?? [];
$addons = $upsell['addons'] ?? [];
if ($packs === [] && $addons === []) {
    return;
}
?>
<div class="upsell-cart mt-4">
    <h2 class="h6 text-uppercase ls-1 mb-3"><i class="bi bi-stars text-gold me-1"></i><?= e(__('packs.complete_title')) ?></h2>
    <?php foreach ($packs as $pk): ?>
        <div class="card-bwa upsell-pack mb-3">
            <div class="card-body">
                <p class="mb-2"><span class="badge-status is-success me-1">−<?= e($pk['percent']) ?> %</span><strong><?= e($pk['name']) ?></strong></p>
                <p class="small text-muted-bwa mb-2"><?= e(__('packs.complete_hint', ['n' => count($pk['missing'])])) ?></p>
                <div class="d-flex flex-wrap gap-2 align-items-center">
                    <?php foreach ($pk['missing'] as $it): ?>
                        <?php if ($it['one_click']): ?>
                            <form method="post" action="<?= e(route('cart.add_many')) ?>" class="upsell-chip">
                                <?= csrf_field() ?><input type="hidden" name="items[]" value="<?= (int) $it['product_id'] ?><?= $it['variant_id'] ? ':' . (int) $it['variant_id'] : '' ?>">
                                <?php if ($it['image']): ?><img src="<?= e($it['image']) ?>" alt="" loading="lazy"><?php endif; ?>
                                <span><?= e($it['title']) ?><small><?= e(money($it['unit_price'])) ?></small></span>
                                <button class="btn btn-sm btn-bwa" type="submit"><i class="bi bi-plus-lg"></i> <?= e(__('packs.add')) ?></button>
                            </form>
                        <?php else: ?>
                            <a class="upsell-chip" href="<?= e($it['url']) ?>">
                                <?php if ($it['image']): ?><img src="<?= e($it['image']) ?>" alt="" loading="lazy"><?php endif; ?>
                                <span><?= e($it['title']) ?><small><?= e(money($it['unit_price'])) ?></small></span>
                                <span class="btn btn-sm btn-outline-bwa"><?= e(__('packs.choose')) ?></span>
                            </a>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
    <?php if ($addons !== []): ?>
        <div class="upsell-addons">
            <?php foreach ($addons as $it): ?>
                <?php if ($it['one_click']): ?>
                    <form method="post" action="<?= e(route('cart.add_many')) ?>" class="upsell-chip">
                        <?= csrf_field() ?><input type="hidden" name="items[]" value="<?= (int) $it['product_id'] ?><?= $it['variant_id'] ? ':' . (int) $it['variant_id'] : '' ?>">
                        <?php if ($it['image']): ?><img src="<?= e($it['image']) ?>" alt="" loading="lazy"><?php endif; ?>
                        <span><?= e($it['title']) ?><?= $it['variant_name'] !== '' ? ' · ' . e($it['variant_name']) : '' ?><small><?= e(money($it['unit_price'])) ?></small></span>
                        <button class="btn btn-sm btn-outline-bwa" type="submit" aria-label="<?= e(__('packs.add') . ' ' . $it['title']) ?>"><i class="bi bi-plus-lg"></i></button>
                    </form>
                <?php else: ?>
                    <a class="upsell-chip" href="<?= e($it['url']) ?>">
                        <?php if ($it['image']): ?><img src="<?= e($it['image']) ?>" alt="" loading="lazy"><?php endif; ?>
                        <span><?= e($it['title']) ?><small><?= e(money($it['unit_price'])) ?></small></span>
                        <i class="bi bi-chevron-<?= is_rtl() ? 'left' : 'right' ?>"></i>
                    </a>
                <?php endif; ?>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
