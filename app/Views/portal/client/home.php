<?php
/** Accueil du portail : présentation, catégories, produits phares. */
use App\Core\Lang;
use App\Services\Portal\Portal;

$welcome = (string) setting(Lang::locale() === 'ar' ? 'portal_welcome_ar' : 'portal_welcome_fr', '');
?>
<section class="op-hero">
  <h1><?= e(t('op.hero_title')) ?></h1>
  <p><?= e($welcome !== '' ? $welcome : t('op.hero_text')) ?></p>
  <div class="d-flex flex-wrap gap-2 mt-3">
    <a href="#categories" class="btn btn-light fw-semibold"><i class="bi bi-grid"></i> <?= e(t('op.browse')) ?></a>
    <?php if (empty($pc)): ?><a href="<?= e(url('client/register')) ?>" class="btn btn-outline-light"><?= e(t('op.create_account')) ?></a>
    <?php else: ?><a href="<?= e(url('client/orders')) ?>" class="btn btn-outline-light"><i class="bi bi-truck"></i> <?= e(t('op.track_orders')) ?></a><?php endif; ?>
  </div>
  <div class="op-steps">
    <span>1 · <?= e(t('op.step1')) ?></span><span>2 · <?= e(t('op.step2')) ?></span><span>3 · <?= e(t('op.step3')) ?></span><span>4 · <?= e(t('op.step4')) ?></span>
  </div>
</section>

<form class="op-search d-flex d-lg-none mb-3" method="get" action="<?= e(url('client/search')) ?>" role="search">
  <i class="bi bi-search"></i><input type="search" name="q" placeholder="<?= e(t('op.search_ph')) ?>" aria-label="<?= e(t('op.search')) ?>">
</form>

<div class="op-section" id="categories"><h2><?= e(t('op.categories')) ?></h2></div>
<div class="op-cats">
  <?php foreach ($categories as $c): ?>
    <a class="op-cat" href="<?= e(url('client/c/' . $c['slug'])) ?>">
      <i class="bi <?= e($c['icon']) ?>"></i>
      <strong><?= e(Portal::localized($c, 'name')) ?></strong>
      <small><?= e(t('op.n_products', ['n' => (int) $c['products']])) ?></small>
    </a>
  <?php endforeach; ?>
</div>

<?php if ($featured): ?>
  <div class="op-section"><h2><?= e(t('op.featured')) ?></h2></div>
  <div class="op-products">
    <?php foreach ($featured as $p): ?><?php require __DIR__ . '/_card.php'; ?><?php endforeach; ?>
  </div>
<?php endif; ?>

<div class="row g-3 mt-3">
  <?php foreach ([['bi-calculator', 'op.why1'], ['bi-cloud-arrow-up', 'op.why2'], ['bi-patch-check', 'op.why3'], ['bi-geo-alt', 'op.why4']] as [$i, $k]): ?>
    <div class="col-6 col-lg-3"><div class="op-card h-100"><i class="bi <?= $i ?> fs-4" style="color:var(--op-brand)"></i><div class="fw-bold mt-1"><?= e(t($k)) ?></div><div class="small op-muted"><?= e(t($k . '_text')) ?></div></div></div>
  <?php endforeach; ?>
</div>
