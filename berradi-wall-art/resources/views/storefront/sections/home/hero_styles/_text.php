<?php
/** Shared text block of the hero studio: eyebrow, title, subtitle, buttons, points, rating, search. Vars: $hs */
use App\Services\HeroStudio;
?>
<div class="hs-text">
    <?php if ($hs['eyebrow'] !== ''): ?><p class="hs-eyebrow hs-rise"><span class="hs-dash" aria-hidden="true"></span><?= e($hs['eyebrow']) ?></p><?php endif; ?>
    <h1 class="hs-title hs-rise" style="--d:1"><?= HeroStudio::titleHtml($hs['title']) ?></h1>
    <?php if ($hs['subtitle'] !== ''): ?><p class="hs-sub hs-rise" style="--d:2"><?= e($hs['subtitle']) ?></p><?php endif; ?>
    <?php if ($hs['show_search']): ?>
        <form class="hs-search hs-rise" style="--d:3" action="<?= e(route('shop.index')) ?>" method="get" role="search">
            <i class="bi bi-search" aria-hidden="true"></i>
            <input type="search" name="q" placeholder="<?= e(__('hero.search_ph')) ?>" aria-label="<?= e(__('hero.search_ph')) ?>" maxlength="100">
            <button type="submit"><?= e(__('hero.search_btn')) ?></button>
        </form>
    <?php endif; ?>
    <div class="hs-ctas hs-rise" style="--d:3">
        <?php if ($hs['btn1_label'] !== ''): ?><a class="btn hs-btn-main btn-lg" href="<?= e($hs['btn1_url']) ?>"><?= e($hs['btn1_label']) ?> <i class="bi bi-arrow-<?= is_rtl() ? 'left' : 'right' ?>" aria-hidden="true"></i></a><?php endif; ?>
        <?php if ($hs['btn2_label'] !== ''): ?><a class="btn hs-btn-ghost btn-lg" href="<?= e($hs['btn2_url']) ?>"><?= e($hs['btn2_label']) ?></a><?php endif; ?>
    </div>
    <?php if ($hs['points'] !== [] || ($hs['show_rating'] && $hs['rating']['count'] > 0)): ?>
        <ul class="hs-points hs-rise" style="--d:4">
            <?php if ($hs['show_rating'] && $hs['rating']['count'] > 0): ?>
                <li class="hs-rating"><span class="hs-stars" aria-hidden="true"><?= str_repeat('<i class="bi bi-star-fill"></i>', (int) round($hs['rating']['avg'])) ?></span><?= e(__('hero.rating', ['avg' => number_format((float) $hs['rating']['avg'], 1, locale() === 'fr' ? ',' : '.', ''), 'count' => $hs['rating']['count']])) ?></li>
            <?php endif; ?>
            <?php foreach ($hs['points'] as $pt): ?><li><i class="bi bi-check2" aria-hidden="true"></i><?= e($pt) ?></li><?php endforeach; ?>
        </ul>
    <?php endif; ?>
</div>
