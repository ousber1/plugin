<?php defined('APP') || exit; $f = flash(); if ($f) : ?>
<div class="flash flash-<?= e($f['type']) ?>" role="<?= $f['type'] === 'error' ? 'alert' : 'status' ?>"><?= e($f['message']) ?></div>
<?php endif;
