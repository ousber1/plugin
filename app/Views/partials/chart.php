<?php /** Graphique Chart.js (rendu par assets/js/finance.js). Variables : $id, $cfg (array), $height (px), $label (texte accessible) */ ?>
<div style="position:relative;height:<?= (int) ($height ?? 280) ?>px"><canvas id="<?= e($id) ?>" role="img" aria-label="<?= e($label ?? '') ?>"></canvas></div>
<script type="application/json" data-chart="<?= e($id) ?>"><?= json_encode($cfg, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
