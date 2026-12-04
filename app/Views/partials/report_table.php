<?php /** Tableau générique de rapport. Variables : $r (structure ReportService), $print (bool) */
$print ??= false;
$fmt = static function ($v, string $type, bool $pctRow = false): string {
    if ($v === null || $v === '') {
        return '';
    }
    if ($pctRow) {
        return number_fr((float) $v, 1) . ' %';
    }
    return match ($type) {
        'money' => money((float) $v, false),
        'money0' => number_fr((float) $v, 0),
        'qty' => number_fr((float) $v, fmod((float) $v, 1.0) == 0.0 ? 0 : 2),
        'int' => number_fr((float) $v, 0),
        'pct' => number_fr((float) $v, 1) . ' %',
        'date' => format_date((string) $v),
        'datetime' => format_date((string) $v, true),
        default => (string) $v,
    };
};
$numeric = static fn(string $t) => !in_array($t, ['text', 'date', 'datetime'], true); ?>
<table class="table <?= $print ? 'table-sm table-bordered' : 'align-middle mb-0' ?> small">
  <thead><tr><?php foreach ($r['columns'] as [$label, $type]): ?><th class="<?= $numeric($type) ? 'text-end' : '' ?> text-nowrap"><?= e($label) ?></th><?php endforeach; ?></tr></thead>
  <tbody>
  <?php if (!$r['rows']): ?><tr><td colspan="<?= count($r['columns']) ?>"><div class="<?= $print ? 'text-center text-secondary' : 'hoc-empty' ?>"><?= $print ? '' : '<i class="bi bi-inbox"></i>' ?>Aucune donnée pour ces critères.</div></td></tr><?php endif; ?>
  <?php foreach ($r['rows'] as $row): $pctRow = !empty($row['_pct']); ?>
    <tr class="<?= e($row['style'] ?? '') ?>"><?php foreach ($r['columns'] as $k => [, $type]): $v = $row[$k] ?? null; ?>
      <td class="<?= $numeric($type) ? 'text-end text-nowrap' : '' ?><?= $numeric($type) && !$pctRow && is_numeric($v) && (float) $v < 0 ? ' text-danger' : '' ?>"<?= $k === 'label' && str_starts_with((string) $v, '   ') ? ' style="padding-left:1.5rem"' : '' ?>><?= e($fmt($k === 'label' ? ltrim((string) $v) : $v, $type, $pctRow && $k !== 'label')) ?></td>
    <?php endforeach; ?></tr>
  <?php endforeach; ?></tbody>
  <?php if ($r['totals'] && $r['rows']): ?><tfoot><tr class="fw-bold"><?php foreach ($r['columns'] as $k => [, $type]): ?><td class="<?= $numeric($type) ? 'text-end text-nowrap' : '' ?>"><?= e($fmt($r['totals'][$k] ?? null, $type)) ?></td><?php endforeach; ?></tr></tfoot><?php endif; ?>
</table>
