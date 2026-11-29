<?php
/** Block: information / promotion notice. */
use App\Services\PageBuilder\Markup;

$html = Markup::html($d['text']);
if ($html === '') {
    return;
}
?>
<div class="pb-notice is-<?= e($d['look']) ?>" role="note"><i class="bi bi-<?= e($d['icon']) ?>"></i><div class="pb-prose" dir="auto"><?= $html ?></div></div>
