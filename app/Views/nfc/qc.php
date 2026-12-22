<?php
/** Contrôle qualité. @var array $rows @var array $recent */
$title = t('nfc.menu.qc');
$sub = t('nfc.qc_sub');
$icon = 'bi-clipboard-check';
require __DIR__ . '/_head.php';
?>
<div class="qr" dir="<?= e(\App\Core\Lang::dir()) ?>">
<div class="qr-note mb-3"><i class="bi bi-info-circle"></i> <?= e(t('nfc.qc_rules')) ?></div>
<div class="qr-card"><h2><i class="bi bi-hourglass"></i> <?= e(t('nfc.qc_waiting')) ?></h2><?php require __DIR__ . '/_jobs_table.php'; ?></div>
<div class="qr-card"><h2><i class="bi bi-list-check"></i> <?= e(t('nfc.recent_checks')) ?></h2>
  <div class="table-responsive nfc-log"><table class="table table-sm"><thead><tr><th><?= e(t('nfc.date')) ?></th><th><?= e(t('nfc.number')) ?></th><th>#</th><th><?= e(t('nfc.check')) ?></th><th><?= e(t('nfc.result')) ?></th><th><?= e(t('nfc.operator')) ?></th></tr></thead><tbody>
  <?php if (!$recent): ?><tr><td colspan="6" class="text-secondary"><?= e(t('nfc.none')) ?></td></tr><?php endif; ?>
  <?php foreach ($recent as $q): ?><tr><td class="text-nowrap"><?= e(format_date($q['created_at'], true)) ?></td><td><a href="<?= e(url('nfc/jobs/' . $q['card_job_id'], ['tab' => 'qc'])) ?>"><?= e($q['number']) ?></a></td><td><?= $q['unit_no'] ? (int) $q['unit_no'] : '—' ?></td>
    <td><?= e(t('nfc.qcm.' . $q['check_type'])) ?></td><td><?= nfc_badge('res', $q['result']) ?></td><td><?= e($q['full_name'] ?? ((int) $q['is_automatic'] ? t('nfc.automatic') : '')) ?></td></tr><?php endforeach; ?>
  </tbody></table></div></div>
</div>
