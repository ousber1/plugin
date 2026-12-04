<?php
/** Shared opening attributes of a hero studio section. Vars: $hs (HeroStudio::config()), $extra (classes) */
$tone = $hs['tone'];
$ink = $tone === 'custom' ? \App\Services\HeroStudio::inkFor($hs['bg']) : ($tone === 'dark' ? 'dark' : 'light');
$vars = [];
if ($tone === 'custom') {
    $vars[] = '--hs-bg:' . $hs['bg'];
}
if ($hs['accent'] !== null) {
    $vars[] = '--hs-accent:' . $hs['accent'];
}
$vars[] = '--hs-overlay:' . number_format($hs['overlay'] / 100, 2, '.', '');
echo 'class="hs hs-' . e($hs['style']) . ' hs-tone-' . e($tone) . ' hs-ink-' . $ink . ' hs-h-' . e($hs['height']) . ' hs-align-' . e($hs['align'])
    . ($hs['animate'] ? ' hs-anim' : '') . (($extra ?? '') !== '' ? ' ' . e($extra) : '') . '" style="' . e(implode(';', $vars)) . '" data-hero-studio';
