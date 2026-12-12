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
// v3.0: text of the main button readable on the accent actually used (theme, owner colour or gold tone)
$eff = $hs['accent'] ?? ($tone === 'gold' ? '#6e5326' : (\App\Core\App::instance()->isInstalled() ? \App\Services\Theme::current()['accent'] : '#c6a66b'));
$T = \App\Services\Theme::class;
$vars[] = '--hs-on-accent:' . ($T::contrast($eff, '#ffffff') >= $T::contrast($eff, '#17140f') ? '#ffffff' : '#17140f');
$vars[] = '--hs-overlay:' . number_format($hs['overlay'] / 100, 2, '.', '');
echo 'class="hs hs-' . e($hs['style']) . ' hs-tone-' . e($tone) . ' hs-ink-' . $ink . ' hs-h-' . e($hs['height']) . ' hs-align-' . e($hs['align'])
    . ($hs['animate'] ? ' hs-anim' : '') . (($extra ?? '') !== '' ? ' ' . e($extra) : '') . '" style="' . e(implode(';', $vars)) . '" data-hero-studio';
