<?php defined('APP') || exit; ?>
<section<?= $attrs ?>><div class="wrap">
    <div class="cta2">
        <h2><?= e($d['title']) ?></h2>
        <?php if ($d['text'] !== '') : ?><p class="cta2-text"><?= nl2br(e($d['text'])) ?></p><?php endif; ?>
        <div class="hero2-cta">
            <?php if ($d['btn1_text'] !== '') : ?><a class="btn btn-white btn-lg" href="<?= e(App\Builder::href($d['btn1_url'])) ?>"><?= e($d['btn1_text']) ?></a><?php endif; ?>
            <?php if ($d['btn2_text'] !== '') : ?><a class="btn btn-ghost btn-lg" href="<?= e(App\Builder::href($d['btn2_url'])) ?>"><?= e($d['btn2_text']) ?></a><?php endif; ?>
        </div>
        <?php if ($d['small'] !== '') : ?><p class="small muted"><?= e($d['small']) ?></p><?php endif; ?>
    </div>
</div></section>
