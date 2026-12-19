<?php
/** Carte produit. Variables : $p, $favorites, $customerId, $pc */
use App\Services\Portal\Portal;
use App\Services\Portal\PortalCatalog;

$from = PortalCatalog::startingPrice($p, (int) ($customerId ?? 0));
$isFav = in_array((int) $p['id'], (array) ($favorites ?? []), true);
?>
<article class="op-product">
  <?php if ((int) $p['is_featured']): ?><span class="op-tag"><?= e(t('op.popular')) ?></span><?php endif; ?>
  <?php if (!empty($pc)): ?>
    <form method="post" action="<?= e(url('client/favorite/' . $p['id'])) ?>" class="op-fav-form"><?= csrf_field() ?>
      <button class="op-fav" aria-pressed="<?= $isFav ? 'true' : 'false' ?>" aria-label="<?= e(t('op.favorite')) ?>"><i class="bi <?= $isFav ? 'bi-heart-fill' : 'bi-heart' ?>"></i></button>
    </form>
  <?php endif; ?>
  <a href="<?= e(url('client/p/' . $p['slug'])) ?>">
    <div class="op-pimg"><?php if ($p['images']): ?><img src="<?= e(asset($p['images'][0])) ?>" alt="" loading="lazy"><?php else: ?><i class="bi bi-image"></i><?php endif; ?></div>
    <div class="op-pbody">
      <span class="cat"><?= e(Portal::localized(['x_fr' => $p['category_fr'], 'x_ar' => $p['category_ar']], 'x')) ?></span>
      <span class="name"><?= e(Portal::localized($p, 'name')) ?></span>
      <span class="sum"><?= e(Portal::localized($p, 'summary')) ?></span>
      <div class="op-price">
        <?php if ($from !== null): ?><span><small><?= e(t('op.from')) ?></small> <b><?= e(Portal::money($from)) ?></b></span><small><?= e(t('op.ttc')) ?></small>
        <?php else: ?><b><?= e(t('op.on_quote')) ?></b><small><i class="bi bi-clock"></i> <?= e(t('op.days', ['n' => (int) $p['production_days']])) ?></small><?php endif; ?>
      </div>
    </div>
  </a>
</article>
