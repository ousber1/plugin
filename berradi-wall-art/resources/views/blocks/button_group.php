<?php
/** Block (v3.1): a row of buttons (quick links). */
use App\Services\PageBuilder\Markup;

$items = array_values(array_filter($d['items'], fn ($i) => $i['label'] !== '' && $i['url'] !== ''));
if ($items === []) {
    return;
}
$cls = ['solid' => 'btn-bwa', 'outline' => 'btn-outline-bwa', 'dark' => 'btn-dark'];
?>
<?php if ($d['title'] !== ''): ?><h2 class="section-title mb-4"><?= e($d['title']) ?></h2><?php endif; ?>
<div class="pb-btngroup size-<?= e($d['size']) ?>">
    <?php foreach ($items as $it): ?>
        <a class="btn <?= $cls[$it['look']] ?? 'btn-bwa' ?><?= $d['size'] === 'l' ? ' btn-lg' : ($d['size'] === 's' ? ' btn-sm' : '') ?>" href="<?= e(Markup::href($it['url'])) ?>"><i class="bi bi-<?= e($it['icon']) ?> me-1" aria-hidden="true"></i><?= e($it['label']) ?></a>
    <?php endforeach; ?>
</div>
