<?php
/** Liste de produits : catégorie, recherche ou favoris. */
use App\Services\Portal\Portal;

$heading = !empty($favoritesPage) ? t('op.favorites') : ($cat ? Portal::localized($cat, 'name') : t('op.search_results', ['q' => (string) ($q ?? '')]));
?>
<nav class="small mb-2"><a href="<?= e(url('client')) ?>" class="op-muted text-decoration-none"><?= e(t('op.catalogue')) ?></a> <i class="bi bi-chevron-right op-muted"></i> <?= e($heading) ?></nav>
<div class="op-title"><div><h1><?= e($heading) ?></h1><?php if ($cat && Portal::localized($cat, 'description') !== ''): ?><p><?= e(Portal::localized($cat, 'description')) ?></p><?php endif; ?></div>
  <form method="get" action="<?= e(url('client/search')) ?>" class="op-search d-flex" style="max-width:20rem"><i class="bi bi-search"></i><input type="search" name="q" value="<?= e((string) ($q ?? '')) ?>" placeholder="<?= e(t('op.search_ph')) ?>" aria-label="<?= e(t('op.search')) ?>"></form>
</div>
<div class="op-chips">
  <?php foreach ($categories as $c): ?><a class="<?= $cat && (int) $cat['id'] === (int) $c['id'] ? 'active' : '' ?>" href="<?= e(url('client/c/' . $c['slug'])) ?>"><i class="bi <?= e($c['icon']) ?>"></i> <?= e(Portal::localized($c, 'name')) ?></a><?php endforeach; ?>
</div>
<?php if (!$products): ?>
  <div class="op-card op-empty"><i class="bi bi-search"></i><?= e(!empty($favoritesPage) ? t('op.no_favorites') : t('op.no_products')) ?>
    <div class="mt-3"><a class="btn op-btn-brand" href="<?= e(url('client')) ?>"><?= e(t('op.browse')) ?></a></div></div>
<?php else: ?>
  <div class="op-products"><?php foreach ($products as $p): ?><?php require __DIR__ . '/_card.php'; ?><?php endforeach; ?></div>
<?php endif; ?>
