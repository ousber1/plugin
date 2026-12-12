<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Storefront themes (Apparence → Thème): ready-made styles (colours, fonts, button and card shapes, light or dark
 * menu and footer) that the owner can fine-tune. A theme only sets CSS variables; app.css reads them, so the
 * shop's layout and features stay the same whatever the theme.
 *
 * Staff with the "pages.manage" permission can preview any theme with ?theme_preview=key before saving it.
 */
final class Theme
{
    /** Font pairs offered (display font, body font) — only these families are ever requested from Google Fonts. */
    public const FONTS = [
        'cormorant_inter' => ['Cormorant Garamond', 'serif', 'Inter', 'sans-serif', 500],
        'playfair_karla' => ['Playfair Display', 'serif', 'Karla', 'sans-serif', 600],
        'poppins_nunito' => ['Poppins', 'sans-serif', 'Nunito Sans', 'sans-serif', 600],
        'jost' => ['Jost', 'sans-serif', 'Jost', 'sans-serif', 500],
        'quicksand_nunito' => ['Quicksand', 'sans-serif', 'Nunito', 'sans-serif', 700],
        'manrope' => ['Manrope', 'sans-serif', 'Manrope', 'sans-serif', 700],
        'dmserif_dmsans' => ['DM Serif Display', 'serif', 'DM Sans', 'sans-serif', 400],
        'lora_sourcesans' => ['Lora', 'serif', 'Source Sans 3', 'sans-serif', 600],
        // v2.9
        'fraunces_worksans' => ['Fraunces', 'serif', 'Work Sans', 'sans-serif', 600],
        'spacegrotesk' => ['Space Grotesk', 'sans-serif', 'Space Grotesk', 'sans-serif', 600],
        'syne_inter' => ['Syne', 'sans-serif', 'Inter', 'sans-serif', 700],
        'marcellus_mulish' => ['Marcellus', 'serif', 'Mulish', 'sans-serif', 400],
        'outfit' => ['Outfit', 'sans-serif', 'Outfit', 'sans-serif', 600],
        'bodoni_figtree' => ['Bodoni Moda', 'serif', 'Figtree', 'sans-serif', 500],
    ];

    /** Arabic fonts offered. */
    public const FONTS_AR = ['tajawal' => 'Tajawal', 'cairo' => 'Cairo', 'almarai' => 'Almarai', 'elmessiri' => 'El Messiri',
        'readex' => 'Readex Pro', 'changa' => 'Changa', 'amiri' => 'Amiri'];

    /** Google Fonts specification of each family (weights actually used). */
    private const FAMILY_SPEC = [
        'Cormorant Garamond' => 'Cormorant+Garamond:ital,wght@0,400;0,500;0,600;1,400;1,500',
        'Inter' => 'Inter:wght@400;500;600;700',
        'Playfair Display' => 'Playfair+Display:wght@400;500;600;700',
        'Karla' => 'Karla:wght@400;500;600;700',
        'Poppins' => 'Poppins:wght@400;500;600;700',
        'Nunito Sans' => 'Nunito+Sans:wght@400;600;700',
        'Jost' => 'Jost:wght@400;500;600;700',
        'Quicksand' => 'Quicksand:wght@500;600;700',
        'Nunito' => 'Nunito:wght@400;600;700',
        'Manrope' => 'Manrope:wght@400;500;600;700;800',
        'DM Serif Display' => 'DM+Serif+Display:ital@0;1',
        'DM Sans' => 'DM+Sans:wght@400;500;700',
        'Lora' => 'Lora:wght@400;500;600;700',
        'Source Sans 3' => 'Source+Sans+3:wght@400;600;700',
        'Fraunces' => 'Fraunces:wght@400;600;700',
        'Work Sans' => 'Work+Sans:wght@400;500;600;700',
        'Space Grotesk' => 'Space+Grotesk:wght@400;500;600;700',
        'Syne' => 'Syne:wght@600;700;800',
        'Marcellus' => 'Marcellus',
        'Mulish' => 'Mulish:wght@400;600;700',
        'Outfit' => 'Outfit:wght@400;500;600;700',
        'Bodoni Moda' => 'Bodoni+Moda:wght@400;500;600',
        'Figtree' => 'Figtree:wght@400;500;600;700',
        'Readex Pro' => 'Readex+Pro:wght@400;500;700',
        'Changa' => 'Changa:wght@400;600;700',
        'Amiri' => 'Amiri:wght@400;700',
        'Tajawal' => 'Tajawal:wght@400;500;700',
        'Cairo' => 'Cairo:wght@400;600;700',
        'Almarai' => 'Almarai:wght@400;700',
        'El Messiri' => 'El+Messiri:wght@400;500;700',
    ];

    public const BUTTONS = ['square' => '2px', 'rounded' => '8px', 'soft' => '14px', 'pill' => '999px'];
    public const CARDS = ['sharp' => ['2px', '4px'], 'soft' => ['8px', '12px'], 'round' => ['14px', '20px']];

    /**
     * Presets. nav / footer: "dark" (primary colour) or "light".
     *
     * @var array<string,array<string,string>>
     */
    public const PRESETS = [
        'classic' => ['accent' => '#c6a66b', 'primary' => '#171717', 'bg' => '#f8f7f4', 'text' => '#292929', 'muted' => '#6f6a62', 'line' => '#e6e1d7',
            'fonts' => 'cormorant_inter', 'font_ar' => 'tajawal', 'buttons' => 'square', 'cards' => 'sharp', 'nav' => 'dark', 'footer' => 'dark', 'caps' => '1',
            'header' => 'classic', 'card' => 'classic', 'product' => 'classic', 'details' => 'tabs', 'footer_layout' => 'columns', 'spacing' => 'normal', 'buybox' => 'plain', 'photo' => 'square', 'hover' => 'swap', 'motion' => 'on', 'texture' => 'none', 'titles' => 'plain',
            'menu' => 'plain', 'sections' => 'flat', 'home' => 'store', 'hero' => 'classic', 'hero_tone' => 'primary', 'width' => 'normal'],
        'artisan' => ['accent' => '#f1641e', 'primary' => '#222222', 'bg' => '#ffffff', 'text' => '#222222', 'muted' => '#595959', 'line' => '#e1e3df',
            'fonts' => 'poppins_nunito', 'font_ar' => 'cairo', 'buttons' => 'pill', 'cards' => 'round', 'nav' => 'light', 'footer' => 'light', 'caps' => '0',
            'header' => 'bold', 'card' => 'marketplace', 'product' => 'marketplace', 'details' => 'accordion', 'footer_layout' => 'big', 'spacing' => 'compact', 'buybox' => 'card', 'photo' => 'square', 'hover' => 'lift', 'motion' => 'on', 'texture' => 'none', 'titles' => 'plain',
            'menu' => 'pill', 'sections' => 'cards', 'home' => 'market', 'hero' => 'gifts', 'hero_tone' => 'soft', 'width' => 'wide'],
        // v3.6 deep green, gold and cream boutique: trust bar, "all categories" button, slide hero, 3-column product page
        'emeraude' => ['accent' => '#c29a48', 'primary' => '#0e4634', 'bg' => '#fbf8f1', 'text' => '#1d2a24', 'muted' => '#5c6a63', 'line' => '#e8e1d2',
            'fonts' => 'playfair_karla', 'font_ar' => 'elmessiri', 'buttons' => 'pill', 'cards' => 'round', 'nav' => 'light', 'footer' => 'dark', 'caps' => '0',
            'header' => 'boutique', 'card' => 'boutique', 'product' => 'studio', 'details' => 'tabs', 'footer_layout' => 'boutique', 'spacing' => 'normal', 'buybox' => 'card', 'photo' => 'square', 'hover' => 'lift', 'motion' => 'on', 'texture' => 'none', 'titles' => 'lines',
            'menu' => 'underline', 'sections' => 'flat', 'home' => 'boutique', 'hero' => 'slides', 'hero_tone' => 'primary', 'width' => 'normal'],
        'minimal' => ['accent' => '#111111', 'primary' => '#111111', 'bg' => '#ffffff', 'text' => '#1a1a1a', 'muted' => '#707070', 'line' => '#eaeaea',
            'fonts' => 'jost', 'font_ar' => 'tajawal', 'buttons' => 'square', 'cards' => 'sharp', 'nav' => 'light', 'footer' => 'light', 'caps' => '1',
            'header' => 'minimal', 'card' => 'minimal', 'product' => 'grid', 'details' => 'accordion', 'footer_layout' => 'minimal', 'spacing' => 'airy', 'buybox' => 'plain', 'photo' => 'portrait', 'hover' => 'zoom', 'motion' => 'on', 'texture' => 'none', 'titles' => 'plain',
            'menu' => 'underline', 'sections' => 'flat', 'home' => 'gallery', 'hero' => 'editorial', 'hero_tone' => 'soft', 'width' => 'normal'],
        'boheme' => ['accent' => '#c4693d', 'primary' => '#3b2a22', 'bg' => '#fbf7f2', 'text' => '#3b2a22', 'muted' => '#7a6a5f', 'line' => '#eadfd3',
            'fonts' => 'playfair_karla', 'font_ar' => 'elmessiri', 'buttons' => 'rounded', 'cards' => 'soft', 'nav' => 'dark', 'footer' => 'dark', 'caps' => '0',
            'header' => 'centered', 'card' => 'polaroid', 'product' => 'showcase', 'details' => 'tabs', 'footer_layout' => 'centered', 'spacing' => 'normal', 'buybox' => 'card', 'photo' => 'square', 'hover' => 'swap', 'motion' => 'on', 'texture' => 'none', 'titles' => 'plain',
            'menu' => 'plain', 'sections' => 'alternate', 'home' => 'magazine', 'hero' => 'gallery', 'hero_tone' => 'soft', 'width' => 'normal'],
        'luxe' => ['accent' => '#b8975a', 'primary' => '#0f1a2b', 'bg' => '#f6f3ee', 'text' => '#1e2430', 'muted' => '#69707d', 'line' => '#e3ded4',
            'fonts' => 'dmserif_dmsans', 'font_ar' => 'elmessiri', 'buttons' => 'square', 'cards' => 'soft', 'nav' => 'dark', 'footer' => 'dark', 'caps' => '1',
            'header' => 'centered', 'card' => 'overlay', 'product' => 'grid', 'details' => 'accordion', 'footer_layout' => 'split', 'spacing' => 'airy', 'buybox' => 'plain', 'photo' => 'portrait', 'hover' => 'zoom', 'motion' => 'on', 'texture' => 'none', 'titles' => 'plain',
            'menu' => 'caps', 'sections' => 'lined', 'home' => 'luxe', 'hero' => 'spotlight', 'hero_tone' => 'primary', 'width' => 'normal'],
        'pastel' => ['accent' => '#e58fa0', 'primary' => '#4a3b4f', 'bg' => '#fff8f7', 'text' => '#3f3443', 'muted' => '#74667a', 'line' => '#f1e1e4',
            'fonts' => 'quicksand_nunito', 'font_ar' => 'almarai', 'buttons' => 'pill', 'cards' => 'round', 'nav' => 'light', 'footer' => 'dark', 'caps' => '0',
            'header' => 'boxed', 'card' => 'bordered', 'product' => 'classic', 'details' => 'accordion', 'footer_layout' => 'big', 'spacing' => 'normal', 'buybox' => 'shadow', 'photo' => 'square', 'hover' => 'lift', 'motion' => 'on', 'texture' => 'none', 'titles' => 'plain',
            'menu' => 'pill', 'sections' => 'cards', 'home' => 'gifts', 'hero' => 'gifts', 'hero_tone' => 'soft', 'width' => 'normal'],
        'modern' => ['accent' => '#2f5bea', 'primary' => '#0e1525', 'bg' => '#f6f7fb', 'text' => '#1b2233', 'muted' => '#667085', 'line' => '#e4e7ec',
            'fonts' => 'manrope', 'font_ar' => 'cairo', 'buttons' => 'rounded', 'cards' => 'round', 'nav' => 'light', 'footer' => 'dark', 'caps' => '0',
            'header' => 'compact', 'card' => 'overlay', 'product' => 'grid', 'details' => 'accordion', 'footer_layout' => 'split', 'spacing' => 'compact', 'buybox' => 'shadow', 'photo' => 'square', 'hover' => 'swap', 'motion' => 'on', 'texture' => 'none', 'titles' => 'plain',
            'menu' => 'underline', 'sections' => 'alternate', 'home' => 'modern', 'hero' => 'mosaic', 'hero_tone' => 'primary', 'width' => 'wide'],
        'nature' => ['accent' => '#5e8c4a', 'primary' => '#1f3a2e', 'bg' => '#f5f7f2', 'text' => '#22302a', 'muted' => '#66736b', 'line' => '#dfe6da',
            'fonts' => 'lora_sourcesans', 'font_ar' => 'tajawal', 'buttons' => 'rounded', 'cards' => 'soft', 'nav' => 'dark', 'footer' => 'dark', 'caps' => '0',
            'header' => 'classic', 'card' => 'minimal', 'product' => 'thumbs_left', 'details' => 'tabs', 'footer_layout' => 'columns', 'spacing' => 'airy', 'buybox' => 'card', 'photo' => 'landscape', 'hover' => 'zoom', 'motion' => 'on', 'texture' => 'none', 'titles' => 'plain',
            'menu' => 'plain', 'sections' => 'alternate', 'home' => 'calm', 'hero' => 'gallery', 'hero_tone' => 'soft', 'width' => 'normal'],
        'galerie' => ['accent' => '#8a6a3f', 'primary' => '#1c1c1c', 'bg' => '#ffffff', 'text' => '#1c1c1c', 'muted' => '#666666', 'line' => '#ececec',
            'fonts' => 'dmserif_dmsans', 'font_ar' => 'elmessiri', 'buttons' => 'square', 'cards' => 'sharp', 'nav' => 'light', 'footer' => 'dark', 'caps' => '1',
            'header' => 'split', 'card' => 'framed', 'product' => 'stacked', 'details' => 'accordion', 'footer_layout' => 'minimal', 'spacing' => 'airy', 'buybox' => 'plain', 'photo' => 'wall', 'hover' => 'none', 'motion' => 'off', 'texture' => 'none', 'titles' => 'plain',
            'menu' => 'caps', 'sections' => 'lined', 'home' => 'gallery', 'hero' => 'wall', 'hero_tone' => 'soft', 'width' => 'wide'],
        'editorial' => ['accent' => '#a63d26', 'primary' => '#201a17', 'bg' => '#faf6f0', 'text' => '#201a17', 'muted' => '#665a51', 'line' => '#e8dfd3',
            'fonts' => 'playfair_karla', 'font_ar' => 'elmessiri', 'buttons' => 'rounded', 'cards' => 'soft', 'nav' => 'dark', 'footer' => 'dark', 'caps' => '0',
            'header' => 'centered', 'card' => 'bordered', 'product' => 'wide', 'details' => 'tabs', 'footer_layout' => 'columns', 'spacing' => 'normal', 'buybox' => 'card', 'photo' => 'portrait', 'hover' => 'swap', 'motion' => 'on', 'texture' => 'none', 'titles' => 'plain',
            'menu' => 'underline', 'sections' => 'lined', 'home' => 'magazine', 'hero' => 'editorial', 'hero_tone' => 'soft', 'width' => 'normal'],
        'boutique' => ['accent' => '#6d4fc2', 'primary' => '#2b2140', 'bg' => '#fbf9fd', 'text' => '#2b2140', 'muted' => '#625a75', 'line' => '#e9e4f0',
            'fonts' => 'manrope', 'font_ar' => 'cairo', 'buttons' => 'pill', 'cards' => 'round', 'nav' => 'light', 'footer' => 'dark', 'caps' => '0',
            'header' => 'boxed', 'card' => 'gallery', 'product' => 'centered', 'details' => 'accordion', 'footer_layout' => 'split', 'spacing' => 'normal', 'buybox' => 'shadow', 'photo' => 'square', 'hover' => 'lift', 'motion' => 'on', 'texture' => 'none', 'titles' => 'plain',
            'menu' => 'pill', 'sections' => 'cards', 'home' => 'photo', 'hero' => 'mosaic', 'hero_tone' => 'accent', 'width' => 'normal'],
        // v4.0 corporate gifts: ink navy, brass and ivory; quote button in the header, business hero with a photo collage
        'signature' => ['accent' => '#d4a24c', 'primary' => '#14213d', 'bg' => '#f7f5f0', 'text' => '#141b2b', 'muted' => '#5d6578', 'line' => '#e4e0d6',
            'fonts' => 'fraunces_worksans', 'font_ar' => 'readex', 'buttons' => 'rounded', 'cards' => 'soft', 'nav' => 'light', 'footer' => 'dark', 'caps' => '0',
            'header' => 'business', 'card' => 'boutique', 'product' => 'studio', 'details' => 'tabs', 'footer_layout' => 'boutique', 'spacing' => 'normal', 'buybox' => 'card', 'photo' => 'square', 'hover' => 'lift', 'motion' => 'on', 'texture' => 'none', 'titles' => 'bar',
            'menu' => 'underline', 'sections' => 'flat', 'home' => 'signature', 'hero' => 'business', 'hero_tone' => 'primary', 'width' => 'wide'],
        // ---------------- v2.9 professional
        'corporate' => ['accent' => '#1f6feb', 'primary' => '#0b1f3a', 'bg' => '#ffffff', 'text' => '#152238', 'muted' => '#5b6b82', 'line' => '#e2e8f0',
            'fonts' => 'outfit', 'font_ar' => 'readex', 'buttons' => 'rounded', 'cards' => 'soft', 'nav' => 'light', 'footer' => 'dark', 'caps' => '0',
            'header' => 'compact', 'card' => 'bordered', 'product' => 'thumbs_left', 'details' => 'tabs', 'footer_layout' => 'big', 'spacing' => 'compact', 'buybox' => 'card', 'photo' => 'square', 'hover' => 'lift', 'motion' => 'on', 'texture' => 'none', 'titles' => 'bar',
            'menu' => 'underline', 'sections' => 'alternate', 'home' => 'business', 'hero' => 'spotlight', 'hero_tone' => 'primary', 'width' => 'wide'],
        'prestige' => ['accent' => '#c9a96e', 'primary' => '#0d0d0d', 'bg' => '#fbfaf7', 'text' => '#161616', 'muted' => '#6b665d', 'line' => '#e9e4da',
            'fonts' => 'bodoni_figtree', 'font_ar' => 'amiri', 'buttons' => 'square', 'cards' => 'sharp', 'nav' => 'dark', 'footer' => 'dark', 'caps' => '1',
            'header' => 'split', 'card' => 'framed', 'product' => 'stacked', 'details' => 'accordion', 'footer_layout' => 'centered', 'spacing' => 'airy', 'buybox' => 'plain', 'photo' => 'portrait', 'hover' => 'zoom', 'motion' => 'on', 'texture' => 'none', 'titles' => 'underline',
            'menu' => 'caps', 'sections' => 'lined', 'home' => 'luxe', 'hero' => 'wall', 'hero_tone' => 'primary', 'width' => 'normal'],
        'scandinave' => ['accent' => '#7f9c8a', 'primary' => '#2e3532', 'bg' => '#f7f6f3', 'text' => '#2e3532', 'muted' => '#626965', 'line' => '#e5e3dd',
            'fonts' => 'outfit', 'font_ar' => 'tajawal', 'buttons' => 'soft', 'cards' => 'soft', 'nav' => 'light', 'footer' => 'light', 'caps' => '0',
            'header' => 'minimal', 'card' => 'minimal', 'product' => 'grid', 'details' => 'accordion', 'footer_layout' => 'minimal', 'spacing' => 'airy', 'buybox' => 'plain', 'photo' => 'landscape', 'hover' => 'zoom', 'motion' => 'on', 'texture' => 'none', 'titles' => 'plain',
            'menu' => 'plain', 'sections' => 'flat', 'home' => 'calm', 'hero' => 'editorial', 'hero_tone' => 'soft', 'width' => 'normal'],
        'studio' => ['accent' => '#ff5a36', 'primary' => '#121212', 'bg' => '#f4f4f1', 'text' => '#121212', 'muted' => '#5f5f5a', 'line' => '#dcdcd6',
            'fonts' => 'spacegrotesk', 'font_ar' => 'changa', 'buttons' => 'square', 'cards' => 'sharp', 'nav' => 'light', 'footer' => 'dark', 'caps' => '1',
            'header' => 'bold', 'card' => 'gallery', 'product' => 'wide', 'details' => 'tabs', 'footer_layout' => 'split', 'spacing' => 'compact', 'buybox' => 'shadow', 'photo' => 'square', 'hover' => 'tilt', 'motion' => 'on', 'texture' => 'lines', 'titles' => 'bar',
            'menu' => 'caps', 'sections' => 'lined', 'home' => 'lookbook', 'hero' => 'mosaic', 'hero_tone' => 'accent', 'width' => 'wide'],
        'riad' => ['accent' => '#1d7a74', 'primary' => '#3a1f14', 'bg' => '#fbf5ec', 'text' => '#3a1f14', 'muted' => '#7a6455', 'line' => '#ecdcc6',
            'fonts' => 'marcellus_mulish', 'font_ar' => 'amiri', 'buttons' => 'rounded', 'cards' => 'soft', 'nav' => 'dark', 'footer' => 'dark', 'caps' => '0',
            'header' => 'centered', 'card' => 'polaroid', 'product' => 'showcase', 'details' => 'tabs', 'footer_layout' => 'big', 'spacing' => 'normal', 'buybox' => 'card', 'photo' => 'square', 'hover' => 'swap', 'motion' => 'on', 'texture' => 'zellige', 'titles' => 'ornament',
            'menu' => 'plain', 'sections' => 'alternate', 'home' => 'luxe', 'hero' => 'spotlight', 'hero_tone' => 'primary', 'width' => 'normal'],
        // ---------------- v2.9 creative
        'pop' => ['accent' => '#e8336d', 'primary' => '#1b1a3a', 'bg' => '#fffdf6', 'text' => '#1b1a3a', 'muted' => '#5d5b78', 'line' => '#efe9d6',
            'fonts' => 'syne_inter', 'font_ar' => 'changa', 'buttons' => 'pill', 'cards' => 'round', 'nav' => 'light', 'footer' => 'dark', 'caps' => '0',
            'header' => 'boxed', 'card' => 'polaroid', 'product' => 'centered', 'details' => 'accordion', 'footer_layout' => 'big', 'spacing' => 'normal', 'buybox' => 'shadow', 'photo' => 'square', 'hover' => 'tilt', 'motion' => 'on', 'texture' => 'dots', 'titles' => 'marker',
            'menu' => 'pill', 'sections' => 'cards', 'home' => 'gifts', 'hero' => 'gifts', 'hero_tone' => 'accent', 'width' => 'normal'],
        'sunset' => ['accent' => '#f0715a', 'primary' => '#3d1d33', 'bg' => '#fff6f1', 'text' => '#3d1d33', 'muted' => '#7b5f6e', 'line' => '#f3dfd6',
            'fonts' => 'fraunces_worksans', 'font_ar' => 'elmessiri', 'buttons' => 'pill', 'cards' => 'round', 'nav' => 'light', 'footer' => 'dark', 'caps' => '0',
            'header' => 'split', 'card' => 'overlay', 'product' => 'showcase', 'details' => 'accordion', 'footer_layout' => 'centered', 'spacing' => 'normal', 'buybox' => 'shadow', 'photo' => 'portrait', 'hover' => 'glow', 'motion' => 'on', 'texture' => 'grain', 'titles' => 'underline',
            'menu' => 'pill', 'sections' => 'cards', 'home' => 'promo', 'hero' => 'gallery', 'hero_tone' => 'soft', 'width' => 'normal'],
        'ocean' => ['accent' => '#14a3a3', 'primary' => '#0c2f3f', 'bg' => '#f4f9f9', 'text' => '#0f2a36', 'muted' => '#577079', 'line' => '#dae8ea',
            'fonts' => 'manrope', 'font_ar' => 'readex', 'buttons' => 'soft', 'cards' => 'round', 'nav' => 'dark', 'footer' => 'dark', 'caps' => '0',
            'header' => 'classic', 'card' => 'classic', 'product' => 'classic', 'details' => 'tabs', 'footer_layout' => 'columns', 'spacing' => 'normal', 'buybox' => 'card', 'photo' => 'square', 'hover' => 'glow', 'motion' => 'on', 'texture' => 'none', 'titles' => 'bar',
            'menu' => 'underline', 'sections' => 'alternate', 'home' => 'express', 'hero' => 'gallery', 'hero_tone' => 'primary', 'width' => 'normal'],
        'kraft' => ['accent' => '#a0522d', 'primary' => '#2f2419', 'bg' => '#f3ebdd', 'text' => '#2f2419', 'muted' => '#6f604f', 'line' => '#e0d3bd',
            'fonts' => 'fraunces_worksans', 'font_ar' => 'almarai', 'buttons' => 'rounded', 'cards' => 'soft', 'nav' => 'light', 'footer' => 'dark', 'caps' => '0',
            'header' => 'bold', 'card' => 'polaroid', 'product' => 'thumbs_left', 'details' => 'tabs', 'footer_layout' => 'big', 'spacing' => 'normal', 'buybox' => 'card', 'photo' => 'square', 'hover' => 'lift', 'motion' => 'on', 'texture' => 'paper', 'titles' => 'ornament',
            'menu' => 'plain', 'sections' => 'alternate', 'home' => 'story', 'hero' => 'editorial', 'hero_tone' => 'soft', 'width' => 'normal'],
        'neo' => ['accent' => '#7c3aed', 'primary' => '#0f0a1e', 'bg' => '#f7f5ff', 'text' => '#17112b', 'muted' => '#615a7a', 'line' => '#e6e1f5',
            'fonts' => 'spacegrotesk', 'font_ar' => 'readex', 'buttons' => 'soft', 'cards' => 'round', 'nav' => 'dark', 'footer' => 'dark', 'caps' => '0',
            'header' => 'compact', 'card' => 'gallery', 'product' => 'grid', 'details' => 'accordion', 'footer_layout' => 'split', 'spacing' => 'compact', 'buybox' => 'shadow', 'photo' => 'square', 'hover' => 'glow', 'motion' => 'on', 'texture' => 'dots', 'titles' => 'marker',
            'menu' => 'pill', 'sections' => 'cards', 'home' => 'laser', 'hero' => 'mosaic', 'hero_tone' => 'primary', 'width' => 'wide'],
    ];

    /** Page structure options (not colours): header, product cards, product page, details, footer, spacing. */
    public const LAYOUT = [
        'header' => ['classic', 'centered', 'compact', 'split', 'minimal', 'boxed', 'bold', 'boutique', 'business'],
        'card' => ['classic', 'overlay', 'bordered', 'marketplace', 'minimal', 'polaroid', 'framed', 'gallery', 'boutique'],
        'product' => ['classic', 'thumbs_left', 'grid', 'stacked', 'wide', 'centered', 'showcase', 'marketplace', 'studio'],
        'buybox' => ['plain', 'card', 'shadow'],
        'details' => ['tabs', 'accordion'],
        'footer_layout' => ['columns', 'centered', 'minimal', 'big', 'split', 'boutique'],
        'spacing' => ['compact', 'normal', 'airy'],
        // v2.1: product photos (square / portrait / landscape / artwork on a wall), hover effect, animations
        'photo' => ['square', 'portrait', 'landscape', 'wall'],
        'hover' => ['swap', 'zoom', 'lift', 'tilt', 'glow', 'none'],
        'motion' => ['on', 'off'],
        // v2.9: page background texture and style of section titles
        'texture' => ['none', 'paper', 'grain', 'dots', 'lines', 'zellige'],
        'titles' => ['plain', 'underline', 'bar', 'marker', 'ornament', 'lines'],
        // v3.0 structural themes: menu links, home sections look, home page design, hero design and colours
        'menu' => ['plain', 'underline', 'pill', 'caps'],
        'sections' => ['flat', 'alternate', 'cards', 'lined'],
        'home' => ThemeHomes::DESIGNS,
        'hero' => HeroStudio::STYLES,
        'hero_tone' => ThemeHomes::HERO_TONES,
        'width' => ['normal', 'wide'],
    ];

    /** Settings that can be customised on top of a preset. */
    public const CUSTOM = ['accent', 'primary', 'bg', 'fonts', 'font_ar', 'buttons', 'cards', 'nav', 'footer', 'header', 'card', 'product', 'details', 'footer_layout', 'spacing', 'buybox', 'photo', 'hover', 'motion', 'texture', 'titles', 'menu', 'sections', 'home', 'hero', 'hero_tone', 'width'];

    /** Product page style of a product: its own choice, else the theme's (v3.5: shared by the page sections). */
    public static function productLayout(array $p): string
    {
        $layout = (string) (($p['page_layout'] ?? '') ?: (\App\Core\App::instance()->isInstalled() ? self::current()['product'] : 'classic'));
        return in_array($layout, self::LAYOUT['product'], true) ? $layout : 'classic';
    }

    /** @var array<string,string>|null */
    private static ?array $current = null;

    /** Preset shown with ?theme_preview= to a staff member on this request (null = none). */
    private static ?string $previewing = null;

    /**
     * Active theme: preset values with the owner's customisations (or a staff preview).
     *
     * @return array<string,string>
     */
    public static function current(): array
    {
        if (self::$current !== null) {
            return self::$current;
        }
        $key = self::validKey((string) setting('theme_preset', 'classic')) ?? 'classic';
        $custom = true;
        $preview = (string) (\App\Core\Request::current()?->query('theme_preview') ?? '');
        if ($preview !== '' && self::validKey($preview) !== null && function_exists('auth_user') && auth_user() !== null && can('pages.manage')) {
            $key = $preview;
            self::$previewing = $preview;
            $custom = false; // the preview shows the preset as designed
        }
        $t = self::PRESETS[$key] + ['key' => $key];
        if ($custom) {
            foreach (self::CUSTOM as $k) {
                $v = trim((string) setting('theme_' . $k, ''));
                if ($v !== '' && self::validValue($k, $v)) {
                    $t[$k] = in_array($k, ['accent', 'primary', 'bg'], true) ? strtolower($v) : $v;
                }
            }
        }
        return self::$current = $t;
    }

    public static function forget(): void
    {
        self::$current = null;
        self::$previewing = null;
    }

    /** v3.0: preset being previewed by a staff member on this request, or null. */
    public static function previewing(): ?string
    {
        self::current();
        return self::$previewing;
    }

    public static function validKey(string $key): ?string
    {
        return isset(self::PRESETS[$key]) ? $key : null;
    }

    public static function validValue(string $field, string $v): bool
    {
        return match ($field) {
            'accent', 'primary', 'bg' => (bool) preg_match('/^#[0-9a-fA-F]{6}$/', $v),
            'fonts' => isset(self::FONTS[$v]),
            'font_ar' => isset(self::FONTS_AR[$v]),
            'buttons' => isset(self::BUTTONS[$v]),
            'cards' => isset(self::CARDS[$v]),
            'nav', 'footer' => in_array($v, ['dark', 'light'], true),
            'header', 'card', 'product', 'details', 'footer_layout', 'spacing', 'buybox', 'photo', 'hover', 'motion', 'texture', 'titles',
            'menu', 'sections', 'home', 'hero', 'hero_tone', 'width' => in_array($v, self::LAYOUT[$field], true),
            default => false,
        };
    }

    /** body classes of the storefront */
    public static function bodyClass(): string
    {
        $t = self::current();
        return 'theme-' . $t['key'] . ' nav-' . $t['nav'] . ' footer-' . $t['footer'] . ' btn-' . $t['buttons'] . ' cards-' . $t['cards']
            . ' hdr-' . $t['header'] . ($t['header'] === 'business' ? ' hdr-boutique' : '') . ' card-' . $t['card'] . ' pdp-' . $t['product'] . ' ftr-' . $t['footer_layout'] . ' space-' . $t['spacing'] . ' buybox-' . $t['buybox']
            . ' photo-' . ($t['photo'] ?? 'square') . ' hover-' . ($t['hover'] ?? 'swap') . ' motion-' . ($t['motion'] ?? 'on')
            . ' tex-' . ($t['texture'] ?? 'none') . ' ttl-' . ($t['titles'] ?? 'plain')
            . ' menu-' . ($t['menu'] ?? 'plain') . ' sec-' . ($t['sections'] ?? 'flat') . ' home-' . ThemeHomes::currentDesign() . ' width-' . ($t['width'] ?? 'normal');
    }

    public static function fontsUrl(?array $t = null): string
    {
        $t ??= self::current();
        $pair = self::FONTS[$t['fonts']] ?? self::FONTS['cormorant_inter'];
        $families = array_unique([$pair[0], $pair[2], self::FONTS_AR[$t['font_ar']] ?? 'Tajawal']);
        return 'https://fonts.googleapis.com/css2?' . implode('&', array_map(fn ($f) => 'family=' . self::FAMILY_SPEC[$f], $families)) . '&display=swap';
    }

    /** CSS variables of the theme (inserted in the page head). */
    public static function css(?array $t = null): string
    {
        $t ??= self::current();
        [$display, $displayFallback, $body, $bodyFallback, $weight] = self::FONTS[$t['fonts']] ?? self::FONTS['cormorant_inter'];
        $ar = self::FONTS_AR[$t['font_ar']] ?? 'Tajawal';
        $accent = $t['accent'];
        $primary = $t['primary'];
        $bg = $t['bg'];
        $darkNav = $t['nav'] === 'dark';
        $darkFooter = $t['footer'] === 'dark';
        [$card, $cardLg] = self::CARDS[$t['cards']] ?? self::CARDS['sharp'];
        $vars = [
            '--bwa-black' => $primary,
            '--bwa-black-soft' => self::mix($primary, '#ffffff', .1),
            '--bwa-gold' => $accent,
            '--bwa-gold-dark' => self::mix($accent, '#000000', .18),
            '--bwa-gold-light' => self::mix($accent, '#ffffff', .62),
            '--bwa-gold-tint' => self::mix($accent, '#ffffff', .88),
            '--bwa-bg' => $bg,
            '--bwa-text' => $t['text'],
            '--bwa-muted' => $t['muted'],
            '--bwa-line' => $t['line'],
            '--bwa-on-accent' => self::onAccent($accent, $primary),
            '--bwa-accent-rgb' => implode(', ', self::rgb($accent)),
            '--bs-primary-rgb' => implode(', ', self::rgb($primary)),
            '--bs-link-color-rgb' => implode(', ', self::rgb($primary)),
            '--bs-link-hover-color-rgb' => implode(', ', self::rgb(self::mix($accent, '#000000', .18))),
            '--bs-focus-ring-color' => 'rgba(' . implode(', ', self::rgb($accent)) . ', .35)',
            '--bwa-radius' => $card,
            '--bwa-radius-lg' => $cardLg,
            '--bwa-card-radius' => $cardLg,
            '--bwa-btn-radius' => self::BUTTONS[$t['buttons']] ?? '2px',
            '--bwa-btn-transform' => $t['caps'] === '1' ? 'uppercase' : 'none',
            '--bwa-btn-spacing' => $t['caps'] === '1' ? '.08em' : '.01em',
            '--bwa-heading-weight' => (string) $weight,
            '--bwa-topbar-bg' => $primary,
            '--bwa-nav-bg' => $darkNav ? $primary : '#ffffff',
            '--bwa-nav-text' => $darkNav ? '#ffffff' : $t['text'],
            '--bwa-nav-border' => $darkNav ? 'transparent' : $t['line'],
            '--bwa-footer-bg' => $darkFooter ? $primary : self::mix($accent, $bg, .93),
            '--bwa-footer-text' => $darkFooter ? 'rgba(255, 255, 255, .72)' : $t['muted'],
            '--bwa-footer-head' => $darkFooter ? '#ffffff' : $t['text'],
            '--bwa-footer-line' => $darkFooter ? 'rgba(255, 255, 255, .08)' : $t['line'],
            '--bwa-font-display' => '"' . $display . '", ' . $displayFallback,
            '--bwa-font-body' => '"' . $body . '", system-ui, -apple-system, "Segoe UI", Roboto, ' . $bodyFallback,
        ];
        $out = ':root{';
        foreach ($vars as $k => $v) {
            $out .= $k . ':' . $v . ';';
        }
        $out .= '}html[dir="rtl"]{--bwa-font-display:"' . $ar . '", "Segoe UI", sans-serif;--bwa-font-body:"' . $ar . '", "Segoe UI", sans-serif;}';
        return $out;
    }

    // ------------------------------------------------------------------ colour helpers

    /** @return array{0:int,1:int,2:int} */
    public static function rgb(string $hex): array
    {
        $hex = ltrim($hex, '#');
        return [(int) hexdec(substr($hex, 0, 2)), (int) hexdec(substr($hex, 2, 2)), (int) hexdec(substr($hex, 4, 2))];
    }

    /** Mix $a towards $b ($ratio 0 → a, 1 → b). */
    public static function mix(string $a, string $b, float $ratio): string
    {
        $x = self::rgb($a);
        $y = self::rgb($b);
        $out = '#';
        for ($i = 0; $i < 3; $i++) {
            $out .= str_pad(dechex((int) round($x[$i] + ($y[$i] - $x[$i]) * $ratio)), 2, '0', STR_PAD_LEFT);
        }
        return $out;
    }

    /** Relative luminance (0 black … 1 white). */
    public static function luminance(string $hex): float
    {
        $c = array_map(function (int $v): float {
            $s = $v / 255;
            return $s <= 0.03928 ? $s / 12.92 : (($s + 0.055) / 1.055) ** 2.4;
        }, self::rgb($hex));
        return 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2];
    }

    /** Text colour on the accent colour: the dark colour or white, whichever reads better. */
    public static function onAccent(string $accent, string $primary): string
    {
        return self::contrast($primary, $accent) >= self::contrast('#ffffff', $accent) ? $primary : '#ffffff';
    }

    /** WCAG contrast ratio between two colours. */
    public static function contrast(string $a, string $b): float
    {
        $l1 = self::luminance($a);
        $l2 = self::luminance($b);
        return (max($l1, $l2) + 0.05) / (min($l1, $l2) + 0.05);
    }
}
