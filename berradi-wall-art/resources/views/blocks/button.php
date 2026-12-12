<?php
/** Block: one or two buttons. */
use App\Services\PageBuilder\Markup;

$cls = ['gold' => 'btn-gold', 'dark' => 'btn-bwa', 'outline' => 'btn-outline-current', 'whatsapp' => 'btn-whatsapp'][$d['variant']] ?? 'btn-gold';
$size = ['s' => 'btn-sm', 'm' => '', 'l' => 'btn-lg'][$d['size']] ?? '';
if (($d['label'] === '' || $d['url'] === '') && ($d['label2'] === '' || $d['url2'] === '')) {
    return;
}
$ext = fn (string $u) => str_starts_with($u, 'https://') ? ' target="_blank" rel="noopener"' : '';
?>
<div class="pb-actions">
    <?php if ($d['label'] !== '' && $d['url'] !== ''): ?><a class="btn <?= $cls ?> <?= $size ?>" href="<?= e(Markup::href($d['url'])) ?>"<?= $ext($d['url']) ?>><?php if ($d['variant'] === 'whatsapp'): ?><i class="bi bi-whatsapp me-2"></i><?php endif; ?><?= e($d['label']) ?></a><?php endif; ?>
    <?php if ($d['label2'] !== '' && $d['url2'] !== ''): ?><a class="btn btn-outline-current <?= $size ?>" href="<?= e(Markup::href($d['url2'])) ?>"<?= $ext($d['url2']) ?>><?= e($d['label2']) ?></a><?php endif; ?>
</div>
