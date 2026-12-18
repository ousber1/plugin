<?php
/**
 * Historique des lots de production + historique d'impression.
 * @var array $batches @var array $prints @var string $status @var string $q @var \App\Core\Paginator $pg
 */
use App\Controllers\SerialController;
use App\Core\Lang;
use App\Core\View;
?>
<div class="bd sr" dir="<?= e(Lang::dir()) ?>" lang="<?= e(Lang::locale()) ?>">
<?php View::partial('sr_head', ['icon' => 'bi-clock-history', 'title' => t('sr.menu.history'), 'sub' => t('sr.history_sub'), 'back' => 'serial/batches', 'active' => 'history',
    'actions' => can('serial.generate') ? '<a class="btn btn-primary btn-sm" href="' . e(url('serial/batch')) . '"><i class="bi bi-lightning-charge"></i> ' . e(t('sr.new_batch')) . '</a>' : '']); ?>
<form class="d-flex flex-wrap gap-2 mb-3" method="get" action="<?= e(url('serial/batches')) ?>">
  <?php if (!pretty_urls_active()): ?><input type="hidden" name="route" value="serial/batches"><?php endif; ?>
  <input class="form-control form-control-sm" style="max-width:18rem" name="q" value="<?= e($q) ?>" placeholder="<?= e(t('sr.search_batch')) ?>">
  <select class="form-select form-select-sm" style="max-width:12rem" name="status"><option value=""><?= e(t('sr.all_statuses')) ?></option>
    <?php foreach (SerialController::BATCH_BADGE as $k => $c): ?><option value="<?= e($k) ?>"<?= $status === $k ? ' selected' : '' ?>><?= e(t('sr.bs.' . $k)) ?></option><?php endforeach; ?></select>
  <button class="btn btn-sm btn-outline-secondary"><i class="bi bi-search"></i></button>
</form>
<div class="card mb-4"><div class="table-responsive"><table class="table table-hover align-middle mb-0 small">
  <thead><tr><th><?= e(t('sr.batch')) ?></th><th><?= e(t('sr.template')) ?></th><th><?= e(t('sr.numbers')) ?></th><th class="text-end"><?= e(t('sr.quantity')) ?></th><th class="text-end"><?= e(t('sr.sheets')) ?></th><th><?= e(t('sr.status')) ?></th><th><?= e(t('sr.created')) ?></th></tr></thead>
  <tbody>
  <?php foreach ($batches as $b): $pc = (int) $b['quantity'] ? (int) floor(100 * (int) $b['records_done'] / (int) $b['quantity']) : 0; ?>
    <tr>
      <td><a class="fw-semibold" href="<?= e(url('serial/batches/' . $b['id'])) ?>"><?= e($b['number']) ?></a><div class="text-body-secondary"><?= e($b['name']) ?></div></td>
      <td><?= e($b['template_name'] ?? '—') ?><div class="text-body-secondary"><?= e($b['series_name']) ?></div></td>
      <td><code><?= e($b['first_serial'] ?? '…') ?></code> → <code><?= e($b['last_serial'] ?? '…') ?></code><?php if ((int) $b['void_count']): ?><div class="text-danger"><?= e(t('sr.voided')) ?> : <?= (int) $b['void_count'] ?></div><?php endif; ?></td>
      <td class="text-end"><?= number_format((int) $b['quantity'], 0, ',', ' ') ?></td>
      <td class="text-end"><?= (int) $b['sheets'] ?: '—' ?></td>
      <td><span class="badge text-bg-<?= e(SerialController::BATCH_BADGE[$b['status']] ?? 'secondary') ?>"><?= e(t('sr.bs.' . $b['status'])) ?></span>
        <?php if ((int) $b['validated']): ?><span class="badge text-bg-success-subtle text-success-emphasis"><i class="bi bi-patch-check"></i></span><?php endif; ?>
        <?php if (in_array($b['status'], ['queued', 'running', 'paused'], true)): ?><div class="progress mt-1" style="height:4px"><div class="progress-bar" style="width:<?= $pc ?>%"></div></div><?php endif; ?></td>
      <td><?= e(date('d/m/Y H:i', strtotime((string) $b['created_at']))) ?><div class="text-body-secondary"><?= e($b['user_name'] ?? '') ?></div></td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$batches): ?><tr><td colspan="7" class="text-center text-body-secondary py-4"><?= e(t('sr.no_batches')) ?></td></tr><?php endif; ?>
  </tbody></table></div>
  <?php View::partial('pagination', ['p' => $pg]); ?></div>

<h2 class="h6"><i class="bi bi-printer"></i> <?= e(t('sr.print_history')) ?></h2>
<div class="card"><div class="table-responsive"><table class="table table-sm align-middle mb-0 small">
  <thead><tr><th><?= e(t('sr.date')) ?></th><th><?= e(t('sr.batch')) ?></th><th><?= e(t('sr.action')) ?></th><th><?= e(t('sr.file')) ?></th><th class="text-end"><?= e(t('sr.pages')) ?></th><th><?= e(t('sr.user')) ?></th></tr></thead>
  <tbody><?php foreach ($prints as $h): ?>
    <tr><td><?= e(date('d/m/Y H:i', strtotime((string) $h['created_at']))) ?></td><td><?= $h['batch_id'] ? '<a href="' . e(url('serial/batches/' . $h['batch_id'])) . '">' . e($h['batch_number']) . '</a>' : '—' ?></td>
      <td><?= e(t('sr.ph.' . $h['action'])) ?></td><td><?= e($h['file_name'] ?? '') ?><?= $h['note'] ? '<div class="text-body-secondary">' . e($h['note']) . '</div>' : '' ?></td><td class="text-end"><?= (int) $h['pages'] ?: '' ?></td><td><?= e($h['user_name'] ?? '') ?></td></tr>
  <?php endforeach; ?><?php if (!$prints): ?><tr><td colspan="6" class="text-center text-body-secondary py-3"><?= e(t('sr.no_prints')) ?></td></tr><?php endif; ?></tbody></table></div></div>
</div>
