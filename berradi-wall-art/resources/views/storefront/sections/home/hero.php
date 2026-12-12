<?php
/**
 * Home section: hero. The design and its texts, buttons, photos and colours are chosen in
 * Apparence → Hero d'accueil (HeroStudio). "classic" = banners carousel / original hero.
 */
$heroStyle = \App\Core\App::instance()->isInstalled() ? \App\Services\HeroStudio::style() : 'classic';
echo $this->insert('storefront/sections/home/hero_styles/' . $heroStyle, $heroStyle === 'classic' ? [] : ['hs' => \App\Services\HeroStudio::config()]);
