<?php defined('APP') || exit;
$img = App\Builder::img((string) $d['image']);
$stats = array_filter($d['stats'] ?? [], static fn($s) => trim((string) $s['value']) !== '');
$ticks = array_filter(array_map('trim', explode("\n", (string) ($d['ticks'] ?? ''))));
?>
<section<?= $attrs ?>>
    <div class="hero2 h-<?= e($d['height']) ?> l-<?= e($d['layout']) ?>"<?= $img ? ' style="--hero-img:url(\'' . e(str_replace("'", '', $img)) . '\');--hero-ov:' . ((int) $d['overlay'] / 100) . '"' : '' ?>>
        <div class="hero2-bg" aria-hidden="true"></div>
        <div class="wrap hero2-in">
            <?php if ($d['eyebrow'] !== '') : ?><p class="hero2-eyebrow"><?= e($d['eyebrow']) ?></p><?php endif; ?>
            <h1><?= e($d['title']) ?></h1>
            <?php if ($d['subtitle'] !== '') : ?><p class="hero2-sub"><?= nl2br(e($d['subtitle'])) ?></p><?php endif; ?>
            <?php if ($d['text'] !== '') : ?><p class="hero2-text"><?= nl2br(rich($d['text'])) ?></p><?php endif; ?>
            <div class="hero2-cta">
                <?php if ($d['btn1_text'] !== '') : ?><a class="btn btn-white btn-lg" href="<?= e(App\Builder::href($d['btn1_url'])) ?>"><?= icon('play', 18) ?> <?= e($d['btn1_text']) ?></a><?php endif; ?>
                <?php if ($d['btn2_text'] !== '') : ?><a class="hero2-link" href="<?= e(App\Builder::href($d['btn2_url'])) ?>"><?= e($d['btn2_text']) ?> →</a><?php endif; ?>
            </div>
            <?php if ($ticks) : ?><ul class="hero2-ticks"><?php foreach ($ticks as $t) : ?><li><?= icon('check', 15) ?> <?= e($t) ?></li><?php endforeach; ?></ul><?php endif; ?>
            <?php if ($stats) : ?><dl class="hero2-stats"><?php foreach ($stats as $s) : ?><div><dt><?= e($s['label']) ?></dt><dd><?= e($s['value']) ?></dd></div><?php endforeach; ?></dl><?php endif; ?>
            <?php if (!empty($d['scroll_hint'])) : ?><span class="hero2-scroll" aria-hidden="true"><svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2"><path d="m6 9 6 6 6-6"/></svg></span><?php endif; ?>
        </div>
    </div>
</section>
