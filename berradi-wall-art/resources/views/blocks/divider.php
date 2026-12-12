<?php
/** Block (v2.9): decorative separator between two sections. */
$color = $d['color'] !== '' ? '--pb-div:' . $d['color'] : '';
?>
<div class="pb-divider is-<?= e($d['look']) ?> pb-div-<?= e($d['size']) ?>" style="<?= e($color) ?>" role="separator" aria-hidden="true">
    <?php if ($d['look'] === 'icon'): ?><span></span><i class="bi bi-<?= e($d['icon']) ?>"></i><span></span>
    <?php elseif ($d['look'] === 'wave'): ?><svg viewBox="0 0 1200 40" preserveAspectRatio="none"><path d="M0 20 Q 75 0 150 20 T 300 20 T 450 20 T 600 20 T 750 20 T 900 20 T 1050 20 T 1200 20" fill="none" stroke="currentColor" stroke-width="2"/></svg>
    <?php elseif ($d['look'] === 'zigzag'): ?><svg viewBox="0 0 1200 24" preserveAspectRatio="none"><path d="M0 12 L 25 2 L 50 22 L 75 2 L 100 22 L 125 2 L 150 22 L 175 2 L 200 22 L 225 2 L 250 22 L 275 2 L 300 22 L 325 2 L 350 22 L 375 2 L 400 22 L 425 2 L 450 22 L 475 2 L 500 22 L 525 2 L 550 22 L 575 2 L 600 22 L 625 2 L 650 22 L 675 2 L 700 22 L 725 2 L 750 22 L 775 2 L 800 22 L 825 2 L 850 22 L 875 2 L 900 22 L 925 2 L 950 22 L 975 2 L 1000 22 L 1025 2 L 1050 22 L 1075 2 L 1100 22 L 1125 2 L 1150 22 L 1175 2 L 1200 12" fill="none" stroke="currentColor" stroke-width="2"/></svg>
    <?php else: ?><span></span><?php endif; ?>
</div>
