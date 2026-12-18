<?php
/**
 * Gabarit du portail client CLIENT PROOF APPROVAL PRO (sans compte) : identité de l'entreprise,
 * langue FR/AR (RTL), messages flash, visionneuse.
 * Variables : $content, $title, $pr (optionnel), $slug (optionnel)
 */
use App\Core\Lang;
use App\Services\BonDesigner\BonCompany;

$co = BonCompany::profile();
$ar = Lang::locale() === 'ar';
$coName = $ar && $co['name_ar'] !== '' ? $co['name_ar'] : ($co['name'] ?: 'HO CREATIVE');
?>
<!doctype html>
<html lang="<?= e(Lang::locale()) ?>" dir="<?= e(Lang::dir()) ?>">
<head>
<?php \App\Core\View::partial('head', ['title' => $title ?? '']); ?>
<?php if ($ar): ?><link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.rtl.min.css" rel="stylesheet"><?php endif; ?>
<link rel="stylesheet" href="<?= e(asset('css/proofs.css')) ?>">
<meta name="referrer" content="no-referrer">
<style>:root { --cp-brand: <?= e($co['brand']) ?>; --cp-brand2: <?= e($co['brand2']) ?>; }</style>
</head>
<body class="cpp-body">
  <header class="cpp-top">
    <div class="container-xl d-flex justify-content-between align-items-center gap-3">
      <div class="d-flex align-items-center gap-2 min-w-0">
        <?php if ($co['logo'] !== '' && $co['logo_path']): ?><img class="cpp-logo" src="<?= e(asset($co['logo'])) ?>" alt="<?= e($coName) ?>"><?php endif; ?>
        <div class="min-w-0"><strong class="d-block text-truncate"><?= e($coName) ?></strong>
          <?php if ($co['slogan'] !== ''): ?><span class="small opacity-75 d-none d-sm-block text-truncate"><?= e($co['slogan']) ?></span><?php endif; ?></div>
      </div>
      <div class="d-flex align-items-center gap-2">
        <?php if (!empty($slug)): ?>
          <form method="post" action="<?= e(url('bat/' . $slug . '/lang')) ?>" class="btn-group btn-group-sm" role="group" aria-label="<?= e(t('cp.language')) ?>"><?= csrf_field() ?>
            <button class="btn btn-light<?= !$ar ? ' active' : '' ?>" name="lang" value="fr">FR</button>
            <button class="btn btn-light<?= $ar ? ' active' : '' ?>" name="lang" value="ar">ع</button>
          </form>
        <?php endif; ?>
        <?php if ($co['phone'] !== ''): ?><a class="btn btn-sm btn-outline-light d-none d-md-inline-block" href="tel:<?= e(preg_replace('/[^0-9+]/', '', $co['phone'])) ?>"><i class="bi bi-telephone"></i> <span dir="ltr"><?= e($co['phone']) ?></span></a><?php endif; ?>
      </div>
    </div>
  </header>
  <main class="container-xl py-3 py-md-4">
    <?php \App\Core\View::partial('flash'); ?>
    <?= $content ?>
  </main>
  <footer class="cpp-foot container-xl small text-body-secondary py-4">
    <?= e($coName) ?><?= $co['address'] !== '' ? ' · ' . e($ar && $co['address_ar'] !== '' ? $co['address_ar'] : $co['address']) : '' ?><?= $co['email'] !== '' ? ' · ' . e($co['email']) : '' ?>
    <div class="mt-1"><i class="bi bi-shield-lock"></i> <?= e(t('cp.portal.secure_note')) ?></div>
  </footer>
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
  <?php if (!empty($scripts)): foreach ((array) $scripts as $src): ?><script src="<?= e($src) ?>"></script><?php endforeach; endif; ?>
</body>
</html>
