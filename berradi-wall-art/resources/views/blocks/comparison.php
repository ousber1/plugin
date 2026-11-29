<?php
/** Block: comparison table (columns separated by "|"; oui / yes / ✓ and non / no / – become icons). */
$split = fn (string $s) => array_map('trim', explode('|', $s));
$heads = $d['headers'] !== '' ? $split($d['headers']) : [];
$rows = array_values(array_filter($d['items'], fn ($i) => $i['feature'] !== ''));
if ($heads === [] || $rows === []) {
    return;
}
$cell = function (string $v): string {
    $l = mb_strtolower(trim($v));
    if (in_array($l, ['oui', 'yes', '✓', 'v', 'نعم', 'x'], true)) {
        return '<i class="bi bi-check-circle-fill text-success" aria-hidden="true"></i><span class="visually-hidden">' . e(__('common.yes')) . '</span>';
    }
    if (in_array($l, ['non', 'no', '-', '–', 'لا'], true)) {
        return '<i class="bi bi-dash-circle text-muted-bwa" aria-hidden="true"></i><span class="visually-hidden">' . e(__('common.no')) . '</span>';
    }
    return e($v);
};
?>
<?php if ($d['title'] !== ''): ?><h2 class="section-title mb-4"><?= e($d['title']) ?></h2><?php endif; ?>
<div class="table-responsive pb-compare">
    <table class="table mb-0">
        <thead><tr><th scope="col"></th><?php foreach ($heads as $h): ?><th scope="col"><?= e($h) ?></th><?php endforeach; ?></tr></thead>
        <tbody>
            <?php foreach ($rows as $r): $vals = $split($r['values']); ?>
                <tr><th scope="row"><?= e($r['feature']) ?></th><?php foreach ($heads as $i => $h): ?><td><?= $cell((string) ($vals[$i] ?? '')) ?></td><?php endforeach; ?></tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
