<?php defined('APP') || exit; /** @var array $d */ if (($d['eyebrow'] ?? '') !== '' || ($d['title'] ?? '') !== '' || ($d['intro'] ?? '') !== '') : ?>
<header class="sb-head">
    <?php if (($d['eyebrow'] ?? '') !== '') : ?><p class="eyebrow"><?= e($d['eyebrow']) ?></p><?php endif; ?>
    <?php if (($d['title'] ?? '') !== '') : ?><h2><?= e($d['title']) ?></h2><?php endif; ?>
    <?php if (($d['intro'] ?? '') !== '') : ?><p class="sb-intro"><?= nl2br(e($d['intro'])) ?></p><?php endif; ?>
</header>
<?php endif; ?>
