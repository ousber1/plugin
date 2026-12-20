<?php
/** Version PDF d'un rapport (HTML autonome rendu par DocumentRenderer). @var array $report @var string $kind @var string $from @var string $to */
$fmt = static function (string $col, $v): string {
    if ($v === null || $v === '') return '—';
    if (in_array($col, ['sales', 'costs', 'profit'], true)) return money((float) $v);
    if ($col === 'margin' || $col === 'utilization') return number_format((float) $v, 1, ',', ' ') . ' %';
    if (is_numeric($v) && !preg_match('/^0\d/', (string) $v)) return number_format((float) $v, fmod((float) $v, 1) ? 1 : 0, ',', ' ');
    return (string) $v;
};
?><!doctype html><html lang="<?= e(\App\Core\Lang::locale()) ?>" dir="<?= e(\App\Core\Lang::dir()) ?>"><head><meta charset="utf-8"><title><?= e(t('st.rep.' . $kind)) ?></title>
<style>body{font-family:DejaVu Sans,sans-serif;font-size:10px;color:#222}h1{font-size:16px;margin:0 0 4px}p{margin:0 0 10px;color:#666}table{width:100%;border-collapse:collapse}th,td{border:1px solid #ccc;padding:4px 6px}th{background:#1f3a93;color:#fff;text-align:start}td.n{text-align:right}tfoot td{font-weight:bold;background:#f1f3f8}</style></head><body>
<h1><?= e(setting('company_name', 'HO CREATIVE')) ?> — <?= e(t('st.rep.' . $kind)) ?></h1>
<p><?= e(format_date($from) . ' → ' . format_date($to)) ?> · <?= e(t('st.generated_on', ['d' => date('d/m/Y H:i')])) ?></p>
<table><thead><tr><?php foreach ($report['columns'] as $label): ?><th><?= e($label) ?></th><?php endforeach; ?></tr></thead><tbody>
<?php foreach ($report['rows'] as $row): ?><tr><?php foreach (array_keys($report['columns']) as $c): ?><td class="<?= $c === 'label' ? '' : 'n' ?>"><?= e($c === 'label' ? (string) $row[$c] : $fmt($c, $row[$c] ?? null)) ?></td><?php endforeach; ?></tr><?php endforeach; ?>
<?php if (!$report['rows']): ?><tr><td colspan="<?= count($report['columns']) ?>"><?= e(t('st.no_data')) ?></td></tr><?php endif; ?>
</tbody><?php if (!empty($report['totals']) && $report['rows']): ?><tfoot><tr><?php foreach (array_keys($report['columns']) as $c): ?><td class="<?= $c === 'label' ? '' : 'n' ?>"><?= e($c === 'label' ? t('st.total') : (array_key_exists($c, $report['totals']) ? $fmt($c, $report['totals'][$c]) : '')) ?></td><?php endforeach; ?></tr></tfoot><?php endif; ?></table>
</body></html>
