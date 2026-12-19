<?php defined('APP') || exit;
/** @var array $p */
$monthly = (float) $p['price'] / max(1, (int) $p['months']);
$save = ($p['baseline_monthly'] && (float) $p['baseline_monthly'] > $monthly) ? (int) round((1 - $monthly / (float) $p['baseline_monthly']) * 100) : 0;
$feats = array_filter(array_map('trim', preg_split('/\r?\n/', (string) $p['features'])));
?>
<article class="plan<?= $p['featured'] ? ' featured' : '' ?>">
    <?php if ($p['badge']) : ?><span class="plan-badge"><?= e($p['badge']) ?></span><?php endif; ?>
    <h3><?= e($p['name']) ?></h3>
    <p class="plan-term"><?= (int) $p['months'] ?> month<?= (int) $p['months'] > 1 ? 's' : '' ?> · <?= (int) $p['connections'] ?> connection<?= (int) $p['connections'] > 1 ? 's' : '' ?></p>
    <p class="plan-price"><strong><?= e(money($p['price'])) ?></strong><?php if ((int) $p['months'] > 1) : ?><span><?= e(money($monthly)) ?>/mo</span><?php endif; ?></p>
    <?php if ($save > 0) : ?><p class="plan-save">Save <?= $save ?>%</p><?php endif; ?>
    <ul class="checks">
        <?php foreach ($feats as $f) : ?><li><?= e($f) ?></li><?php endforeach; ?>
        <li>One-time payment, no auto-renewal</li>
    </ul>
    <a class="btn <?= $p['featured'] ? 'btn-primary' : 'btn-outline' ?> btn-block" href="<?= e(url('checkout/' . $p['slug'])) ?>">Choose <?= e($p['name']) ?></a>
</article>
