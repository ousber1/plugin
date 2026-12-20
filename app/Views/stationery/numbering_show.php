<?php
/** Détail d'une série : réservations, trous, chevauchements, historique. @var array $r @var array $preview @var array $logs */
$s = $r['series'];
$title = $s['name'];
$sub = t('st.numbering_detail');
$icon = 'bi-123';
require __DIR__ . '/_head.php';
$manage = can('stationery.numbering.manage');
$n = static fn($v) => number_format((int) $v, 0, ',', ' ');
?>
<div class="st" dir="<?= e(\App\Core\Lang::dir()) ?>">
<div class="st-kpis mb-3">
  <div class="st-kpi"><small><?= e(t('st.next_code')) ?></small><b class="st-num"><?= e($r['next'] ?: '—') ?></b></div>
  <div class="st-kpi"><small><?= e(t('st.res.printed')) ?></small><b><?= $n($r['printed']) ?></b></div>
  <div class="st-kpi"><small><?= e(t('st.res.reserved')) ?></small><b><?= $n($r['reserved']) ?></b></div>
  <div class="st-kpi"><small><?= e(t('st.res.cancelled')) ?></small><b><?= $n($r['cancelled']) ?></b></div>
  <div class="st-kpi"><small><?= e(t('st.remaining')) ?></small><b><?= $r['remaining'] === null ? '∞' : $n($r['remaining']) ?></b></div>
  <div class="st-kpi <?= $r['duplicates'] ? 'bad' : 'ok' ?>"><small><?= e(t('st.duplicates')) ?></small><b><?= (int) $r['duplicates'] ?></b></div>
</div>
<div class="row g-3">
<div class="col-xl-8">
  <?php if ($r['overlaps']): ?><div class="alert alert-danger"><b><?= e(t('st.overlaps')) ?></b><ul class="mb-0"><?php foreach ($r['overlaps'] as [$a, $b]): ?><li class="st-num"><?= e($a) ?> ⟷ <?= e($b) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
  <?php if ($r['gaps']): ?><div class="alert alert-warning"><b><?= e(t('st.gaps')) ?></b><ul class="mb-0"><?php foreach ($r['gaps'] as $g): ?><li><?= e(t('st.gap_line', ['from' => $g['from'], 'to' => $g['to'], 'n' => $g['count']])) ?></li><?php endforeach; ?></ul></div>
  <?php elseif ($r['rows']): ?><div class="alert alert-success py-2"><i class="bi bi-check2-circle"></i> <?= e(t('st.no_gaps')) ?></div><?php endif; ?>
  <div class="st-card p-0"><div class="table-responsive"><table class="table table-sm align-middle mb-0">
    <thead><tr><th><?= e(t('st.range')) ?></th><th class="text-end"><?= e(t('st.qty')) ?></th><th><?= e(t('st.design')) ?></th><th><?= e(t('st.status_label')) ?></th><th><?= e(t('st.by')) ?></th><th></th></tr></thead><tbody>
    <?php foreach ($r['rows'] as $x): ?><tr class="<?= $x['status'] === 'cancelled' ? 'text-decoration-line-through opacity-50' : '' ?>">
      <td class="st-num"><?= e($x['first_code'] . ' → ' . $x['last_code']) ?></td><td class="text-end"><?= $n($x['quantity']) ?></td>
      <td><?= $x['design_id'] ? '<a href="' . e(url('stationery/designs/' . $x['design_id'], ['tab' => 'numbering'])) . '">' . e((string) $x['design_number']) . '</a>' : e((string) $x['note']) ?></td>
      <td><span class="badge text-bg-<?= ['reserved' => 'warning', 'printed' => 'success', 'cancelled' => 'secondary'][$x['status']] ?? 'light' ?>"><?= e(t('st.res.' . $x['status'])) ?></span></td>
      <td class="small"><?= e((string) $x['full_name']) ?><br><?= e(format_date($x['created_at'], true)) ?></td>
      <td><?php if ($manage && $x['status'] === 'reserved'): ?><form method="post" action="<?= e(url('stationery/reservations/' . $x['id'] . '/cancel')) ?>" class="d-flex gap-1" onsubmit="return confirm(<?= e(json_encode(t('st.cancel_reservation_confirm'))) ?>)"><?= csrf_field() ?>
        <input class="form-control form-control-sm" name="reason" required minlength="3" maxlength="255" placeholder="<?= e(t('st.reason')) ?>" style="width:140px"><button class="btn btn-sm btn-outline-danger"><i class="bi bi-x-lg"></i></button></form><?php endif; ?></td></tr><?php endforeach; ?>
    <?php if (!$r['rows']): ?><tr><td colspan="6"><div class="st-empty"><i class="bi bi-123"></i><?= e(t('st.no_reservations')) ?></div></td></tr><?php endif; ?>
    </tbody></table></div></div>
  <div class="st-card"><h2><i class="bi bi-clock-history"></i> <?= e(t('st.history')) ?></h2>
    <?php foreach ($logs as $l): ?><div class="small border-bottom py-1"><span class="text-body-secondary"><?= e(format_date($l['created_at'], true)) ?> · <?= e((string) $l['full_name']) ?></span> — <?= e((string) $l['details']) ?></div><?php endforeach; ?>
    <?php if (!$logs): ?><div class="text-body-secondary small"><?= e(t('st.none')) ?></div><?php endif; ?></div>
</div>
<div class="col-xl-4">
  <div class="st-card"><h2><i class="bi bi-eye"></i> <?= e(t('st.next_codes')) ?></h2><?php foreach ($preview as $p): ?><div class="st-num"><?= e($p) ?></div><?php endforeach; ?></div>
  <?php if ($manage): ?><form class="st-card" method="post" action="<?= e(url('stationery/numbering/' . $s['id'])) ?>"><?= csrf_field() ?>
    <h2><i class="bi bi-gear"></i> <?= e(t('st.settings')) ?></h2>
    <div class="row g-2">
      <div class="col-12"><label class="form-label small"><?= e(t('st.name')) ?></label><input class="form-control" name="name" maxlength="150" value="<?= e($s['name']) ?>"></div>
      <div class="col-4"><label class="form-label small"><?= e(t('st.prefix')) ?></label><input class="form-control" name="prefix" maxlength="20" value="<?= e((string) $s['prefix']) ?>"></div>
      <div class="col-4"><label class="form-label small"><?= e(t('st.separator')) ?></label><input class="form-control" name="separator_char" maxlength="3" value="<?= e((string) $s['separator_char']) ?>"></div>
      <div class="col-4"><label class="form-label small"><?= e(t('st.suffix')) ?></label><input class="form-control" name="suffix" maxlength="20" value="<?= e((string) $s['suffix']) ?>"></div>
      <div class="col-4"><label class="form-label small"><?= e(t('st.digits')) ?></label><input class="form-control" type="number" min="1" max="12" name="digits" value="<?= (int) $s['digits'] ?>"></div>
      <div class="col-4"><label class="form-label small"><?= e(t('st.start_number')) ?></label><input class="form-control" type="number" min="1" name="start_number" value="<?= (int) $s['start_number'] ?>"></div>
      <div class="col-4"><label class="form-label small"><?= e(t('st.end_number')) ?></label><input class="form-control" type="number" min="1" name="end_number" value="<?= e((string) $s['end_number']) ?>"></div>
      <div class="col-12"><label class="form-label small"><?= e(t('st.pattern')) ?></label><input class="form-control font-monospace" name="pattern" maxlength="120" value="<?= e((string) $s['pattern']) ?>"></div>
      <div class="col-12"><input type="hidden" name="is_active" value="0"><label class="form-check"><input class="form-check-input" type="checkbox" name="is_active" value="1" <?= (int) $s['is_active'] ? 'checked' : '' ?>> <?= e(t('st.active')) ?></label></div>
    </div>
    <div class="form-text"><?= e(t('st.series_edit_help')) ?></div>
    <button class="btn btn-primary btn-sm mt-2"><?= e(t('st.save')) ?></button></form><?php endif; ?>
</div>
</div>
</div>
