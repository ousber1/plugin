<?php
/** Block (v3.1): a simple table (sizes, prices, delivery times…) with up to three columns. */
$rows = array_values(array_filter($d['items'], fn ($r) => $r['c1'] !== '' || $r['c2'] !== '' || $r['c3'] !== ''));
if ($rows === []) {
    return;
}
$cols = ($d['head3'] !== '' || array_filter(array_column($rows, 'c3')) !== []) ? 3 : 2;
?>
<?php if ($d['title'] !== ''): ?><h2 class="section-title mb-4"><?= e($d['title']) ?></h2><?php endif; ?>
<div class="table-responsive pb-table">
    <table class="table align-middle<?= $d['striped'] ? ' table-striped' : '' ?>">
        <?php if ($d['head1'] !== '' || $d['head2'] !== '' || $d['head3'] !== ''): ?>
            <thead><tr><th scope="col"><?= e($d['head1']) ?></th><th scope="col"><?= e($d['head2']) ?></th><?php if ($cols === 3): ?><th scope="col"><?= e($d['head3']) ?></th><?php endif; ?></tr></thead>
        <?php endif; ?>
        <tbody>
            <?php foreach ($rows as $r): ?><tr><td><?= e($r['c1']) ?></td><td><?= e($r['c2']) ?></td><?php if ($cols === 3): ?><td><?= e($r['c3']) ?></td><?php endif; ?></tr><?php endforeach; ?>
        </tbody>
    </table>
</div>
