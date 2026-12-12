<?php

declare(strict_types=1);

namespace App\Services;

use App\Services\PageBuilder\Layout;

/**
 * v3.0 structural themes: every theme comes with its own home page (which sections, in which order, with
 * which look) and its own hero design. The theme's home page is shown until the owner publishes their own
 * home page in the page builder (or always, when "use the theme's home page" is chosen).
 *
 * Every section is fed by the real catalogue (products, categories, collections, reviews, articles) and hides
 * itself when it has nothing to show: a theme never adds invented products, reviews or figures.
 */
final class ThemeHomes
{
    /** Home page designs, chosen by each theme (and selectable on their own in Apparence → Thème). */
    public const DESIGNS = ['store', 'market', 'gallery', 'magazine', 'luxe', 'modern', 'gifts', 'calm',
        // v3.1
        'photo', 'laser', 'promo', 'story', 'business', 'lookbook', 'express',
        // v3.6
        'boutique',
        // v4.0
        'signature'];

    /** Hero colours of a theme: dark (main colour), soft (tinted background), accent. */
    public const HERO_TONES = ['primary', 'soft', 'accent'];

    /** @var array<string,array<string,mixed>> */
    private static array $cache = [];

    /**
     * Sections of a home design. Each entry: [block type, data, style]. Native "home_*" sections are the
     * original home sections; the others are page-builder blocks with theme-specific settings.
     *
     * @return list<array{0:string,1?:array<string,mixed>,2?:array<string,mixed>}>
     */
    public static function spec(string $design): array
    {
        $T = fn (string $fr, string $ar) => ['fr' => $fr, 'ar' => $ar];
        return match ($design) {
            'market' => [
                ['home_hero'],
                ['marquee', ['speed' => 'slow'], ['bg' => 'dark', 'pt' => 's', 'pb' => 's']],
                ['split_banner', ['height' => 's']],
                ['categories', ['title' => $T('Parcourez nos rayons', 'تصفح أقسامنا'), 'look' => 'tiles', 'count' => 12]],
                ['home_best'],
                ['home_offers'],
                ['recipients', ['title' => $T('Un cadeau pour qui ?', 'هدية لمن؟')], ['bg' => 'cream']],
                ['home_new'],
                ['home_custom'],
                ['reviews_carousel', [], ['bg' => 'cream']],
                ['home_faq'],
                ['home_newsletter'],
            ],
            'gallery' => [
                ['home_hero'],
                ['heading', ['eyebrow' => $T('La galerie', 'المعرض'), 'title' => $T('Des œuvres choisies pour vos murs', 'أعمال مختارة لجدرانكم'), 'size' => 'l', 'rule' => false], ['pt' => 'l', 'pb' => '0']],
                ['home_collections'],
                ['home_new'],
                ['quote', [], ['pt' => 'xl', 'pb' => 'xl', 'width' => 'narrow']],
                ['home_best'],
                ['home_gallery'],
                ['divider', ['look' => 'fade'], ['pt' => '0', 'pb' => '0']],
                ['home_newsletter'],
            ],
            'magazine' => [
                ['home_hero'],
                ['heading', ['eyebrow' => $T('Notre atelier', 'ورشتنا'), 'title' => $T('Fait main, pensé pour vous', 'صنع يدوي، مصمم لكم'),
                    'subtitle' => $T('Chaque création est préparée et vérifiée dans notre atelier avant de partir chez vous.', 'كل قطعة تُحضَّر وتُراجع في ورشتنا قبل أن تصلكم.'), 'size' => 'l'], ['pt' => 'l', 'width' => 'narrow']],
                ['home_collections'],
                ['home_best'],
                ['steps', ['look' => 'circles'], ['bg' => 'cream']],
                ['home_custom'],
                ['blog_posts'],
                ['home_reviews'],
                ['home_faq'],
                ['home_newsletter'],
            ],
            'luxe' => [
                ['home_hero'],
                ['divider', ['look' => 'icon', 'icon' => 'gem', 'size' => 's'], ['pt' => 'l', 'pb' => '0']],
                ['home_collections'],
                ['products', ['title' => $T('Pièces d’exception', 'قطع استثنائية'), 'source' => 'best_seller', 'count' => 4], ['align' => 'center', 'pt' => 'l', 'pb' => 'l']],
                ['quote', [], ['bg' => 'dark', 'pt' => 'xl', 'pb' => 'xl', 'width' => 'narrow']],
                ['home_custom'],
                ['home_reviews'],
                ['home_newsletter'],
            ],
            'modern' => [
                ['home_hero'],
                ['trust_badges', ['look' => 'boxed'], ['pt' => 's', 'pb' => 's']],
                ['categories', ['title' => $T('Explorer', 'استكشف'), 'look' => 'tiles', 'count' => 8], ['align' => 'start']],
                ['tabbed_products', ['title' => $T('À découvrir', 'اكتشف')]],
                ['steps', ['look' => 'cards'], ['bg' => 'cream']],
                ['home_offers'],
                ['reviews_carousel'],
                ['home_faq'],
                ['home_newsletter'],
            ],
            'gifts' => [
                ['home_hero'],
                ['budget_links', [], ['pt' => 'l']],
                ['gift_finder', ['title' => $T('Le cadeau idéal en 3 clics', 'الهدية المثالية في 3 نقرات')]],
                ['home_gifts'],
                ['home_offers'],
                ['home_custom'],
                ['steps', ['look' => 'circles']],
                ['home_reviews'],
                ['home_newsletter'],
            ],
            'calm' => [
                ['home_hero'],
                ['home_trust'],
                ['category_grid', ['title' => $T('Nos univers', 'عوالمنا'), 'look' => 'cards', 'count' => 6], ['pt' => 'l']],
                ['home_best'],
                ['home_how'],
                ['home_gallery'],
                ['home_new'],
                ['home_newsletter'],
            ],
            // ---------------- v3.1 home pages
            'photo' => [
                ['home_hero'],
                ['announcement', ['look' => 'soft', 'icon' => 'camera', 'text' => $T('Envoyez votre photo : nous la vérifions et l’imprimons pour vous', 'أرسل صورتك: نراجعها ونطبعها لك')], ['pt' => 'm']],
                ['home_custom'],
                ['steps', ['look' => 'cards', 'title' => $T('Votre cadeau photo en 4 étapes', 'هديتك بالصورة في 4 خطوات')], ['bg' => 'cream']],
                ['product_slider', ['title' => $T('Cadeaux à personnaliser', 'هدايا للتخصيص'), 'source' => 'family', 'family' => 'gift']],
                ['budget_links', ['look' => 'pills']],
                ['home_reviews'],
                ['home_faq'],
                ['home_newsletter'],
            ],
            'laser' => [
                ['home_hero'],
                ['trust_badges', ['look' => 'strip'], ['pt' => 's', 'pb' => 's', 'bg' => 'cream']],
                ['products', ['title' => $T('Gravure laser', 'النقش بالليزر'), 'source' => 'family', 'family' => 'laser', 'count' => 8]],
                ['category_grid', ['title' => $T('Bois, cuir, métal, acrylique…', 'خشب، جلد، معدن، أكريليك…'), 'family' => 'laser', 'look' => 'list']],
                ['steps', ['look' => 'line']],
                ['button_group', ['title' => $T('Pour les entreprises aussi', 'للشركات أيضاً'), 'items' => [
                    ['label' => $T('Demander un devis', 'اطلب عرض سعر'), 'url' => '/contact', 'icon' => 'briefcase', 'look' => 'dark'],
                ]], ['bg' => 'cream']],
                ['contact_cards'],
                ['home_faq'],
                ['home_newsletter'],
            ],
            'promo' => [
                ['home_hero'],
                ['announcement', ['look' => 'accent', 'icon' => 'percent', 'text' => $T('Les offres du moment sont en ligne', 'عروض اللحظة متاحة الآن'), 'button' => $T('Voir les offres', 'شاهد العروض'), 'url' => '/offers']],
                ['home_offers'],
                ['promo_products', ['source' => 'promo', 'title' => $T('Petits prix, grands effets', 'أسعار صغيرة، أثر كبير'), 'url' => '/offers']],
                ['budget_links', ['look' => 'cards']],
                ['product_slider', ['title' => $T('Meilleures ventes', 'الأكثر مبيعاً'), 'source' => 'best_seller']],
                ['gift_card_promo', [], ['bg' => 'cream']],
                ['home_newsletter'],
            ],
            'story' => [
                ['home_hero'],
                ['big_marquee', ['outline' => true], ['pt' => 'm', 'pb' => 's']],
                ['heading', ['eyebrow' => $T('Notre histoire', 'قصتنا'), 'title' => $T('Un atelier marocain, des créations uniques', 'ورشة مغربية وإبداعات فريدة'), 'size' => 'l'], ['width' => 'narrow']],
                ['shop_numbers', [], ['pt' => 's']],
                ['home_collections'],
                ['home_custom'],
                ['quote', [], ['bg' => 'cream', 'pt' => 'l', 'pb' => 'l', 'width' => 'narrow']],
                ['blog_posts'],
                ['home_reviews'],
                ['home_newsletter'],
            ],
            'business' => [
                ['home_hero'],
                ['trust_badges', ['look' => 'boxed'], ['pt' => 's', 'pb' => 's']],
                ['heading', ['eyebrow' => $T('Entreprises', 'الشركات'), 'title' => $T('Cadeaux d’entreprise à votre image', 'هدايا شركات بهويتكم'),
                    'subtitle' => $T('Gravure de votre logo, quantités, devis rapide et livraison partout au Maroc.', 'نقش شعاركم، كميات، عرض سعر سريع وتوصيل لكل المغرب.')], ['pt' => 'l']],
                ['products', ['title' => $T('Idées pour vos équipes et clients', 'أفكار لفرقكم وعملائكم'), 'source' => 'family', 'family' => 'laser', 'count' => 8]],
                ['steps', ['look' => 'cards', 'title' => $T('Votre commande en 4 étapes', 'طلبكم في 4 خطوات')], ['bg' => 'cream']],
                ['shop_numbers', ['show_categories' => false]],
                ['contact_cards', ['look' => 'row']],
                ['home_faq'],
            ],
            'lookbook' => [
                ['home_hero'],
                ['big_marquee', [], ['bg' => 'dark', 'pt' => 's', 'pb' => 's']],
                ['split_banner', ['height' => 'l']],
                ['home_new'],
                ['category_grid', ['look' => 'overlay', 'columns' => '4', 'count' => 8, 'title' => $T('Inspirations', 'إلهام')]],
                ['product_slider', ['title' => $T('Les plus aimés', 'الأكثر إعجاباً'), 'source' => 'best_seller']],
                ['home_gallery'],
                ['home_newsletter'],
            ],
            'express' => [
                ['home_hero'],
                ['home_trust'],
                ['button_group', ['size' => 's'], ['pt' => 's', 'pb' => 's']],
                ['categories', ['look' => 'circles', 'count' => 12], ['pt' => 's']],
                ['tabbed_products', ['title' => $T('Choisissez et commandez', 'اختر واطلب')]],
                ['budget_links', ['look' => 'pills']],
                ['reviews_carousel'],
                ['contact_cards', ['look' => 'row']],
            ],
            // v3.6 green & gold boutique: slide hero, trust cards, popular categories, best sellers, steps, reviews,
            // product photo strip with your Instagram, dark occasions band
            'boutique' => [
                ['home_hero'],
                ['trust_badges', ['look' => 'strip', 'items' => [
                    ['icon' => 'truck', 'title' => $T('Livraison partout au Maroc', 'التوصيل لكل المغرب'), 'text' => $T('Rapide et suivie', 'سريع ومتتبع')],
                    ['icon' => 'cash-coin', 'title' => $T('Paiement à la livraison', 'الدفع عند الاستلام'), 'text' => $T('Simple, sûr et sans frais', 'بسيط وآمن وبدون رسوم')],
                    ['icon' => 'gem', 'title' => $T('Qualité premium', 'جودة عالية'), 'text' => $T('Matériaux durables et belles finitions', 'مواد متينة وتشطيبات جميلة')],
                    ['icon' => 'headset', 'title' => $T('Service client', 'خدمة العملاء'), 'text' => $T('À votre écoute 7j/7', 'في خدمتك طوال الأسبوع')],
                ]], ['bg' => 'white', 'pt' => 's', 'pb' => 's', 'align' => 'center']],
                ['categories', ['title' => $T('Nos catégories', 'فئاتنا'), 'subtitle' => $T('Découvrez notre sélection de cadeaux personnalisés', 'اكتشف تشكيلتنا من الهدايا المخصصة'), 'look' => 'tiles', 'count' => 8], ['align' => 'center']],
                ['products', ['title' => $T('Nos idées cadeaux', 'أفكار هدايانا'), 'subtitle' => $T('Les produits les plus appréciés de nos clients', 'المنتجات الأكثر إعجابا لدى عملائنا'), 'source' => 'best_seller', 'count' => 8, 'columns' => '4', 'display' => 'slider', 'link' => false], ['align' => 'center']],
                ['cta', ['title' => $T('Créez un cadeau unique *qui vient du cœur*', 'اصنع هدية فريدة *من القلب*'), 'text' => $T('Personnalisez avec vos photos, textes et designs préférés.', 'خصصها بصورك ونصوصك وتصاميمك المفضلة.'),
                    'points' => $T("Ajoutez vos photos\nVos textes et prénoms\nChoisissez le design", "أضف صورك\nنصوصك وأسماؤك\nاختر التصميم"),
                    'button' => $T('Personnaliser maintenant', 'خصص الآن'), 'url' => '/custom-wall-art'], ['bg' => 'none', 'pt' => 's', 'pb' => 's']],
                ['features', ['title' => $T('Pourquoi choisir *{brand}* ?', 'لماذا تختار *{brand}*؟'), 'look' => 'icons', 'columns' => '4', 'items' => [
                    ['icon' => 'award', 'title' => $T('100 % personnalisé', 'مخصص 100%'), 'text' => $T('Chaque produit est unique et conçu pour vous.', 'كل منتج فريد ومصمم لك.'), 'url' => ''],
                    ['icon' => 'shield-check', 'title' => $T('Qualité premium', 'جودة عالية'), 'text' => $T('Matériaux de haute qualité et finitions soignées.', 'مواد عالية الجودة وتشطيبات متقنة.'), 'url' => ''],
                    ['icon' => 'truck', 'title' => $T('Livraison partout', 'التوصيل لكل مكان'), 'text' => $T('Livraison rapide dans tout le Maroc.', 'توصيل سريع في كل المغرب.'), 'url' => ''],
                    ['icon' => 'lock', 'title' => $T('Paiement sécurisé', 'دفع آمن'), 'text' => $T('Paiement à la livraison ou en ligne sécurisé.', 'الدفع عند الاستلام أو عبر الإنترنت بأمان.'), 'url' => ''],
                ]], ['align' => 'center']],
                ['recipients', ['look' => 'band', 'show' => 'occasions', 'title' => $T('Un cadeau pour chaque occasion', 'هدية لكل مناسبة'), 'text' => '']],
                ['reviews_carousel', ['title' => $T('Ils nous font confiance', 'يثقون بنا'), 'count' => 9], ['bg' => 'none', 'align' => 'center']],
                ['photo_wall', ['title' => $T('Inspirez-vous sur Instagram', 'استلهم من إنستغرام'), 'subtitle' => $T('Partagez vos moments avec nous', 'شاركونا لحظاتكم'), 'source' => 'products', 'columns' => '7', 'gap' => true, 'button' => ''], ['align' => 'center', 'pt' => 's']],
                ['newsletter', ['title' => $T('Restez informé', 'ابق على اطلاع'), 'text' => $T('Inscrivez-vous à notre newsletter et soyez informé de nos nouveautés et offres exclusives.', 'اشترك في نشرتنا لتصلك جديدنا وعروضنا الحصرية.')], ['bg' => 'none', 'pt' => 's', 'pb' => 'm']],
            ],
            // v4.0 corporate gifts: business hero, client logos (yours), occasions for companies, best sellers,
            // 4-step process, your-brand banner, catalogue, reviews, business FAQ, contacts
            'signature' => [
                ['home_hero'],
                ['trust_badges', ['look' => 'strip', 'items' => [
                    ['icon' => 'file-earmark-text', 'title' => $T('Devis gratuit', 'عرض سعر مجاني'), 'text' => $T('Réponse rapide et détaillée', 'رد سريع ومفصل')],
                    ['icon' => 'bounding-box-circles', 'title' => $T('Votre logo, vos couleurs', 'شعاركم وألوانكم'), 'text' => $T('Gravure ou impression', 'نقش أو طباعة')],
                    ['icon' => 'receipt', 'title' => $T('Facture entreprise', 'فاتورة للشركة'), 'text' => $T('Au nom de votre société', 'باسم شركتكم')],
                    ['icon' => 'truck', 'title' => $T('Livraison partout au Maroc', 'التوصيل لكل المغرب'), 'text' => $T('Suivi de chaque commande', 'تتبع كل طلب')],
                ]], ['bg' => 'white', 'pt' => 's', 'pb' => 's', 'align' => 'center']],
                ['logos', ['title' => $T('Ils nous ont confié leurs cadeaux', 'وثقوا بنا في هداياهم'), 'grayscale' => true], ['pt' => 's', 'pb' => 's']],
                ['features', ['title' => $T('Un cadeau pour chaque *moment de votre entreprise*', 'هدية لكل *مناسبة في شركتكم*'), 'look' => 'cards', 'columns' => '3', 'items' => [
                    ['icon' => 'person-badge', 'title' => $T('Kits d’accueil collaborateurs', 'هدايا استقبال الموظفين'), 'text' => $T('Mug, carnet, gourde… à vos couleurs pour bien accueillir chaque recrue.', 'كوب، دفتر، قارورة… بألوانكم لاستقبال كل موظف جديد.'), 'url' => '/business'],
                    ['icon' => 'hand-thumbs-up', 'title' => $T('Clients & partenaires', 'العملاء والشركاء'), 'text' => $T('Des attentions gravées à leur nom pour dire merci et fidéliser.', 'هدايا منقوشة بأسمائهم للشكر والوفاء.'), 'url' => '/business'],
                    ['icon' => 'easel', 'title' => $T('Séminaires & salons', 'الندوات والمعارض'), 'text' => $T('Objets utiles et soignés qui font parler de votre marque.', 'أغراض مفيدة ومتقنة تعرّف بعلامتكم.'), 'url' => '/business'],
                    ['icon' => 'stars', 'title' => $T('Fin d’année, Ramadan & Aïd', 'نهاية السنة ورمضان والعيد'), 'text' => $T('Coffrets cadeaux préparés pour toutes vos équipes.', 'علب هدايا محضرة لكل فرقكم.'), 'url' => '/business'],
                    ['icon' => 'trophy', 'title' => $T('Récompenses & départs', 'المكافآت والتوديع'), 'text' => $T('Trophées, plaques et cadeaux gravés qui marquent le moment.', 'جوائز ولوحات وهدايا منقوشة تخلد اللحظة.'), 'url' => '/business'],
                    ['icon' => 'building', 'title' => $T('Décoration de vos bureaux', 'تزيين مكاتبكم'), 'text' => $T('Tableaux et signalétique à l’image de votre entreprise.', 'لوحات وتشوير بصورة شركتكم.'), 'url' => '/business'],
                ]], ['align' => 'center']],
                ['products', ['title' => $T('Les favoris des entreprises', 'المفضلة لدى الشركات'), 'subtitle' => $T('Nos produits les plus commandés, personnalisables à votre logo', 'منتجاتنا الأكثر طلبا، قابلة للتخصيص بشعاركم'), 'source' => 'best_seller', 'count' => 8, 'columns' => '4', 'display' => 'slider', 'link' => true], ['bg' => 'white', 'align' => 'center']],
                ['steps', ['title' => $T('Votre commande en 4 étapes', 'طلبكم في 4 خطوات'), 'subtitle' => $T('Un interlocuteur unique, du devis à la livraison.', 'محاور واحد من عرض السعر إلى التوصيل.'), 'look' => 'cards', 'items' => [
                    ['icon' => 'grid', 'title' => $T('Choisissez', 'اختاروا'), 'text' => $T('Les produits et les quantités.', 'المنتجات والكميات.')],
                    ['icon' => 'upload', 'title' => $T('Envoyez votre logo', 'أرسلوا شعاركم'), 'text' => $T('Avec vos couleurs et vos textes.', 'مع ألوانكم ونصوصكم.')],
                    ['icon' => 'patch-check', 'title' => $T('Validez la maquette', 'وافقوا على النموذج'), 'text' => $T('Nous produisons après votre accord.', 'ننتج بعد موافقتكم.')],
                    ['icon' => 'truck', 'title' => $T('Recevez', 'استلموا'), 'text' => $T('Livraison partout au Maroc, avec facture.', 'توصيل لكل المغرب مع فاتورة.')],
                ]], ['align' => 'center']],
                ['cta', ['eyebrow' => $T('Sur mesure', 'حسب الطلب'), 'title' => $T('Votre marque, *sur chaque cadeau*', 'علامتكم *على كل هدية*'), 'text' => $T('Envoyez-nous votre logo et vos quantités : nous vous répondons avec un devis détaillé.', 'أرسلوا لنا شعاركم والكميات: نرد عليكم بعرض سعر مفصل.'),
                    'points' => $T("Gravure laser\nImpression couleur\nCoffrets à vos couleurs", "نقش بالليزر\nطباعة بالألوان\nعلب بألوانكم"),
                    'button' => $T('Demander un devis gratuit', 'اطلبوا عرض سعر مجاني'), 'url' => '/business/quote'], ['bg' => 'none', 'pt' => 's', 'pb' => 's']],
                ['categories', ['title' => $T('Explorez le catalogue', 'تصفحوا الكتالوج'), 'subtitle' => $T('Tous nos produits sont personnalisables', 'كل منتجاتنا قابلة للتخصيص'), 'look' => 'tiles', 'count' => 8], ['align' => 'center']],
                ['reviews_carousel', ['title' => $T('Ils en parlent', 'آراء عملائنا'), 'count' => 9], ['bg' => 'white', 'align' => 'center']],
                ['accordion', ['title' => $T('Questions fréquentes des entreprises', 'أسئلة الشركات المتكررة'), 'source' => 'custom', 'items' => [
                    ['question' => $T('Comment obtenir un devis ?', 'كيف أحصل على عرض سعر؟'), 'answer' => $T('Remplissez le formulaire de devis avec les produits, les quantités et votre logo. Nous vous répondons avec un devis détaillé.', 'املؤوا استمارة عرض السعر بالمنتجات والكميات وشعاركم. نرد عليكم بعرض مفصل.')],
                    ['question' => $T('Puis-je voir le rendu avant la production ?', 'هل يمكنني رؤية النتيجة قبل الإنتاج؟'), 'answer' => $T('Oui. Nous vous envoyons une maquette et nous ne lançons la production qu’après votre accord.', 'نعم. نرسل لكم نموذجا ولا نبدأ الإنتاج إلا بعد موافقتكم.')],
                    ['question' => $T('Recevrai-je une facture au nom de mon entreprise ?', 'هل سأحصل على فاتورة باسم شركتي؟'), 'answer' => $T('Oui, indiquez la raison sociale et l’ICE de votre société lors de la commande.', 'نعم، أدخلوا اسم الشركة ورقم ICE عند الطلب.')],
                    ['question' => $T('Livrez-vous dans tout le Maroc ?', 'هل توصلون لكل المغرب؟'), 'answer' => $T('Oui, chaque commande est livrée et suivie jusqu’à votre adresse.', 'نعم، كل طلب يوصل ويتتبع حتى عنوانكم.')],
                ]], ['width' => 'narrow']],
                ['contact_cards', ['title' => $T('Parlons de votre projet', 'لنتحدث عن مشروعكم'), 'look' => 'cards'], ['bg' => 'white', 'align' => 'center']],
            ],
            default => array_map(fn ($t) => [$t], ['home_hero', 'home_trust', 'home_universes', 'home_gifts', 'home_custom', 'home_collections', 'home_best',
                'home_offers', 'home_new', 'home_categories', 'home_how', 'home_reviews', 'home_gallery', 'home_faq', 'home_newsletter']),
        };
    }

    /**
     * Home page layout of a design (same structure as a page-builder layout, with stable section ids).
     *
     * @return array<string,mixed>
     */
    public static function layout(string $design): array
    {
        $design = in_array($design, self::DESIGNS, true) ? $design : 'store';
        if (isset(self::$cache[$design])) {
            return self::$cache[$design];
        }
        $sections = [];
        foreach (self::spec($design) as $i => $entry) {
            $s = Layout::newSection($entry[0]);
            $s['id'] = 't' . substr(md5($design . ':' . $i . ':' . $entry[0]), 0, 10);
            $s['data'] = array_replace($s['data'], $entry[1] ?? []);
            $s['style'] = array_replace($s['style'], $entry[2] ?? []);
            $sections[] = $s;
        }
        return self::$cache[$design] = ['v' => 1, 'theme' => $design, 'sections' => $sections];
    }

    /** Home design of the active theme (or of the theme being previewed). */
    public static function currentDesign(): string
    {
        $p = self::previewDesign();
        if ($p !== null) {
            return $p;
        }
        $d = (string) (Theme::current()['home'] ?? 'store');
        return in_array($d, self::DESIGNS, true) ? $d : 'store';
    }

    /**
     * Should the visitor see the theme's home page instead of the page-builder one?
     * "auto" (default): the theme's home until a builder home page is published; "theme": always the theme's.
     */
    /** v3.1: home design shown with ?home_preview= to a staff member who can manage pages, or null. */
    public static function previewDesign(): ?string
    {
        $p = (string) (\App\Core\Request::current()?->query('home_preview', '') ?? '');
        return $p !== '' && in_array($p, self::DESIGNS, true) && auth_user() !== null && can('pages.manage') ? $p : null;
    }

    public static function useTheme(bool $hasPublished): bool
    {
        if (Theme::previewing() !== null || self::previewDesign() !== null) {
            return true; // a staff member previews a theme: show it as designed
        }
        return !$hasPublished || setting('home_source', 'auto') === 'theme';
    }

    /** Does the hero follow the theme (design and colours)? */
    public static function heroFollowsTheme(): bool
    {
        if (Theme::previewing() !== null) {
            return true;
        }
        $s = (string) setting('hero_style', 'theme');
        return $s === '' || $s === 'theme';
    }

    /** Hero accent (titles, main button) readable on the theme's hero background; null = the theme accent. */
    public static function heroAccent(?array $t = null): ?string
    {
        $t ??= Theme::current();
        return ($t['hero_tone'] ?? 'primary') === 'accent' ? $t['primary'] : null;
    }

    /** Hero background colour for the active theme. */
    public static function heroBg(?array $t = null): string
    {
        $t ??= Theme::current();
        return match ($t['hero_tone'] ?? 'primary') {
            'soft' => Theme::mix($t['accent'], $t['bg'], .86),
            'accent' => Theme::mix($t['accent'], '#000000', .12),
            default => $t['primary'],
        };
    }
}
