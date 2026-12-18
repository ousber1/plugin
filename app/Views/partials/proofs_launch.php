<?php
/**
 * Bouton « BAT client » d'un ordre de production ou d'un bon de commande : épreuves liées,
 * alerte si une épreuve bloque la production, création préremplie.
 * @var string $source production|sales_order  @var int $id
 */
use App\Services\Proof\ProofService;

if (!can('proofs.view')) { return; }
try {
    $linked = ProofService::linked($source === 'production' ? 'production_order_id' : 'sales_order_id', $id);
} catch (\Throwable) {
    return; // module pas encore installé
}
$blocking = $source === 'production' ? ProofService::blockingProofs($id) : [];
?>
<div class="dropdown"><button class="btn <?= $blocking ? 'btn-warning' : 'btn-outline-dark' ?> dropdown-toggle" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false"><i class="bi bi-patch-check"></i> <?= e(t('cp.launch_title')) ?><?= $linked ? ' <span class="badge text-bg-secondary">' . count($linked) . '</span>' : '' ?></button>
  <div class="dropdown-menu dropdown-menu-end p-3" style="min-width: 320px">
    <?php if ($blocking): ?><div class="alert alert-warning py-2 small mb-2"><i class="bi bi-lock"></i> <?= e(t('cp.launch_blocking')) ?></div><?php endif; ?>
    <?php if (can('proofs.manage')): ?><a class="btn btn-primary btn-sm w-100 mb-2" href="<?= e(url('proofs/create', [$source === 'production' ? 'production' : 'sales_order' => $id])) ?>"><i class="bi bi-plus-circle"></i> <?= e(t('cp.launch_new')) ?></a><?php endif; ?>
    <div class="small fw-semibold mb-1"><?= e(t('cp.launch_linked')) ?></div>
    <?php if (!$linked): ?><div class="small text-body-secondary"><?= e(t('cp.none')) ?></div><?php endif; ?>
    <?php foreach ($linked as $l): ?>
      <a class="d-flex justify-content-between align-items-center gap-2 small text-decoration-none py-1" href="<?= e(url('proofs/' . $l['id'])) ?>">
        <span class="text-truncate"><?= e($l['number']) ?><?= $l['version_no'] ? ' · V' . (int) $l['version_no'] : '' ?> — <?= e(mb_strimwidth($l['title'], 0, 24, '…')) ?></span>
        <span class="badge text-bg-<?= e(ProofService::STATUS_TONE[$l['status']] ?? 'secondary') ?>"><?= e(t('cp.status.' . $l['status'])) ?></span></a>
    <?php endforeach; ?>
  </div>
</div>
