<?php
/**
 * Gabarit de l'espace client SMART ORDER PORTAL PRO : marque de l'entreprise, navigation,
 * panier, notifications, FR/AR (RTL), navigation mobile en bas d'écran.
 * Variables : $content, $title, $pc (compte connecté ou null), $scripts
 */
use App\Core\Lang;
use App\Core\Request;
use App\Core\Session;
use App\Services\BonDesigner\BonCompany;
use App\Services\Portal\PortalNotifier;

$co = BonCompany::profile();
$ar = Lang::locale() === 'ar';
$coName = $ar && $co['name_ar'] !== '' ? $co['name_ar'] : ($co['name'] ?: 'HO CREATIVE');
$route = Request::route();
$cartCount = count((array) Session::get('portal_cart', []));
$unread = !empty($pc) ? PortalNotifier::unread((int) $pc['id']) : 0;
$nav = static fn(string $r) => $route === $r || str_starts_with($route, $r . '/') ? ' active' : '';
?>
<!doctype html>
<html lang="<?= e(Lang::locale()) ?>" dir="<?= e(Lang::dir()) ?>">
<head>
<?php \App\Core\View::partial('head', ['title' => $title ?? '']); ?>
<?php if ($ar): ?><link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.rtl.min.css" rel="stylesheet">
<link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700;800&display=swap" rel="stylesheet"><?php endif; ?>
<link rel="stylesheet" href="<?= e(asset('css/portal.css')) ?>">
<meta name="referrer" content="same-origin">
<style>:root { --op-brand: <?= e($co['brand'] ?: '#7c3aed') ?>; --op-brand2: <?= e($co['brand2'] ?: '#ec4899') ?>; }</style>
</head>
<body class="op-body<?= $ar ? ' op-ar' : '' ?>">
  <header class="op-top">
    <div class="container-xl op-top-in">
      <a class="op-brand" href="<?= e(url('client')) ?>">
        <?php if ($co['logo'] !== '' && $co['logo_path']): ?><img src="<?= e(asset($co['logo'])) ?>" alt=""><?php else: ?><span class="op-mono"><?= e(mb_substr($coName, 0, 2)) ?></span><?php endif; ?>
        <span class="d-none d-sm-inline"><strong><?= e($coName) ?></strong><small><?= e(t('op.brand_sub')) ?></small></span>
      </a>
      <form class="op-search d-none d-lg-flex" method="get" action="<?= e(url('client/search')) ?>" role="search">
        <i class="bi bi-search"></i><input type="search" name="q" value="<?= e((string) ($_GET['q'] ?? '')) ?>" placeholder="<?= e(t('op.search_ph')) ?>" aria-label="<?= e(t('op.search')) ?>">
      </form>
      <nav class="op-links d-none d-md-flex">
        <a class="<?= $route === 'client' || str_starts_with($route, 'client/c/') || str_starts_with($route, 'client/p/') ? 'active' : '' ?>" href="<?= e(url('client')) ?>"><?= e(t('op.catalogue')) ?></a>
        <?php if (!empty($pc)): ?>
          <a class="<?= trim($nav('client/dashboard')) ?>" href="<?= e(url('client/dashboard')) ?>"><?= e(t('op.dashboard')) ?></a>
          <a class="<?= trim($nav('client/orders')) ?>" href="<?= e(url('client/orders')) ?>"><?= e(t('op.my_orders')) ?></a>
          <?php if (\App\Services\Stationery\StationeryPortal::enabled()): ?><a class="<?= trim($nav('client/papeterie')) ?>" href="<?= e(url('client/papeterie')) ?>"><?= e(t('st.c.nav')) ?></a><?php endif; ?>
          <a class="<?= trim($nav('client/qr')) ?>" href="<?= e(url('client/qr')) ?>"><?= e(t('qr.c.nav')) ?></a>
          <?php if (\App\Services\Nfc\NfcSetup::tablesExist()): ?><a class="<?= trim($nav('client/nfc')) ?>" href="<?= e(url('client/nfc')) ?>"><?= e(t('nfc.c.nav')) ?></a><?php endif; ?>
        <?php endif; ?>
      </nav>
      <div class="op-actions">
        <form method="post" action="<?= e(url('client/lang')) ?>" class="op-lang"><?= csrf_field() ?><input type="hidden" name="back" value="<?= e($route) ?>">
          <button name="lang" value="<?= $ar ? 'fr' : 'ar' ?>" class="btn btn-sm btn-light" title="<?= e(t('op.language')) ?>"><?= $ar ? 'FR' : 'ع' ?></button>
        </form>
        <?php if (!empty($pc)): ?>
          <a class="op-icon" href="<?= e(url('client/notifications')) ?>" aria-label="<?= e(t('op.notifications')) ?>"><i class="bi bi-bell"></i><?php if ($unread): ?><span class="op-dot"><?= $unread ?></span><?php endif; ?></a>
        <?php endif; ?>
        <a class="op-icon" href="<?= e(url('client/cart')) ?>" aria-label="<?= e(t('op.cart')) ?>"><i class="bi bi-bag"></i><?php if ($cartCount): ?><span class="op-dot"><?= $cartCount ?></span><?php endif; ?></a>
        <?php if (!empty($pc)): ?>
          <div class="dropdown">
            <button class="op-avatar" data-bs-toggle="dropdown" aria-expanded="false" aria-label="<?= e(t('op.account')) ?>"><?= e(mb_strtoupper(mb_substr((string) $pc['full_name'], 0, 1))) ?></button>
            <ul class="dropdown-menu dropdown-menu-end shadow">
              <li class="px-3 py-2 small"><strong class="d-block"><?= e($pc['full_name']) ?></strong><span class="text-body-secondary"><?= e($pc['email']) ?></span></li>
              <li><hr class="dropdown-divider"></li>
              <li><a class="dropdown-item" href="<?= e(url('client/dashboard')) ?>"><i class="bi bi-speedometer2"></i> <?= e(t('op.dashboard')) ?></a></li>
              <li><a class="dropdown-item" href="<?= e(url('client/orders')) ?>"><i class="bi bi-box-seam"></i> <?= e(t('op.my_orders')) ?></a></li>
              <?php if (\App\Services\Stationery\StationeryPortal::enabled()): ?><li><a class="dropdown-item" href="<?= e(url('client/papeterie')) ?>"><i class="bi bi-journal-bookmark"></i> <?= e(t('st.c.nav')) ?></a></li><?php endif; ?>
              <li><a class="dropdown-item" href="<?= e(url('client/files')) ?>"><i class="bi bi-folder2"></i> <?= e(t('op.my_files')) ?></a></li>
              <li><a class="dropdown-item" href="<?= e(url('client/favorites')) ?>"><i class="bi bi-heart"></i> <?= e(t('op.favorites')) ?></a></li>
              <li><a class="dropdown-item" href="<?= e(url('client/account')) ?>"><i class="bi bi-person-gear"></i> <?= e(t('op.account')) ?></a></li>
              <li><hr class="dropdown-divider"></li>
              <li><form method="post" action="<?= e(url('client/logout')) ?>"><?= csrf_field() ?><button class="dropdown-item text-danger"><i class="bi bi-box-arrow-right"></i> <?= e(t('op.logout')) ?></button></form></li>
            </ul>
          </div>
        <?php else: ?>
          <a class="btn btn-sm op-btn-brand" href="<?= e(url('client/login')) ?>"><i class="bi bi-person"></i> <span class="d-none d-sm-inline"><?= e(t('op.login')) ?></span></a>
        <?php endif; ?>
      </div>
    </div>
  </header>

  <main class="container-xl op-main">
    <?php \App\Core\View::partial('flash'); ?>
    <?= $content ?>
  </main>

  <footer class="op-foot">
    <div class="container-xl d-flex flex-wrap gap-3 justify-content-between">
      <div><strong><?= e($coName) ?></strong><?php if ($co['slogan'] !== ''): ?> — <?= e($co['slogan']) ?><?php endif; ?>
        <div class="small text-body-secondary"><?= e($ar && $co['address_ar'] !== '' ? $co['address_ar'] : $co['address']) ?></div></div>
      <div class="small d-flex flex-wrap gap-3 align-items-center">
        <?php if ($co['phone'] !== ''): ?><a href="tel:<?= e(preg_replace('/[^0-9+]/', '', $co['phone'])) ?>"><i class="bi bi-telephone"></i> <span dir="ltr"><?= e($co['phone']) ?></span></a><?php endif; ?>
        <?php if ($co['whatsapp'] !== ''): ?><a href="https://wa.me/<?= e(preg_replace('/\D/', '', $co['whatsapp'])) ?>" rel="noopener" target="_blank"><i class="bi bi-whatsapp"></i> WhatsApp</a><?php endif; ?>
        <?php if ($co['email'] !== ''): ?><a href="mailto:<?= e($co['email']) ?>"><i class="bi bi-envelope"></i> <?= e($co['email']) ?></a><?php endif; ?>
        <span class="text-body-secondary"><i class="bi bi-shield-lock"></i> <?= e(t('op.secure')) ?></span>
      </div>
    </div>
  </footer>

  <nav class="op-tabbar d-md-none" aria-label="<?= e(t('op.menu')) ?>">
    <a class="<?= $route === 'client' || str_starts_with($route, 'client/c/') || str_starts_with($route, 'client/p/') ? 'active' : '' ?>" href="<?= e(url('client')) ?>"><i class="bi bi-grid"></i><span><?= e(t('op.catalogue')) ?></span></a>
    <a class="<?= trim($nav('client/orders')) ?>" href="<?= e(url('client/orders')) ?>"><i class="bi bi-box-seam"></i><span><?= e(t('op.my_orders')) ?></span></a>
    <a class="<?= trim($nav('client/cart')) ?>" href="<?= e(url('client/cart')) ?>"><i class="bi bi-bag"></i><span><?= e(t('op.cart')) ?></span><?php if ($cartCount): ?><em><?= $cartCount ?></em><?php endif; ?></a>
    <a class="<?= trim($nav('client/dashboard') . $nav('client/account')) ?>" href="<?= e(url(!empty($pc) ? 'client/dashboard' : 'client/login')) ?>"><i class="bi bi-person"></i><span><?= e(!empty($pc) ? t('op.account') : t('op.login')) ?></span></a>
  </nav>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
  <?php foreach ((array) ($scripts ?? []) as $src): ?><script src="<?= e($src) ?>"></script><?php endforeach; ?>
</body>
</html>
