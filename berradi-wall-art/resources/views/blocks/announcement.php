<?php
/** Block (v3.0): announcement strip with an icon, a short message and an optional link. */
use App\Services\PageBuilder\Markup;

if ($d['text'] === '') {
    return;
}
$href = $d['url'] !== '' ? Markup::href($d['url']) : '';
?>
<div class="pb-announce is-<?= e($d['look']) ?>">
    <i class="bi bi-<?= e($d['icon']) ?>" aria-hidden="true"></i>
    <span class="pb-announce-text"><?= e($d['text']) ?></span>
    <?php if ($href !== '' && $d['button'] !== ''): ?><a class="pb-announce-btn" href="<?= e($href) ?>"><?= e($d['button']) ?> <i class="bi bi-arrow-<?= is_rtl() ? 'left' : 'right' ?>-short" aria-hidden="true"></i></a><?php endif; ?>
</div>
