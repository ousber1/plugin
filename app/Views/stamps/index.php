<?php /** Registre des cachets. Variables : $f, $p, $rows, $counts */
$S = \App\Services\StampService::class;
$q = current_query(); unset($q['page']); ?>
<div class="hoc-page-head">
  <div><h1 class="h3 fw-bold mb-1"><i class="bi bi-patch-check"></i> <?= e($title) ?></h1>
    <p class="text-body-secondary mb-0">Chaque cachet fabriqué est rattaché à un client identifié, à ses justificatifs légaux et à la personne qui l'a récupéré.</p></div>
  <div class="d-flex flex-wrap gap-2">
    <?php if (can('reports.export')): ?><a class="btn btn-outline-secondary" href="<?= e(url('stamps/export', $q)) ?>"><i class="bi bi-filetype-csv"></i> Exporter le registre</a><?php endif; ?>
    <?php if (can('stamps.manage')): ?><a class="btn btn-dark" href="<?= e(url('stamps/create')) ?>"><i class="bi bi-plus-lg"></i> Nouveau cachet</a><?php endif; ?>
  </div>
</div>
<div class="row g-3 mb-3">
  <?php foreach ($S::STATUSES as $k => [$label, $color]): ?>
    <div class="col-6 col-lg-3"><a class="card card-body h-100 text-decoration-none<?= $f['status'] === $k ? ' border-' . $color . ' border-2' : '' ?>" href="<?= e(url('stamps', $f['status'] === $k ? [] : ['status' => $k])) ?>">
      <div class="small text-body-secondary"><span class="badge text-bg-<?= e($color) ?> me-1">&nbsp;</span><?= e($label) ?></div>
      <div class="fs-3 fw-bold text-body"><?= (int) $counts[$k] ?></div></a></div>
  <?php endforeach; ?>
</div>
<?php if ($counts['pending_docs'] > 0 && $f['status'] === ''): ?>
  <div class="alert alert-warning d-flex align-items-center gap-2"><i class="bi bi-exclamation-triangle"></i>
    <div><?= (int) $counts['pending_docs'] ?> cachet(s) en attente des justificatifs légaux : ils ne peuvent pas être livrés avant validation. <a href="<?= e(url('stamps', ['status' => 'pending_docs'])) ?>">Voir</a></div></div>
<?php endif; ?>
<form class="card card-body mb-3" method="get" action="<?= e(url('stamps')) ?>"><?= route_field('stamps') ?>
  <div class="row g-2 align-items-end">
    <div class="col-md-4"><label class="form-label small" for="q">Recherche</label><input type="search" class="form-control" id="q" name="q" value="<?= e($f['q']) ?>" placeholder="N°, nom, ICE, RC, CIN, texte…"></div>
    <div class="col-6 col-md-2"><label class="form-label small" for="status">Statut</label><select class="form-select" id="status" name="status"><option value="">Tous</option>
      <?php foreach ($S::STATUSES as $k => [$label]): ?><option value="<?= e($k) ?>" <?= $f['status'] === $k ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></div>
    <div class="col-6 col-md-2"><label class="form-label small" for="from">Du</label><input type="date" class="form-control" id="from" name="from" value="<?= e($f['from']) ?>"></div>
    <div class="col-6 col-md-2"><label class="form-label small" for="to">Au</label><input type="date" class="form-control" id="to" name="to" value="<?= e($f['to']) ?>"></div>
    <div class="col-6 col-md-2"><button class="btn btn-dark w-100"><i class="bi bi-funnel"></i> Filtrer</button></div>
  </div>
</form>
<div class="card"><div class="table-responsive"><table class="table align-middle mb-0">
  <thead><tr><th>N°</th><th>Cachet</th><th>Client</th><th>Justificatifs</th><th>Statut</th><th>Date</th></tr></thead>
  <tbody>
  <?php if (!$rows): ?><tr><td colspan="6"><div class="hoc-empty"><i class="bi bi-patch-check"></i>Aucun cachet<?= $f['q'] !== '' || $f['status'] !== '' ? ' pour ces critères' : ' enregistré' ?>.</div></td></tr><?php endif; ?>
  <?php foreach ($rows as $r): [$sl, $sc] = $S::STATUSES[$r['status']]; ?>
    <tr>
      <td class="text-nowrap"><a class="fw-semibold" href="<?= e(url('stamps/' . $r['id'])) ?>"><?= e($r['number']) ?></a></td>
      <td><?= e($r['legal_name']) ?><?= (int) $r['quantity'] > 1 ? ' <span class="text-body-secondary">× ' . (int) $r['quantity'] . '</span>' : '' ?>
        <div class="small text-body-secondary"><?= e($S::typeLabel($r['stamp_type'])) ?><?= $r['ice'] ? ' · ICE ' . e($r['ice']) : '' ?></div></td>
      <td><a href="<?= e(url('customers/' . $r['customer_id'])) ?>"><?= e(\App\Services\CustomerService::displayName($r)) ?></a><div class="small text-body-secondary"><?= e($r['customer_code']) ?></div></td>
      <td><?php if ((int) $r['docs']): ?><span class="badge text-bg-light border"><i class="bi bi-paperclip"></i> <?= (int) $r['docs'] ?></span><?php else: ?><span class="badge text-bg-danger-subtle text-danger-emphasis border border-danger-subtle">Aucun</span><?php endif; ?></td>
      <td><span class="badge text-bg-<?= e($sc) ?>"><?= e($sl) ?></span><?= $r['verification_note'] ? ' <i class="bi bi-exclamation-diamond text-danger" title="' . e($r['verification_note']) . '"></i>' : '' ?></td>
      <td class="small text-nowrap"><?= e(format_date($r['created_at'])) ?><div class="text-body-secondary"><?= e($r['creator'] ?? '') ?></div></td>
    </tr>
  <?php endforeach; ?>
  </tbody></table></div>
  <?= App\Core\View::partial('pagination', ['p' => $p]) ?></div>
