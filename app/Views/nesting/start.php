<?php /** Accueil DTF / sticker. Variables : $type, $materials, $recent */
use App\Services\CustomerService;
use App\Services\NestingService;
$sticker = $type === 'sticker'; ?>
<div class="hoc-page-head">
  <div><h1 class="h3 fw-bold mb-1"><i class="bi <?= $sticker ? 'bi-scissors' : 'bi-grid-1x2' ?>"></i> <?= e($title) ?></h1>
    <p class="text-body-secondary mb-0"><?= $sticker
      ? 'Imbrication automatique de stickers sur rouleau de vinyle (100 cm par défaut) avec traits de découpe mi-chair / pleine chair pour traceur.'
      : 'Imbrication automatique de transferts DTF sur film de 30 cm : moins de film perdu, coût et prix calculés, fichier prêt à imprimer à la taille réelle.' ?></p></div>
  <div class="d-flex gap-2"><a class="btn btn-outline-secondary" href="<?= e(url('nesting/calculator')) ?>"><i class="bi bi-calculator"></i> Calculateur</a>
    <a class="btn btn-outline-secondary" href="<?= e(url('nesting', ['type' => $type])) ?>"><i class="bi bi-folder2-open"></i> Tous les projets</a></div>
</div>
<div class="row g-3">
  <div class="col-lg-5">
    <?php if (can('nesting.manage')): ?>
    <form class="nest-start-card" method="post" action="<?= e(url('nesting/create')) ?>"><?= csrf_field() ?>
      <input type="hidden" name="type" value="<?= e($type) ?>">
      <div class="d-flex align-items-center gap-3 mb-3"><div class="nest-roll-icon <?= $sticker ? 'is-sticker' : '' ?>"><i class="bi <?= $sticker ? 'bi-scissors' : 'bi-printer' ?>"></i></div>
        <div><div class="fw-bold fs-5">Nouveau projet</div><div class="small text-body-secondary"><?= $sticker ? 'Rouleau vinyle, largeur personnalisable' : 'Rouleau DTF 30 cm' ?></div></div></div>
      <div class="mb-3"><label class="form-label" for="nName">Nom du projet</label><input class="form-control" id="nName" name="name" maxlength="190" placeholder="<?= $sticker ? 'Ex. Stickers logo — 500 ex.' : 'Ex. T-shirts club — face + dos' ?>" value="<?= e(old('name')) ?>"></div>
      <div class="mb-3"><label class="form-label">Client <span class="text-body-secondary small">(facultatif)</span></label>
        <div class="hoc-lookup" data-lookup="<?= e(url('customers/lookup')) ?>"><input class="form-control" data-lookup-input placeholder="Rechercher un client…" autocomplete="off" aria-label="Client"><input type="hidden" name="customer_id" data-lookup-value></div></div>
      <div class="mb-3"><label class="form-label" for="nMat">Support</label>
        <select class="form-select" id="nMat" name="nesting_material_id">
          <?php foreach ($materials as $m): ?><option value="<?= (int) $m['id'] ?>"><?= e($m['name']) ?> — <?= e(number_fr((float) $m['roll_width_cm'], 0)) ?> cm · <?= e(money((float) $m['cost_per_m'])) ?>/m</option><?php endforeach; ?>
        </select><?php if (!$materials): ?><div class="form-text text-danger">Aucun support actif : les valeurs par défaut seront utilisées.</div><?php endif; ?></div>
      <button class="btn btn-dark w-100"><i class="bi bi-plus-lg"></i> Créer et ouvrir l'espace de travail</button>
      <p class="small text-body-secondary mt-3 mb-0">Depuis une commande : ouvrez l'ordre de production ou le ticket de vente › « Auto nesting » pour lier le projet et importer les fichiers du client.</p>
    </form>
    <?php else: ?><div class="nest-start-card text-body-secondary">Vous pouvez consulter les projets mais pas en créer.</div><?php endif; ?>
  </div>
  <div class="col-lg-7">
    <div class="card h-100"><div class="card-header fw-semibold">Projets récents</div>
      <div class="list-group list-group-flush">
        <?php if (!$recent): ?><div class="hoc-empty"><i class="bi bi-grid-3x3-gap"></i>Aucun projet pour l'instant.</div><?php endif; ?>
        <?php foreach ($recent as $r): [$sl, $sc] = NestingService::STATUSES[$r['status']]; ?>
          <a class="list-group-item list-group-item-action d-flex align-items-center gap-3" href="<?= e(url('nesting/' . $r['id'])) ?>">
            <div class="flex-grow-1 min-w-0"><div class="fw-semibold text-truncate"><?= e($r['name']) ?></div>
              <div class="small text-body-secondary"><?= e($r['number']) ?><?= $r['customer_id'] ? ' · ' . e(CustomerService::displayName($r)) : '' ?> · <?= e(format_date($r['updated_at'] ?? $r['created_at'], true)) ?></div></div>
            <div class="text-end small text-nowrap"><?= (float) $r['used_length_cm'] > 0 ? e(number_fr((float) $r['used_length_cm'] / 100, 2)) . ' m' : '—' ?><div class="text-body-secondary"><?= e(number_fr((float) $r['utilization'], 1)) ?> %</div></div>
            <span class="badge text-bg-<?= e($sc) ?>"><?= e($sl) ?></span>
          </a>
        <?php endforeach; ?>
      </div></div>
  </div>
</div>
