<?php

declare(strict_types=1);

namespace App\Services\PageBuilder;

/**
 * Catalogue of page-builder blocks: what each block contains (fields), where it may be used (home page,
 * product template, landing page) and its defaults. The same definitions drive the editor form (sent to the
 * browser), the server-side sanitizer (Layout::sanitize) and the storefront views (resources/views/blocks/*).
 *
 * Field types: text, textarea, rich (bold / italic / links / lists, never raw HTML), url, image, select, range,
 * color, toggle, datetime, icon, products (ids), category, items (repeater). "t" = translatable (FR / AR).
 */
final class Blocks
{
    public const CONTEXTS = ['home', 'product', 'landing'];

    /** Bootstrap icons offered in icon pickers. */
    public const ICONS = [
        'gem', 'brush', 'truck', 'cash-coin', 'shield-check', 'award', 'star', 'heart', 'gift', 'camera', 'image', 'palette',
        'printer', 'lightning-charge', 'scissors', 'box-seam', 'clock', 'calendar-heart', 'chat-dots', 'whatsapp', 'telephone',
        'envelope', 'geo-alt', 'house-heart', 'people', 'person-check', 'emoji-smile', 'hand-thumbs-up', 'patch-check',
        'credit-card', 'tag', 'percent', 'rocket-takeoff', 'tree', 'flower1', 'moon-stars', 'cup-hot', 'building', 'briefcase',
        'magic', 'stars', 'arrow-repeat', 'recycle', 'check2-circle', 'bag-heart', 'lightning-charge', 'hourglass-split', 'trophy',
        'shield-lock', 'chat-heart', 'brightness-high', 'globe2', 'instagram', 'facebook',
        // v4.0 business
        'file-earmark-text', 'bounding-box-circles', 'receipt', 'person-badge', 'easel', 'grid', 'upload',
    ];

    /** @var array<string,array<string,mixed>>|null */
    private static ?array $defs = null;

    /** @return array<string,array<string,mixed>> */
    public static function all(): array
    {
        if (self::$defs !== null) {
            return self::$defs;
        }
        $T = fn (string $fr, string $ar = '') => ['fr' => $fr, 'ar' => $ar];
        $f = fn (string $key, string $type, array $o = []) => ['key' => $key, 'type' => $type] + $o;
        $any = ['home', 'product', 'landing'];
        $pages = ['home', 'landing'];
        $source = ['best_seller', 'new', 'promo', 'category', 'family', 'recipient', 'occasion', 'manual'];

        $defs = [
            // ---------------- layout & text
            'hero' => ['group' => 'layout', 'icon' => 'bi-window-fullscreen', 'ctx' => $any, 'fields' => [
                $f('layout', 'select', ['options' => ['background', 'split'], 'default' => 'background']),
                $f('eyebrow', 'text', ['t' => true, 'max' => 80, 'default' => $T('Atelier ' . brand(), 'ورشة ' . brand())]),
                $f('title', 'text', ['t' => true, 'max' => 160, 'default' => $T('Votre titre accrocheur', 'عنوانك الجذاب')]),
                $f('subtitle', 'textarea', ['t' => true, 'max' => 400, 'default' => $T('Une phrase qui donne envie de découvrir la suite.', 'جملة تشجع على اكتشاف المزيد.')]),
                $f('button', 'text', ['t' => true, 'max' => 60, 'default' => $T('Découvrir', 'اكتشف')]),
                $f('url', 'url', ['default' => '/shop']),
                $f('button2', 'text', ['t' => true, 'max' => 60]),
                $f('url2', 'url'),
                $f('image', 'image'),
                $f('mobile_image', 'image'),
                $f('height', 'select', ['options' => ['s', 'm', 'l', 'screen'], 'default' => 'm']),
                $f('overlay', 'range', ['min' => 0, 'max' => 90, 'step' => 5, 'default' => 45]),
                $f('heading', 'select', ['options' => ['h1', 'h2'], 'default' => 'h2']),
            ], 'style' => ['bg' => 'dark', 'text' => 'light', 'width' => 'full', 'pt' => '0', 'pb' => '0']],
            'heading' => ['group' => 'layout', 'icon' => 'bi-type-h1', 'ctx' => $any, 'fields' => [
                $f('eyebrow', 'text', ['t' => true, 'max' => 80]),
                $f('title', 'text', ['t' => true, 'max' => 200, 'default' => $T('Titre de section', 'عنوان القسم')]),
                $f('subtitle', 'textarea', ['t' => true, 'max' => 500]),
                $f('tag', 'select', ['options' => ['h1', 'h2', 'h3'], 'default' => 'h2']),
                $f('size', 'select', ['options' => ['s', 'm', 'l', 'xl'], 'default' => 'm']),
                $f('rule', 'toggle', ['default' => true]),
            ], 'style' => ['align' => 'center', 'pb' => 's']],
            'text' => ['group' => 'layout', 'icon' => 'bi-text-paragraph', 'ctx' => $any, 'fields' => [
                $f('title', 'text', ['t' => true, 'max' => 200]),
                $f('body', 'rich', ['t' => true, 'max' => 8000, 'default' => $T("Écrivez votre texte ici. **Gras**, *italique*, [lien](/shop) et listes :\n- premier point\n- second point", "اكتب نصك هنا.")]),
                $f('columns', 'select', ['options' => ['1', '2'], 'default' => '1']),
            ], 'style' => ['width' => 'narrow']],
            'image_text' => ['group' => 'layout', 'icon' => 'bi-layout-split', 'ctx' => $any, 'fields' => [
                $f('image', 'image'),
                $f('image_side', 'select', ['options' => ['start', 'end'], 'default' => 'start']),
                $f('eyebrow', 'text', ['t' => true, 'max' => 80]),
                $f('title', 'text', ['t' => true, 'max' => 200, 'default' => $T('Un savoir-faire artisanal', 'حرفية يدوية')]),
                $f('body', 'rich', ['t' => true, 'max' => 4000, 'default' => $T('Présentez votre atelier, un produit ou un service.', 'قدّم ورشتك أو منتجاً أو خدمة.')]),
                $f('checklist', 'textarea', ['t' => true, 'max' => 1000, 'help' => 'one_per_line']),
                $f('button', 'text', ['t' => true, 'max' => 60]),
                $f('url', 'url'),
                $f('ratio', 'select', ['options' => ['auto', '1x1', '4x3', '3x4', '16x9'], 'default' => '4x3']),
            ]],
            'image' => ['group' => 'media', 'icon' => 'bi-image', 'ctx' => $any, 'fields' => [
                $f('image', 'image'),
                $f('alt', 'text', ['t' => true, 'max' => 160]),
                $f('caption', 'text', ['t' => true, 'max' => 200]),
                $f('url', 'url'),
                $f('ratio', 'select', ['options' => ['auto', '1x1', '4x3', '16x9', '21x9'], 'default' => 'auto']),
                $f('rounded', 'toggle', ['default' => false]),
            ]],
            'gallery' => ['group' => 'media', 'icon' => 'bi-grid-3x3-gap', 'ctx' => $any, 'fields' => [
                $f('title', 'text', ['t' => true, 'max' => 200]),
                $f('columns', 'select', ['options' => ['2', '3', '4', '5'], 'default' => '4']),
                $f('ratio', 'select', ['options' => ['1x1', '4x3', '3x4', 'auto'], 'default' => '1x1']),
                $f('items', 'items', ['max' => 24, 'fields' => [
                    $f('image', 'image'),
                    $f('caption', 'text', ['t' => true, 'max' => 160]),
                    $f('url', 'url'),
                ]]),
            ]],
            'video' => ['group' => 'media', 'icon' => 'bi-play-btn', 'ctx' => $any, 'fields' => [
                $f('title', 'text', ['t' => true, 'max' => 200]),
                $f('video_url', 'url', ['help' => 'video']),
                $f('poster', 'image'),
                $f('ratio', 'select', ['options' => ['16x9', '4x3', '9x16', '1x1'], 'default' => '16x9']),
            ], 'style' => ['width' => 'narrow']],
            'button' => ['group' => 'layout', 'icon' => 'bi-hand-index', 'ctx' => $any, 'fields' => [
                $f('label', 'text', ['t' => true, 'max' => 60, 'default' => $T('Commander', 'اطلب الآن')]),
                $f('url', 'url', ['default' => '/shop']),
                $f('variant', 'select', ['options' => ['gold', 'dark', 'outline', 'whatsapp'], 'default' => 'gold']),
                $f('size', 'select', ['options' => ['s', 'm', 'l'], 'default' => 'l']),
                $f('label2', 'text', ['t' => true, 'max' => 60]),
                $f('url2', 'url'),
            ], 'style' => ['align' => 'center', 'pt' => 's', 'pb' => 's']],
            'spacer' => ['group' => 'layout', 'icon' => 'bi-arrows-vertical', 'ctx' => $any, 'fields' => [
                $f('height', 'range', ['min' => 8, 'max' => 240, 'step' => 8, 'default' => 48]),
                $f('divider', 'toggle', ['default' => false]),
            ], 'style' => ['pt' => '0', 'pb' => '0']],

            // ---------------- marketing
            'cta' => ['group' => 'marketing', 'icon' => 'bi-megaphone', 'ctx' => $any, 'fields' => [
                $f('eyebrow', 'text', ['t' => true, 'max' => 80]),
                $f('title', 'text', ['t' => true, 'max' => 200, 'default' => $T('−10 % sur votre première commande', '−10٪ على طلبك الأول')]),
                $f('text', 'textarea', ['t' => true, 'max' => 500]),
                $f('button', 'text', ['t' => true, 'max' => 60, 'default' => $T('J’en profite', 'استفد الآن')]),
                $f('url', 'url', ['default' => '/offers']),
                $f('image', 'image'),
                $f('code', 'text', ['max' => 40]),
                // v3.9: short points shown under the text, one per line (e.g. "Ajoutez vos photos")
                $f('points', 'textarea', ['t' => true, 'max' => 300]),
            ], 'style' => ['bg' => 'gold']],
            'countdown' => ['group' => 'marketing', 'icon' => 'bi-hourglass-split', 'ctx' => $any, 'fields' => [
                $f('title', 'text', ['t' => true, 'max' => 200, 'default' => $T('Offre limitée', 'عرض محدود')]),
                $f('text', 'textarea', ['t' => true, 'max' => 400]),
                $f('ends_at', 'datetime'),
                $f('button', 'text', ['t' => true, 'max' => 60]),
                $f('url', 'url'),
            ], 'style' => ['bg' => 'dark', 'text' => 'light', 'align' => 'center']],
            'features' => ['group' => 'marketing', 'icon' => 'bi-grid-1x2', 'ctx' => $any, 'fields' => [
                $f('title', 'text', ['t' => true, 'max' => 200, 'help' => 'brand_token']),
                $f('columns', 'select', ['options' => ['2', '3', '4'], 'default' => '4']),
                $f('look', 'select', ['options' => ['icons', 'cards', 'numbers'], 'default' => 'icons']),
                $f('items', 'items', ['max' => 12, 'fields' => [
                    $f('icon', 'icon', ['default' => 'gem']),
                    $f('title', 'text', ['t' => true, 'max' => 120]),
                    $f('text', 'textarea', ['t' => true, 'max' => 400]),
                    $f('url', 'url'),
                ], 'default' => [
                    ['icon' => 'gem', 'title' => $T('Qualité premium', 'جودة عالية'), 'text' => $T('Matériaux sélectionnés et finitions soignées.', 'مواد مختارة وتشطيب متقن.')],
                    ['icon' => 'truck', 'title' => $T('Livraison partout au Maroc', 'توصيل لكل المغرب'), 'text' => $T('', '')],
                    ['icon' => 'cash-coin', 'title' => $T('Paiement à la livraison', 'الدفع عند الاستلام'), 'text' => $T('', '')],
                    ['icon' => 'brush', 'title' => $T('Fait main dans notre atelier', 'صنع يدوي في ورشتنا'), 'text' => $T('', '')],
                ]]),
            ], 'style' => ['align' => 'center']],
            'stats' => ['group' => 'marketing', 'icon' => 'bi-123', 'ctx' => $any, 'fields' => [
                $f('title', 'text', ['t' => true, 'max' => 200]),
                $f('items', 'items', ['max' => 6, 'fields' => [
                    $f('value', 'text', ['max' => 20]),
                    $f('label', 'text', ['t' => true, 'max' => 100]),
                ]]),
            ], 'style' => ['align' => 'center', 'bg' => 'cream']],
            'logos' => ['group' => 'marketing', 'icon' => 'bi-buildings', 'ctx' => $any, 'fields' => [
                $f('title', 'text', ['t' => true, 'max' => 200]),
                $f('grayscale', 'toggle', ['default' => true]),
                $f('items', 'items', ['max' => 18, 'fields' => [
                    $f('image', 'image'),
                    $f('name', 'text', ['max' => 100]),
                    $f('url', 'url'),
                ]]),
            ], 'style' => ['align' => 'center']],
            'accordion' => ['group' => 'marketing', 'icon' => 'bi-list-nested', 'ctx' => $any, 'fields' => [
                $f('title', 'text', ['t' => true, 'max' => 200]),
                $f('source', 'select', ['options' => ['custom', 'site_faq'], 'default' => 'custom']),
                $f('count', 'range', ['min' => 1, 'max' => 20, 'step' => 1, 'default' => 6]),
                $f('items', 'items', ['max' => 30, 'fields' => [
                    $f('question', 'text', ['t' => true, 'max' => 240]),
                    $f('answer', 'rich', ['t' => true, 'max' => 3000]),
                ]]),
            ], 'style' => ['width' => 'narrow']],
            'newsletter' => ['group' => 'marketing', 'icon' => 'bi-envelope-heart', 'ctx' => $any, 'fields' => [
                $f('title', 'text', ['t' => true, 'max' => 200]),
                $f('text', 'textarea', ['t' => true, 'max' => 400]),
            ], 'style' => ['bg' => 'dark', 'text' => 'light']],

            // ---------------- catalogue (live data, never invented)
            'products' => ['group' => 'shop', 'icon' => 'bi-bag', 'ctx' => $any, 'fields' => [
                $f('title', 'text', ['t' => true, 'max' => 200, 'default' => $T('Nos coups de cœur', 'اختياراتنا')]),
                $f('subtitle', 'text', ['t' => true, 'max' => 300]),
                $f('source', 'select', ['options' => $source, 'default' => 'best_seller']),
                $f('category_id', 'category'),
                $f('family', 'select', ['options' => ['wall', 'gift', 'laser'], 'default' => 'gift']),
                $f('tag_slug', 'text', ['max' => 80, 'help' => 'tag_slug']),
                $f('product_ids', 'products', ['max' => 24]),
                $f('count', 'range', ['min' => 1, 'max' => 24, 'step' => 1, 'default' => 8]),
                $f('columns', 'select', ['options' => ['2', '3', '4', '5'], 'default' => '4']),
                $f('display', 'select', ['options' => ['grid', 'slider'], 'default' => 'grid']),
                $f('link', 'toggle', ['default' => true]),
            ]],
            'categories' => ['group' => 'shop', 'icon' => 'bi-tags', 'ctx' => $any, 'fields' => [
                $f('title', 'text', ['t' => true, 'max' => 200, 'default' => $T('Nos univers', 'عوالمنا')]),
                $f('subtitle', 'text', ['t' => true, 'max' => 300]), // v3.7
                $f('family', 'select', ['options' => ['all', 'wall', 'gift', 'laser'], 'default' => 'all']),
                $f('look', 'select', ['options' => ['tiles', 'circles'], 'default' => 'circles']),
                $f('count', 'range', ['min' => 2, 'max' => 24, 'step' => 1, 'default' => 8]),
                $f('see_all', 'toggle', ['default' => false]), // v3.6 "Voir toutes les catégories" beside the title
            ], 'style' => ['align' => 'center']],
            'reviews' => ['group' => 'shop', 'icon' => 'bi-chat-quote', 'ctx' => $any, 'fields' => [
                $f('title', 'text', ['t' => true, 'max' => 200, 'default' => $T('Ils nous ont fait confiance', 'وثقوا بنا')]),
                $f('count', 'range', ['min' => 1, 'max' => 12, 'step' => 1, 'default' => 3]),
                $f('summary', 'toggle', ['default' => true]),
            ]],
            'recipients' => ['group' => 'shop', 'icon' => 'bi-people', 'ctx' => $any, 'fields' => [
                $f('title', 'text', ['t' => true, 'max' => 200, 'default' => $T('Trouvez le cadeau idéal', 'اعثر على الهدية المثالية')]),
                $f('show', 'select', ['options' => ['both', 'recipients', 'occasions'], 'default' => 'both']),
                // v3.6 "band": dark band with a product photo, the title, a text and the occasions as round icons
                $f('look', 'select', ['options' => ['cards', 'band'], 'default' => 'cards']),
                $f('text', 'textarea', ['t' => true, 'max' => 300]),
            ], 'style' => ['align' => 'center']],
        ];

        // ---------------- v1.5 blocks
        $defs += [
            'tabs' => ['group' => 'layout', 'icon' => 'bi-segmented-nav', 'ctx' => $any, 'fields' => [
                $f('title', 'text', ['t' => true, 'max' => 200]),
                $f('look', 'select', ['options' => ['underline', 'pills'], 'default' => 'pills']),
                $f('items', 'items', ['max' => 8, 'fields' => [
                    $f('title', 'text', ['t' => true, 'max' => 80]),
                    $f('body', 'rich', ['t' => true, 'max' => 4000]),
                ], 'default' => [
                    ['title' => $T('Matériaux', 'المواد'), 'body' => $T('Décrivez vos matériaux et finitions.', 'صف موادك وتشطيباتك.')],
                    ['title' => $T('Livraison', 'التوصيل'), 'body' => $T('Délais et zones de livraison.', 'مدة ومناطق التوصيل.')],
                ]]),
            ], 'style' => ['width' => 'narrow']],
            'columns' => ['group' => 'layout', 'icon' => 'bi-layout-three-columns', 'ctx' => $any, 'fields' => [
                $f('title', 'text', ['t' => true, 'max' => 200]),
                $f('columns', 'select', ['options' => ['2', '3', '4'], 'default' => '3']),
                $f('items', 'items', ['max' => 8, 'fields' => [
                    $f('image', 'image'),
                    $f('title', 'text', ['t' => true, 'max' => 120]),
                    $f('text', 'rich', ['t' => true, 'max' => 2000]),
                    $f('button', 'text', ['t' => true, 'max' => 60]),
                    $f('url', 'url'),
                ], 'default' => [
                    ['title' => $T('Colonne 1', 'العمود 1'), 'text' => $T('Votre texte.', 'نصك.')],
                    ['title' => $T('Colonne 2', 'العمود 2'), 'text' => $T('Votre texte.', 'نصك.')],
                    ['title' => $T('Colonne 3', 'العمود 3'), 'text' => $T('Votre texte.', 'نصك.')],
                ]]),
            ]],
            'icon_list' => ['group' => 'layout', 'icon' => 'bi-list-check', 'ctx' => $any, 'fields' => [
                $f('title', 'text', ['t' => true, 'max' => 200]),
                $f('direction', 'select', ['options' => ['vertical', 'horizontal'], 'default' => 'vertical']),
                $f('items', 'items', ['max' => 16, 'fields' => [
                    $f('icon', 'icon', ['default' => 'check2-circle']),
                    $f('text', 'text', ['t' => true, 'max' => 160]),
                    $f('url', 'url'),
                ], 'default' => [
                    ['icon' => 'check2-circle', 'text' => $T('Fabriqué dans notre atelier', 'مصنوع في ورشتنا')],
                    ['icon' => 'check2-circle', 'text' => $T('Maquette avant production', 'نموذج قبل الإنتاج')],
                    ['icon' => 'check2-circle', 'text' => $T('Paiement à la livraison', 'الدفع عند الاستلام')],
                ]]),
            ]],
            'quote' => ['group' => 'layout', 'icon' => 'bi-quote', 'ctx' => $any, 'fields' => [
                $f('text', 'textarea', ['t' => true, 'max' => 600, 'default' => $T('Chaque pièce raconte une histoire : la vôtre.', 'كل قطعة تحكي قصة: قصتك.')]),
                $f('author', 'text', ['max' => 80]),
                $f('role', 'text', ['t' => true, 'max' => 120]),
                $f('image', 'image'),
            ], 'style' => ['align' => 'center', 'width' => 'narrow']],
            'notice' => ['group' => 'marketing', 'icon' => 'bi-info-circle', 'ctx' => $any, 'fields' => [
                $f('look', 'select', ['options' => ['info', 'success', 'warning', 'offer'], 'default' => 'info']),
                $f('icon', 'icon', ['default' => 'truck']),
                $f('text', 'rich', ['t' => true, 'max' => 600, 'default' => $T('**Livraison offerte** dès 500 DH d’achat.', '**توصيل مجاني** ابتداءً من 500 درهم.')]),
            ], 'style' => ['pt' => 's', 'pb' => 's']],
            'marquee' => ['group' => 'marketing', 'icon' => 'bi-arrow-left-right', 'ctx' => $any, 'fields' => [
                $f('speed', 'select', ['options' => ['slow', 'normal', 'fast'], 'default' => 'normal']),
                $f('items', 'items', ['max' => 10, 'fields' => [
                    $f('icon', 'icon', ['default' => 'stars']),
                    $f('text', 'text', ['t' => true, 'max' => 100]),
                ], 'default' => [
                    ['icon' => 'truck', 'text' => $T('Livraison partout au Maroc', 'توصيل لكل المغرب')],
                    ['icon' => 'cash-coin', 'text' => $T('Paiement à la livraison', 'الدفع عند الاستلام')],
                    ['icon' => 'gift', 'text' => $T('Cadeaux personnalisés', 'هدايا مخصصة')],
                ]]),
            ], 'style' => ['bg' => 'dark', 'text' => 'light', 'width' => 'full', 'pt' => 's', 'pb' => 's']],
            'promo_tiles' => ['group' => 'marketing', 'icon' => 'bi-grid-1x2-fill', 'ctx' => $any, 'fields' => [
                $f('columns', 'select', ['options' => ['2', '3', '4'], 'default' => '3']),
                $f('height', 'select', ['options' => ['s', 'm', 'l'], 'default' => 'm']),
                $f('items', 'items', ['max' => 8, 'fields' => [
                    $f('image', 'image'),
                    $f('eyebrow', 'text', ['t' => true, 'max' => 60]),
                    $f('title', 'text', ['t' => true, 'max' => 120]),
                    $f('button', 'text', ['t' => true, 'max' => 60]),
                    $f('url', 'url'),
                ], 'default' => [
                    ['title' => $T('Tableaux', 'لوحات'), 'button' => $T('Découvrir', 'اكتشف'), 'url' => '/wall-art'],
                    ['title' => $T('Cadeaux personnalisés', 'هدايا مخصصة'), 'button' => $T('Découvrir', 'اكتشف'), 'url' => '/personalized-gifts'],
                    ['title' => $T('Gravure laser', 'نقش بالليزر'), 'button' => $T('Découvrir', 'اكتشف'), 'url' => '/laser-engraving'],
                ]]),
            ]],
            'pricing' => ['group' => 'marketing', 'icon' => 'bi-tags-fill', 'ctx' => $any, 'fields' => [
                $f('title', 'text', ['t' => true, 'max' => 200]),
                $f('items', 'items', ['max' => 4, 'fields' => [
                    $f('name', 'text', ['t' => true, 'max' => 80]),
                    $f('price', 'text', ['max' => 30]),
                    $f('period', 'text', ['t' => true, 'max' => 40]),
                    $f('features', 'textarea', ['t' => true, 'max' => 1200, 'help' => 'one_per_line']),
                    $f('button', 'text', ['t' => true, 'max' => 60]),
                    $f('url', 'url'),
                    $f('featured', 'toggle', ['default' => false]),
                ]]),
            ], 'style' => ['align' => 'center']],
            'timeline' => ['group' => 'marketing', 'icon' => 'bi-signpost-split', 'ctx' => $any, 'fields' => [
                $f('title', 'text', ['t' => true, 'max' => 200]),
                $f('items', 'items', ['max' => 12, 'fields' => [
                    $f('label', 'text', ['t' => true, 'max' => 40]),
                    $f('title', 'text', ['t' => true, 'max' => 120]),
                    $f('text', 'textarea', ['t' => true, 'max' => 500]),
                ], 'default' => [
                    ['label' => $T('1', '1'), 'title' => $T('Vous choisissez', 'تختار'), 'text' => $T('Produit, taille et personnalisation.', 'المنتج والمقاس والتخصيص.')],
                    ['label' => $T('2', '2'), 'title' => $T('Nous préparons', 'نحضّر'), 'text' => $T('Maquette puis fabrication dans notre atelier.', 'نموذج ثم تصنيع في ورشتنا.')],
                    ['label' => $T('3', '3'), 'title' => $T('Vous recevez', 'تستلم'), 'text' => $T('Livraison partout au Maroc.', 'توصيل لكل المغرب.')],
                ]]),
            ], 'style' => ['width' => 'narrow']],
            'contact_form' => ['group' => 'marketing', 'icon' => 'bi-envelope-paper', 'ctx' => $any, 'fields' => [
                $f('title', 'text', ['t' => true, 'max' => 200, 'default' => $T('Une question, un devis ?', 'سؤال أو عرض سعر؟')]),
                $f('text', 'textarea', ['t' => true, 'max' => 500]),
                $f('subject', 'select', ['options' => ['order', 'custom', 'quote', 'b2b', 'other'], 'default' => 'quote']),
            ], 'style' => ['width' => 'narrow']],
            'whatsapp' => ['group' => 'marketing', 'icon' => 'bi-whatsapp', 'ctx' => $any, 'fields' => [
                $f('title', 'text', ['t' => true, 'max' => 200, 'default' => $T('Commandez sur WhatsApp', 'اطلب عبر واتساب')]),
                $f('text', 'textarea', ['t' => true, 'max' => 400, 'default' => $T('Envoyez-nous votre photo ou votre idée, nous vous répondons rapidement.', 'أرسل لنا صورتك أو فكرتك وسنرد عليك بسرعة.')]),
                $f('message', 'text', ['t' => true, 'max' => 300]),
                $f('button', 'text', ['t' => true, 'max' => 60, 'default' => $T('Écrire sur WhatsApp', 'راسلنا على واتساب')]),
            ], 'style' => ['bg' => 'cream', 'align' => 'center']],
            'social' => ['group' => 'marketing', 'icon' => 'bi-instagram', 'ctx' => $any, 'fields' => [
                $f('title', 'text', ['t' => true, 'max' => 200, 'default' => $T('Suivez l’atelier', 'تابع الورشة')]),
                $f('look', 'select', ['options' => ['icons', 'buttons'], 'default' => 'buttons']),
            ], 'style' => ['align' => 'center']],
            'before_after' => ['group' => 'media', 'icon' => 'bi-symmetry-vertical', 'ctx' => $any, 'fields' => [
                $f('title', 'text', ['t' => true, 'max' => 200]),
                $f('before', 'image'),
                $f('after', 'image'),
                $f('before_label', 'text', ['t' => true, 'max' => 40, 'default' => $T('Avant', 'قبل')]),
                $f('after_label', 'text', ['t' => true, 'max' => 40, 'default' => $T('Après', 'بعد')]),
                $f('start', 'range', ['min' => 5, 'max' => 95, 'step' => 5, 'default' => 50]),
            ], 'style' => ['width' => 'narrow']],
            'map' => ['group' => 'media', 'icon' => 'bi-geo-alt', 'ctx' => $any, 'fields' => [
                $f('title', 'text', ['t' => true, 'max' => 200]),
                $f('address', 'text', ['max' => 200, 'help' => 'address']),
                $f('height', 'range', ['min' => 240, 'max' => 600, 'step' => 20, 'default' => 380]),
            ]],
            'spotlight' => ['group' => 'shop', 'icon' => 'bi-star', 'ctx' => $any, 'fields' => [
                $f('product_ids', 'products', ['max' => 1]),
                $f('eyebrow', 'text', ['t' => true, 'max' => 80, 'default' => $T('Coup de cœur', 'المفضّل')]),
                $f('text', 'rich', ['t' => true, 'max' => 1500]),
                $f('button', 'text', ['t' => true, 'max' => 60]),
                $f('image_side', 'select', ['options' => ['start', 'end'], 'default' => 'start']),
            ]],
            'recent' => ['group' => 'shop', 'icon' => 'bi-clock-history', 'ctx' => $any, 'fields' => [
                $f('title', 'text', ['t' => true, 'max' => 200, 'default' => $T('Vus récemment', 'شاهدتها مؤخراً')]),
                $f('count', 'range', ['min' => 2, 'max' => 12, 'step' => 1, 'default' => 4]),
            ]],
        ];

        // ---------------- v1.6 blocks
        $defs += [
            'slider' => ['group' => 'layout', 'icon' => 'bi-collection-play', 'ctx' => $any, 'fields' => [
                $f('height', 'select', ['options' => ['s', 'm', 'l', 'screen'], 'default' => 'l']),
                $f('overlay', 'range', ['min' => 0, 'max' => 90, 'step' => 5, 'default' => 35]),
                $f('autoplay', 'toggle', ['default' => true]),
                $f('interval', 'range', ['min' => 3, 'max' => 12, 'step' => 1, 'default' => 6]),
                $f('items', 'items', ['max' => 6, 'fields' => [
                    $f('image', 'image'),
                    $f('mobile_image', 'image'),
                    $f('eyebrow', 'text', ['t' => true, 'max' => 80]),
                    $f('title', 'text', ['t' => true, 'max' => 160]),
                    $f('text', 'textarea', ['t' => true, 'max' => 300]),
                    $f('button', 'text', ['t' => true, 'max' => 60]),
                    $f('url', 'url'),
                ], 'default' => [
                    ['eyebrow' => $T('Nouveau', 'جديد'), 'title' => $T('Tableaux d’atelier', 'لوحات الورشة'), 'button' => $T('Découvrir', 'اكتشف'), 'url' => '/wall-art'],
                    ['eyebrow' => $T('Cadeaux', 'هدايا'), 'title' => $T('Personnalisez votre cadeau', 'خصّص هديتك'), 'button' => $T('Personnaliser', 'خصّص'), 'url' => '/personalized-gifts'],
                ]]),
            ], 'style' => ['width' => 'full', 'pt' => '0', 'pb' => '0', 'text' => 'light']],
            'hotspots' => ['group' => 'shop', 'icon' => 'bi-bullseye', 'ctx' => $any, 'fields' => [
                $f('title', 'text', ['t' => true, 'max' => 200, 'default' => $T('Shoppez l’ambiance', 'تسوّق الأجواء')]),
                $f('image', 'image'),
                $f('items', 'items', ['max' => 8, 'fields' => [
                    $f('x', 'range', ['min' => 0, 'max' => 100, 'step' => 1, 'default' => 50]),
                    $f('y', 'range', ['min' => 0, 'max' => 100, 'step' => 1, 'default' => 50]),
                    $f('product_ids', 'products', ['max' => 1]),
                ]]),
            ]],
            'tabbed_products' => ['group' => 'shop', 'icon' => 'bi-ui-radios-grid', 'ctx' => $any, 'fields' => [
                $f('title', 'text', ['t' => true, 'max' => 200, 'default' => $T('Nos produits', 'منتجاتنا')]),
                $f('count', 'range', ['min' => 2, 'max' => 12, 'step' => 1, 'default' => 8]),
                $f('columns', 'select', ['options' => ['2', '3', '4', '5'], 'default' => '4']),
                $f('items', 'items', ['max' => 6, 'fields' => [
                    $f('label', 'text', ['t' => true, 'max' => 60]),
                    $f('source', 'select', ['options' => ['best_seller', 'new', 'promo', 'family', 'category'], 'default' => 'best_seller']),
                    $f('family', 'select', ['options' => ['wall', 'gift', 'laser'], 'default' => 'gift']),
                    $f('category_id', 'category'),
                ], 'default' => [
                    ['label' => $T('Meilleures ventes', 'الأكثر مبيعاً'), 'source' => 'best_seller'],
                    ['label' => $T('Nouveautés', 'الجديد'), 'source' => 'new'],
                    ['label' => $T('Cadeaux', 'هدايا'), 'source' => 'family', 'family' => 'gift'],
                ]]),
            ]],
            'reviews_carousel' => ['group' => 'shop', 'icon' => 'bi-chat-square-quote', 'ctx' => $any, 'fields' => [
                $f('title', 'text', ['t' => true, 'max' => 200, 'default' => $T('Ce que disent nos clients', 'ماذا يقول عملاؤنا')]),
                $f('count', 'range', ['min' => 3, 'max' => 15, 'step' => 1, 'default' => 9]),
                $f('min_rating', 'range', ['min' => 1, 'max' => 5, 'step' => 1, 'default' => 4]),
            ], 'style' => ['bg' => 'cream', 'align' => 'center']],
            'collections' => ['group' => 'shop', 'icon' => 'bi-collection', 'ctx' => $any, 'fields' => [
                $f('title', 'text', ['t' => true, 'max' => 200, 'default' => $T('Nos collections', 'مجموعاتنا')]),
                $f('count', 'range', ['min' => 2, 'max' => 8, 'step' => 1, 'default' => 4]),
            ]],
            'mosaic' => ['group' => 'media', 'icon' => 'bi-grid-3x2-gap', 'ctx' => $any, 'fields' => [
                $f('big_side', 'select', ['options' => ['start', 'end'], 'default' => 'start']),
                $f('items', 'items', ['max' => 5, 'fields' => [
                    $f('image', 'image'),
                    $f('title', 'text', ['t' => true, 'max' => 100]),
                    $f('url', 'url'),
                ]]),
            ]],
            'comparison' => ['group' => 'marketing', 'icon' => 'bi-table', 'ctx' => $any, 'fields' => [
                $f('title', 'text', ['t' => true, 'max' => 200, 'default' => $T('Quel support choisir ?', 'أي حامل تختار؟')]),
                $f('headers', 'text', ['t' => true, 'max' => 300, 'help' => 'pipe', 'default' => $T('Toile | Cadre | Poster', 'قماش | إطار | ملصق')]),
                $f('items', 'items', ['max' => 15, 'fields' => [
                    $f('feature', 'text', ['t' => true, 'max' => 120]),
                    $f('values', 'text', ['t' => true, 'max' => 300, 'help' => 'pipe']),
                ], 'default' => [
                    ['feature' => $T('Prêt à accrocher', 'جاهز للتعليق'), 'values' => $T('oui | oui | non', 'نعم | نعم | لا')],
                    ['feature' => $T('Verre de protection', 'زجاج حماية'), 'values' => $T('non | oui | non', 'لا | نعم | لا')],
                ]]),
            ], 'style' => ['width' => 'narrow']],
            'gift_finder' => ['group' => 'shop', 'icon' => 'bi-search-heart', 'ctx' => $any, 'fields' => [
                $f('title', 'text', ['t' => true, 'max' => 200, 'default' => $T('Trouvez le cadeau parfait', 'اعثر على الهدية المثالية')]),
                $f('text', 'textarea', ['t' => true, 'max' => 300, 'default' => $T('Pour qui, quelle occasion, quel budget : on vous montre les idées qui correspondent.', 'لمن، أي مناسبة، أي ميزانية: نعرض لك الأفكار المناسبة.')]),
                $f('budgets', 'text', ['max' => 60, 'help' => 'budgets', 'default' => '100, 200, 400']),
                $f('button', 'text', ['t' => true, 'max' => 60, 'default' => $T('Voir les idées', 'شاهد الأفكار')]),
            ], 'style' => ['bg' => 'cream', 'align' => 'center']],
        ];

        // ---------------- v2.9 blocks
        $defs += [
            'steps' => ['group' => 'marketing', 'icon' => 'bi-list-ol', 'ctx' => $any, 'fields' => [
                $f('title', 'text', ['t' => true, 'max' => 200, 'default' => $T('Comment ça marche', 'كيف يعمل')]),
                $f('subtitle', 'textarea', ['t' => true, 'max' => 400]),
                $f('look', 'select', ['options' => ['line', 'cards', 'circles'], 'default' => 'line']),
                $f('items', 'items', ['max' => 6, 'fields' => [
                    $f('icon', 'icon', ['default' => 'check2-circle']),
                    $f('title', 'text', ['t' => true, 'max' => 120]),
                    $f('text', 'textarea', ['t' => true, 'max' => 300]),
                ], 'default' => [
                    ['icon' => 'image', 'title' => $T('Choisissez', 'اختر'), 'text' => $T('Le produit et sa taille.', 'المنتج ومقاسه.')],
                    ['icon' => 'camera', 'title' => $T('Personnalisez', 'خصّص'), 'text' => $T('Ajoutez votre photo ou votre texte.', 'أضف صورتك أو نصك.')],
                    ['icon' => 'printer', 'title' => $T('Nous fabriquons', 'نصنع'), 'text' => $T('Dans notre atelier, avec soin.', 'في ورشتنا بعناية.')],
                    ['icon' => 'truck', 'title' => $T('Vous recevez', 'تستلم'), 'text' => $T('Livraison partout au Maroc.', 'توصيل لكل المغرب.')],
                ]]),
            ], 'style' => ['align' => 'center']],
            'blog_posts' => ['group' => 'site', 'icon' => 'bi-journal-richtext', 'ctx' => $pages, 'fields' => [
                $f('title', 'text', ['t' => true, 'max' => 200, 'default' => $T('Conseils et inspiration', 'نصائح وإلهام')]),
                $f('count', 'range', ['min' => 1, 'max' => 9, 'step' => 1, 'default' => 3]),
                $f('button', 'text', ['t' => true, 'max' => 60, 'default' => $T('Tous les articles', 'كل المقالات')]),
            ]],
            'trust_badges' => ['group' => 'marketing', 'icon' => 'bi-patch-check', 'ctx' => $any, 'fields' => [
                $f('look', 'select', ['options' => ['strip', 'pills', 'boxed'], 'default' => 'strip']),
                $f('items', 'items', ['max' => 6, 'fields' => [
                    $f('icon', 'icon', ['default' => 'shield-check']),
                    $f('title', 'text', ['t' => true, 'max' => 80]),
                    $f('text', 'text', ['t' => true, 'max' => 120]),
                ], 'default' => [
                    ['icon' => 'cash-coin', 'title' => $T('Paiement à la livraison', 'الدفع عند الاستلام'), 'text' => $T('', '')],
                    ['icon' => 'truck', 'title' => $T('Livraison au Maroc', 'التوصيل في المغرب'), 'text' => $T('', '')],
                    ['icon' => 'brush', 'title' => $T('Fabriqué dans notre atelier', 'مصنوع في ورشتنا'), 'text' => $T('', '')],
                ]]),
            ], 'style' => ['pt' => 's', 'pb' => 's']],
            'team' => ['group' => 'marketing', 'icon' => 'bi-people', 'ctx' => $pages, 'fields' => [
                $f('title', 'text', ['t' => true, 'max' => 200, 'default' => $T('L’équipe de l’atelier', 'فريق الورشة')]),
                $f('columns', 'select', ['options' => ['2', '3', '4'], 'default' => '4']),
                $f('items', 'items', ['max' => 12, 'fields' => [
                    $f('image', 'image'),
                    $f('name', 'text', ['max' => 100]),
                    $f('role', 'text', ['t' => true, 'max' => 100]),
                    $f('text', 'textarea', ['t' => true, 'max' => 300]),
                ]]),
            ], 'style' => ['align' => 'center']],
            'image_cards' => ['group' => 'media', 'icon' => 'bi-postcard', 'ctx' => $any, 'fields' => [
                $f('title', 'text', ['t' => true, 'max' => 200]),
                $f('columns', 'select', ['options' => ['2', '3', '4'], 'default' => '3']),
                $f('look', 'select', ['options' => ['below', 'overlay', 'framed'], 'default' => 'below']),
                $f('ratio', 'select', ['options' => ['1x1', '4x3', '3x4', '16x9'], 'default' => '4x3']),
                $f('items', 'items', ['max' => 12, 'fields' => [
                    $f('image', 'image'),
                    $f('title', 'text', ['t' => true, 'max' => 120]),
                    $f('text', 'textarea', ['t' => true, 'max' => 300]),
                    $f('button', 'text', ['t' => true, 'max' => 60]),
                    $f('url', 'url'),
                ]]),
            ]],
            'divider' => ['group' => 'layout', 'icon' => 'bi-distribute-vertical', 'ctx' => $any, 'fields' => [
                $f('look', 'select', ['options' => ['line', 'dots', 'wave', 'zigzag', 'icon', 'fade'], 'default' => 'line']),
                $f('icon', 'icon', ['default' => 'stars']),
                $f('color', 'color'),
                $f('size', 'select', ['options' => ['s', 'm', 'l'], 'default' => 'm']),
            ], 'style' => ['pt' => 's', 'pb' => 's', 'align' => 'center']],
            'video_hero' => ['group' => 'media', 'icon' => 'bi-camera-reels', 'ctx' => $pages, 'fields' => [
                $f('video_url', 'url', ['help' => 'video_file']),
                $f('poster', 'image'),
                $f('eyebrow', 'text', ['t' => true, 'max' => 80]),
                $f('title', 'text', ['t' => true, 'max' => 160, 'default' => $T('Votre titre sur une vidéo', 'عنوانك على فيديو')]),
                $f('subtitle', 'textarea', ['t' => true, 'max' => 300]),
                $f('button', 'text', ['t' => true, 'max' => 60, 'default' => $T('Découvrir', 'اكتشف')]),
                $f('url', 'url', ['default' => '/shop']),
                $f('height', 'select', ['options' => ['s', 'm', 'l', 'screen'], 'default' => 'l']),
                $f('overlay', 'range', ['min' => 0, 'max' => 90, 'step' => 5, 'default' => 40]),
            ], 'style' => ['width' => 'full', 'pt' => '0', 'pb' => '0', 'text' => 'light', 'align' => 'center']],
            'flip_cards' => ['group' => 'marketing', 'icon' => 'bi-front', 'ctx' => $any, 'fields' => [
                $f('title', 'text', ['t' => true, 'max' => 200]),
                $f('columns', 'select', ['options' => ['2', '3', '4'], 'default' => '3']),
                $f('items', 'items', ['max' => 12, 'fields' => [
                    $f('image', 'image'),
                    $f('icon', 'icon', ['default' => 'gift']),
                    $f('title', 'text', ['t' => true, 'max' => 100]),
                    $f('text', 'textarea', ['t' => true, 'max' => 300]),
                    $f('button', 'text', ['t' => true, 'max' => 60]),
                    $f('url', 'url'),
                ], 'default' => [
                    ['icon' => 'heart', 'title' => $T('Pour elle', 'لها'), 'text' => $T('Bijoux gravés, coussins photo, cadres…', 'مجوهرات منقوشة، وسائد بالصور، إطارات…'), 'button' => $T('Voir', 'شاهد'), 'url' => '/personalized-gifts'],
                    ['icon' => 'briefcase', 'title' => $T('Pour lui', 'له'), 'text' => $T('Porte-clés, mugs, plaques gravées…', 'ميداليات، أكواب، لوحات منقوشة…'), 'button' => $T('Voir', 'شاهد'), 'url' => '/personalized-gifts'],
                    ['icon' => 'house-heart', 'title' => $T('Pour la maison', 'للمنزل'), 'text' => $T('Tableaux, toiles et déco murale.', 'لوحات وديكور جداري.'), 'button' => $T('Voir', 'شاهد'), 'url' => '/wall-art'],
                ]]),
            ], 'style' => ['align' => 'center']],
            'parallax' => ['group' => 'media', 'icon' => 'bi-layers', 'ctx' => $pages, 'fields' => [
                $f('image', 'image'),
                $f('title', 'text', ['t' => true, 'max' => 160, 'default' => $T('Une image qui reste en place pendant le défilement', 'صورة ثابتة أثناء التمرير')]),
                $f('text', 'textarea', ['t' => true, 'max' => 300]),
                $f('button', 'text', ['t' => true, 'max' => 60]),
                $f('url', 'url'),
                $f('height', 'select', ['options' => ['s', 'm', 'l'], 'default' => 'm']),
                $f('overlay', 'range', ['min' => 0, 'max' => 90, 'step' => 5, 'default' => 40]),
            ], 'style' => ['width' => 'full', 'pt' => '0', 'pb' => '0', 'text' => 'light', 'align' => 'center']],
            'store_info' => ['group' => 'site', 'icon' => 'bi-shop', 'ctx' => $pages, 'fields' => [
                $f('title', 'text', ['t' => true, 'max' => 200, 'default' => $T('Nous trouver', 'تجدنا هنا')]),
                $f('text', 'textarea', ['t' => true, 'max' => 400]),
                $f('show_hours', 'toggle', ['default' => true]),
                $f('show_map', 'toggle', ['default' => true]),
                $f('show_social', 'toggle', ['default' => true]),
            ]],
            'progress' => ['group' => 'marketing', 'icon' => 'bi-bar-chart-steps', 'ctx' => $any, 'fields' => [
                $f('title', 'text', ['t' => true, 'max' => 200]),
                $f('text', 'textarea', ['t' => true, 'max' => 400]),
                $f('items', 'items', ['max' => 8, 'fields' => [
                    $f('label', 'text', ['t' => true, 'max' => 100]),
                    $f('value', 'range', ['min' => 0, 'max' => 100, 'step' => 1, 'default' => 80]),
                ]]),
            ], 'style' => ['width' => 'narrow']],
            'coupon' => ['group' => 'marketing', 'icon' => 'bi-ticket-perforated', 'ctx' => $any, 'fields' => [
                $f('code', 'text', ['max' => 40, 'help' => 'coupon_code']),
                $f('title', 'text', ['t' => true, 'max' => 160, 'default' => $T('Votre code de réduction', 'رمز التخفيض الخاص بك')]),
                $f('text', 'textarea', ['t' => true, 'max' => 300]),
                $f('button', 'text', ['t' => true, 'max' => 60, 'default' => $T('Copier le code', 'نسخ الرمز')]),
            ], 'style' => ['align' => 'center', 'width' => 'narrow']],
        ];

        // ---------------- v3.1 blocks
        $defs += [
            'contact_cards' => ['group' => 'site', 'icon' => 'bi-person-lines-fill', 'ctx' => $any, 'fields' => [
                $f('title', 'text', ['t' => true, 'max' => 200, 'default' => $T('Une question ? Contactez-nous', 'سؤال؟ تواصل معنا')]),
                $f('look', 'select', ['options' => ['cards', 'row'], 'default' => 'cards']),
            ], 'style' => ['align' => 'center']],
            'promo_products' => ['group' => 'shop', 'icon' => 'bi-layout-sidebar', 'ctx' => $any, 'fields' => [
                $f('image', 'image'),
                $f('eyebrow', 'text', ['t' => true, 'max' => 80, 'default' => $T('Sélection', 'مختارات')]),
                $f('title', 'text', ['t' => true, 'max' => 160, 'default' => $T('Nos coups de cœur du moment', 'اختياراتنا لهذه الفترة')]),
                $f('button', 'text', ['t' => true, 'max' => 60, 'default' => $T('Tout voir', 'عرض الكل')]),
                $f('url', 'url', ['default' => '/shop']),
                $f('source', 'select', ['options' => ['best_seller', 'new', 'promo', 'family', 'category'], 'default' => 'best_seller']),
                $f('family', 'select', ['options' => ['wall', 'gift', 'laser'], 'default' => 'gift']),
                $f('category_id', 'category'),
                $f('side', 'select', ['options' => ['start', 'end'], 'default' => 'start']),
            ]],
            'masonry' => ['group' => 'media', 'icon' => 'bi-bricks', 'ctx' => $any, 'fields' => [
                $f('title', 'text', ['t' => true, 'max' => 200]),
                $f('columns', 'select', ['options' => ['2', '3', '4'], 'default' => '3']),
                $f('items', 'items', ['max' => 18, 'fields' => [
                    $f('image', 'image'),
                    $f('caption', 'text', ['t' => true, 'max' => 120]),
                    $f('url', 'url'),
                ]]),
            ]],
            'shop_numbers' => ['group' => 'site', 'icon' => 'bi-123', 'ctx' => $any, 'fields' => [
                $f('title', 'text', ['t' => true, 'max' => 200]),
                $f('show_products', 'toggle', ['default' => true]),
                $f('show_categories', 'toggle', ['default' => true]),
                $f('show_rating', 'toggle', ['default' => true]),
                $f('show_reviews', 'toggle', ['default' => true]),
            ], 'style' => ['align' => 'center']],
            'video_grid' => ['group' => 'media', 'icon' => 'bi-collection-play', 'ctx' => $any, 'fields' => [
                $f('title', 'text', ['t' => true, 'max' => 200]),
                $f('columns', 'select', ['options' => ['2', '3'], 'default' => '3']),
                $f('items', 'items', ['max' => 9, 'fields' => [
                    $f('video_url', 'url', ['help' => 'video']),
                    $f('poster', 'image'),
                    $f('title', 'text', ['t' => true, 'max' => 120]),
                ]]),
            ]],
            'gift_card_promo' => ['group' => 'marketing', 'icon' => 'bi-credit-card-2-front', 'ctx' => $any, 'fields' => [
                $f('title', 'text', ['t' => true, 'max' => 160, 'default' => $T('Offrez une carte cadeau', 'أهدِ بطاقة هدية')]),
                $f('text', 'textarea', ['t' => true, 'max' => 300, 'default' => $T('Vous hésitez ? Laissez-les choisir leur tableau ou leur cadeau personnalisé.', 'محتار؟ دعهم يختارون لوحتهم أو هديتهم المخصصة.')]),
                $f('button', 'text', ['t' => true, 'max' => 60, 'default' => $T('Découvrir la carte cadeau', 'اكتشف بطاقة الهدية')]),
            ]],
            'button_group' => ['group' => 'layout', 'icon' => 'bi-ui-checks-grid', 'ctx' => $any, 'fields' => [
                $f('title', 'text', ['t' => true, 'max' => 200]),
                $f('size', 'select', ['options' => ['s', 'm', 'l'], 'default' => 'm']),
                $f('items', 'items', ['max' => 8, 'fields' => [
                    $f('label', 'text', ['t' => true, 'max' => 60]),
                    $f('url', 'url'),
                    $f('icon', 'icon', ['default' => 'arrow-right']),
                    $f('look', 'select', ['options' => ['solid', 'outline', 'dark'], 'default' => 'solid']),
                ], 'default' => [
                    ['label' => $T('Tableaux', 'لوحات'), 'url' => '/wall-art', 'icon' => 'image', 'look' => 'solid'],
                    ['label' => $T('Cadeaux', 'هدايا'), 'url' => '/personalized-gifts', 'icon' => 'gift', 'look' => 'outline'],
                ]]),
            ], 'style' => ['align' => 'center']],
            'table' => ['group' => 'layout', 'icon' => 'bi-table', 'ctx' => $any, 'fields' => [
                $f('title', 'text', ['t' => true, 'max' => 200]),
                $f('head1', 'text', ['t' => true, 'max' => 80]),
                $f('head2', 'text', ['t' => true, 'max' => 80]),
                $f('head3', 'text', ['t' => true, 'max' => 80]),
                $f('striped', 'toggle', ['default' => true]),
                $f('items', 'items', ['max' => 30, 'fields' => [
                    $f('c1', 'text', ['t' => true, 'max' => 120]),
                    $f('c2', 'text', ['t' => true, 'max' => 120]),
                    $f('c3', 'text', ['t' => true, 'max' => 120]),
                ]]),
            ], 'style' => ['width' => 'narrow']],
        ];

        // ---------------- v3.0 blocks
        $defs += [
            'announcement' => ['group' => 'marketing', 'icon' => 'bi-megaphone', 'ctx' => $any, 'fields' => [
                $f('look', 'select', ['options' => ['accent', 'dark', 'outline', 'soft'], 'default' => 'accent']),
                $f('icon', 'icon', ['default' => 'truck']),
                $f('text', 'text', ['t' => true, 'max' => 200, 'default' => $T('Livraison partout au Maroc — paiement à la livraison', 'توصيل لكل المغرب — الدفع عند الاستلام')]),
                $f('button', 'text', ['t' => true, 'max' => 60]),
                $f('url', 'url'),
            ], 'style' => ['pt' => 's', 'pb' => 's']],
            'split_banner' => ['group' => 'media', 'icon' => 'bi-layout-split', 'ctx' => $any, 'fields' => [
                $f('height', 'select', ['options' => ['s', 'm', 'l'], 'default' => 'm']),
                $f('items', 'items', ['max' => 3, 'fields' => [
                    $f('image', 'image'),
                    $f('eyebrow', 'text', ['t' => true, 'max' => 80]),
                    $f('title', 'text', ['t' => true, 'max' => 120]),
                    $f('button', 'text', ['t' => true, 'max' => 60]),
                    $f('url', 'url'),
                ], 'default' => [
                    ['eyebrow' => $T('Déco murale', 'ديكور جداري'), 'title' => $T('Tableaux et toiles', 'لوحات وقماش'), 'button' => $T('Découvrir', 'اكتشف'), 'url' => '/wall-art'],
                    ['eyebrow' => $T('Idées cadeaux', 'أفكار هدايا'), 'title' => $T('Cadeaux personnalisés', 'هدايا مخصصة'), 'button' => $T('Découvrir', 'اكتشف'), 'url' => '/personalized-gifts'],
                ]]),
            ]],
            'product_slider' => ['group' => 'shop', 'icon' => 'bi-arrow-left-right', 'ctx' => $any, 'fields' => [
                $f('title', 'text', ['t' => true, 'max' => 200, 'default' => $T('À ne pas manquer', 'لا تفوّت')]),
                $f('source', 'select', ['options' => ['best_seller', 'new', 'promo', 'family', 'category'], 'default' => 'new']),
                $f('family', 'select', ['options' => ['wall', 'gift', 'laser'], 'default' => 'gift']),
                $f('category_id', 'category'),
                $f('count', 'range', ['min' => 4, 'max' => 16, 'step' => 1, 'default' => 10]),
            ]],
            'big_marquee' => ['group' => 'layout', 'icon' => 'bi-fonts', 'ctx' => $any, 'fields' => [
                $f('speed', 'select', ['options' => ['slow', 'normal', 'fast'], 'default' => 'slow']),
                $f('outline', 'toggle', ['default' => false]),
                $f('items', 'items', ['max' => 8, 'fields' => [
                    $f('text', 'text', ['t' => true, 'max' => 60]),
                ], 'default' => [
                    ['text' => $T('Tableaux', 'لوحات')], ['text' => $T('Cadeaux personnalisés', 'هدايا مخصصة')], ['text' => $T('Gravure laser', 'نقش بالليزر')],
                ]]),
            ], 'style' => ['pt' => 's', 'pb' => 's', 'width' => 'full']],
            'photo_wall' => ['group' => 'media', 'icon' => 'bi-grid-3x3', 'ctx' => $any, 'fields' => [
                $f('title', 'text', ['t' => true, 'max' => 200]),
                $f('subtitle', 'text', ['t' => true, 'max' => 200]),
                $f('button', 'text', ['t' => true, 'max' => 60]),
                $f('url', 'url'),
                $f('columns', 'select', ['options' => ['3', '4', '6', '7'], 'default' => '6']),
                $f('gap', 'toggle', ['default' => false]),
                // v3.6 "products": photos of your products (linked to their pages) when you did not add your own
                $f('source', 'select', ['options' => ['own', 'products'], 'default' => 'own']),
                $f('items', 'items', ['max' => 12, 'fields' => [
                    $f('image', 'image'),
                    $f('url', 'url'),
                ]]),
            ], 'style' => ['align' => 'center']],
            'budget_links' => ['group' => 'shop', 'icon' => 'bi-cash-stack', 'ctx' => $any, 'fields' => [
                $f('title', 'text', ['t' => true, 'max' => 200, 'default' => $T('Cadeaux par budget', 'هدايا حسب الميزانية')]),
                $f('budgets', 'text', ['max' => 60, 'help' => 'budgets', 'default' => '100, 200, 400']),
                $f('look', 'select', ['options' => ['cards', 'pills'], 'default' => 'cards']),
            ], 'style' => ['align' => 'center']],
            'category_grid' => ['group' => 'shop', 'icon' => 'bi-grid-1x2', 'ctx' => $any, 'fields' => [
                $f('title', 'text', ['t' => true, 'max' => 200, 'default' => $T('Acheter par catégorie', 'تسوق حسب الفئة')]),
                $f('family', 'select', ['options' => ['all', 'wall', 'gift', 'laser'], 'default' => 'all']),
                $f('look', 'select', ['options' => ['cards', 'overlay', 'list'], 'default' => 'overlay']),
                $f('columns', 'select', ['options' => ['2', '3', '4'], 'default' => '3']),
                $f('count', 'range', ['min' => 2, 'max' => 12, 'step' => 1, 'default' => 6]),
                $f('show_count', 'toggle', ['default' => true]),
            ]],
            'feature_rows' => ['group' => 'media', 'icon' => 'bi-distribute-horizontal', 'ctx' => $any, 'fields' => [
                $f('start', 'select', ['options' => ['start', 'end'], 'default' => 'start']),
                $f('items', 'items', ['max' => 6, 'fields' => [
                    $f('image', 'image'),
                    $f('eyebrow', 'text', ['t' => true, 'max' => 80]),
                    $f('title', 'text', ['t' => true, 'max' => 160]),
                    $f('text', 'textarea', ['t' => true, 'max' => 600]),
                    $f('button', 'text', ['t' => true, 'max' => 60]),
                    $f('url', 'url'),
                ]]),
            ]],
        ];

        // ---------------- native sections (the existing, data-driven parts of the site)
        $home = ['hero' => 'bi-stars', 'trust' => 'bi-shield-check', 'universes' => 'bi-diagram-3', 'gifts' => 'bi-gift',
            'custom' => 'bi-camera', 'collections' => 'bi-collection', 'best' => 'bi-trophy', 'offers' => 'bi-percent',
            'new' => 'bi-lightning', 'categories' => 'bi-tags', 'how' => 'bi-list-ol', 'reviews' => 'bi-star',
            'gallery' => 'bi-images', 'faq' => 'bi-question-circle', 'newsletter' => 'bi-envelope'];
        foreach ($home as $k => $icon) {
            $defs['home_' . $k] = ['group' => 'site', 'icon' => $icon, 'ctx' => $pages, 'native' => 'storefront/sections/home/' . $k, 'fields' => []];
        }
        foreach (['main' => 'bi-bag-check', 'tabs' => 'bi-card-text', 'studio' => 'bi-easel', 'related' => 'bi-grid', 'recent' => 'bi-clock-history'] as $k => $icon) {
            $defs['product_' . $k] = ['group' => 'product', 'icon' => $icon, 'ctx' => ['product'], 'native' => 'storefront/sections/product/' . $k,
                'fields' => [], 'locked' => $k === 'main'];
        }
        return self::$defs = $defs;
    }

    /** @return array<string,mixed>|null */
    public static function get(string $type): ?array
    {
        return self::all()[$type] ?? null;
    }

    public static function allowed(string $type, string $context): bool
    {
        $d = self::get($type);
        return $d !== null && in_array($context, $d['ctx'], true);
    }

    public static function isNative(string $type): bool
    {
        return isset(self::all()[$type]['native']);
    }

    /**
     * Style options of every block. Native sections only get the "advanced" ones (visibility, anchor, schedule).
     *
     * @return list<array<string,mixed>>
     */
    public static function styleFields(bool $native = false): array
    {
        $adv = [
            ['key' => 'anchor', 'type' => 'text', 'max' => 40, 'tab' => 'advanced', 'help' => 'anchor'],
            ['key' => 'hide_desktop', 'type' => 'toggle', 'tab' => 'advanced', 'default' => false],
            ['key' => 'hide_mobile', 'type' => 'toggle', 'tab' => 'advanced', 'default' => false],
            ['key' => 'animation', 'type' => 'select', 'options' => ['none', 'fade-up', 'zoom'], 'default' => 'none', 'tab' => 'advanced'],
            ['key' => 'starts_at', 'type' => 'datetime', 'tab' => 'advanced'],
            ['key' => 'ends_at', 'type' => 'datetime', 'tab' => 'advanced'],
        ];
        if ($native) {
            return $adv;
        }
        return array_merge([
            ['key' => 'bg', 'type' => 'select', 'options' => ['none', 'white', 'cream', 'dark', 'gold', 'custom'], 'default' => 'none', 'tab' => 'style'],
            ['key' => 'bg_color', 'type' => 'color', 'tab' => 'style', 'default' => '#f8f7f4'],
            ['key' => 'bg_image', 'type' => 'image', 'tab' => 'style'],
            ['key' => 'overlay', 'type' => 'range', 'min' => 0, 'max' => 90, 'step' => 5, 'default' => 0, 'tab' => 'style'],
            ['key' => 'text', 'type' => 'select', 'options' => ['auto', 'dark', 'light'], 'default' => 'auto', 'tab' => 'style'],
            ['key' => 'accent', 'type' => 'color', 'tab' => 'style', 'default' => ''],
            ['key' => 'width', 'type' => 'select', 'options' => ['boxed', 'narrow', 'wide', 'full'], 'default' => 'boxed', 'tab' => 'style'],
            ['key' => 'align', 'type' => 'select', 'options' => ['start', 'center', 'end'], 'default' => 'start', 'tab' => 'style'],
            ['key' => 'pt', 'type' => 'select', 'options' => ['0', 's', 'm', 'l', 'xl'], 'default' => 'm', 'tab' => 'style'],
            ['key' => 'pb', 'type' => 'select', 'options' => ['0', 's', 'm', 'l', 'xl'], 'default' => 'm', 'tab' => 'style'],
            ['key' => 'radius', 'type' => 'toggle', 'default' => false, 'tab' => 'style'],
        ], $adv);
    }

    /**
     * Definitions for the editor, translated in the staff member's language.
     *
     * @return array<string,mixed>
     */
    public static function clientConfig(string $context): array
    {
        $label = function (array $field, string $prefix = 'pb.f_'): array {
            $field['label'] = __($prefix . $field['key']);
            if (isset($field['options'])) {
                $field['labels'] = array_map(fn ($o) => self::optionLabel((string) $o), $field['options']);
            }
            if (!empty($field['help'])) {
                $field['helpText'] = __('pb.help_' . $field['help']);
            }
            if ($field['type'] === 'icon') {
                $field['options'] = self::ICONS;
            }
            if (isset($field['fields'])) {
                $field['fields'] = array_map(fn ($sub) => (function (array $s): array {
                    $s['label'] = __('pb.f_' . $s['key']);
                    if ($s['type'] === 'icon') {
                        $s['options'] = self::ICONS;
                    }
                    return $s;
                })($sub), $field['fields']);
            }
            return $field;
        };
        $types = [];
        foreach (self::all() as $type => $d) {
            if (!in_array($context, $d['ctx'], true)) {
                continue;
            }
            $native = isset($d['native']);
            $types[$type] = [
                'label' => __('pb.block_' . $type),
                'icon' => $d['icon'],
                'group' => $d['group'],
                'native' => $native,
                'locked' => !empty($d['locked']),
                'fields' => array_map($label, $d['fields']),
                'style' => array_map(fn ($s) => $label($s, 'pb.s_'), self::styleFields($native)),
                'styleDefaults' => $d['style'] ?? [],
            ];
        }
        return [
            'types' => $types,
            'groups' => array_values(array_unique(array_map(fn ($t) => $t['group'], $types))),
            'groupLabels' => array_combine(['layout', 'media', 'marketing', 'shop', 'site', 'product'],
                array_map(fn ($g) => __('pb.group_' . $g), ['layout', 'media', 'marketing', 'shop', 'site', 'product'])),
        ];
    }

    private static function optionLabel(string $o): string
    {
        return \App\Core\Translator::has('pb.o_' . $o) ? __('pb.o_' . $o) : $o;
    }

    /** Default value of a field (translatable values as {fr, ar}). */
    public static function fieldDefault(array $field): mixed
    {
        if (array_key_exists('default', $field)) {
            return $field['default'];
        }
        return match ($field['type']) {
            'toggle' => false,
            'range' => (int) ($field['min'] ?? 0),
            'products', 'items' => [],
            'category' => 0,
            'select' => $field['options'][0],
            default => !empty($field['t']) ? ['fr' => '', 'ar' => ''] : '',
        };
    }
}
