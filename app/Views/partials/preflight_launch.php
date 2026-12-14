<?php
/**
 * Bouton « Contrôle des fichiers » d'un ordre de production ou d'un devis :
 * contrôles liés (résultat, décision), alerte de blocage, nouveau contrôle prérempli,
 * contrôle direct d'un fichier déjà joint à l'ordre.
 * @var string $source production|quotation  @var int $id  @var array $files (production) fichiers joints
 */
use App\Controllers\PreflightController;

if (!can('preflight.view')) { return; }
$db = \App\Core\Database::instance();
try {
    $column = $source === 'production' ? 'production_order_id' : 'quotation_id';
    $linked = $db->fetchAll("SELECT j.id, j.number, j.title, j.status, r.score, r.status AS result_status, r.errors_count FROM preflight_jobs j
        LEFT JOIN preflight_results r ON r.id = j.current_result_id WHERE j.{$column} = ? ORDER BY j.id DESC LIMIT 12", [$id]);
} catch (\Throwable) {
    return; // module pas encore installé
}
$blocking = $source === 'production' ? \App\Services\Preflight\PreflightService::blockingJobs($id) : [];
$checkable = array_values(array_filter($files ?? [], static fn($f) => $f['production_order_id'] && preg_match('/\.(pdf|png|jpe?g|tiff?|svg)$/i', (string) $f['original_name'])));
?>
<div class="dropdown"><button class="btn <?= $blocking ? 'btn-danger' : 'btn-outline-dark' ?> dropdown-toggle" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false"><i class="bi bi-shield-check"></i> <?= e(t('pf.launch_title')) ?><?= $linked ? ' <span class="badge text-bg-' . ($blocking ? 'light' : 'secondary') . '">' . count($linked) . '</span>' : '' ?></button>
  <div class="dropdown-menu dropdown-menu-end p-3" style="min-width: 330px">
    <?php if ($blocking): ?><div class="alert alert-danger py-2 small mb-2"><i class="bi bi-sign-stop"></i> <?= e(t('pf.launch_blocking')) ?></div><?php endif; ?>
    <?php if (can('preflight.inspect')): ?>
      <a class="btn btn-primary btn-sm w-100 mb-2" href="<?= e(url('preflight', [$source === 'production' ? 'production' : 'quotation' => $id])) ?>#new"><i class="bi bi-cloud-arrow-up"></i> <?= e(t('pf.launch_new')) ?></a>
      <?php if ($checkable): ?>
        <div class="small fw-semibold mb-1"><?= e(t('pf.launch_artwork')) ?></div>
        <?php foreach (array_slice($checkable, 0, 8) as $f): ?>
          <form method="post" action="<?= e(url('preflight/from-file/' . $f['id'])) ?>" class="mb-1"><?= csrf_field() ?>
            <button class="btn btn-sm btn-outline-secondary w-100 text-start text-truncate"><i class="bi bi-file-earmark-check"></i> <?= e(mb_strimwidth($f['original_name'], 0, 40, '…')) ?></button></form>
        <?php endforeach; ?>
      <?php endif; ?>
    <?php endif; ?>
    <div class="small fw-semibold mt-2 mb-1"><?= e(t('pf.launch_linked')) ?></div>
    <?php if (!$linked): ?><div class="small text-body-secondary"><?= e(t('pf.launch_none')) ?></div><?php endif; ?>
    <?php foreach ($linked as $l): ?>
      <a class="d-flex justify-content-between align-items-center gap-2 small text-decoration-none py-1" href="<?= e(url('preflight/' . $l['id'])) ?>">
        <span class="text-truncate"><?= e($l['number']) ?> — <?= e(mb_strimwidth($l['title'], 0, 26, '…')) ?></span>
        <span class="text-nowrap"><span class="badge text-bg-<?= e(PreflightController::RESULT_BADGE[$l['result_status']] ?? 'secondary') ?>"><?= (int) $l['score'] ?></span>
          <span class="badge text-bg-<?= e(PreflightController::STATUS_BADGE[$l['status']]) ?>"><?= e(t('pf.status.' . $l['status'])) ?></span></span></a>
    <?php endforeach; ?>
  </div>
</div>
