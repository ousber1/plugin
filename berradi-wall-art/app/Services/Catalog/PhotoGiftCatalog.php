<?php

declare(strict_types=1);

namespace App\Services\Catalog;

/**
 * "Cadeaux photo" catalogue (v1.8): the products of the owner's plan that were not yet in the template library —
 * personalised photo gifts, premium wall art & portraits, creative / modern products and occasion gift boxes.
 *
 * Same format as ProductTemplates::all(); products are created HIDDEN with indicative prices, without photos: the
 * owner adds real photos (mock-ups of his own production), checks the prices, then activates them.
 * "priority" marks the 15 products recommended to start with.
 */
final class PhotoGiftCatalog
{
    /** New categories: [slug, FR, AR, parent slug (null = top level, i.e. a wall-art category)] */
    public const CATEGORIES = [
        ['photo-magnets', 'Magnets photo', 'مغناطيس بالصور', 'personalized-gifts'],
        ['phone-cases', 'Coques personnalisées', 'أغلفة هاتف مخصصة', 'personalized-gifts'],
        ['desk-gifts', 'Bureau & tapis de souris', 'المكتب ولوحات الفأرة', 'personalized-gifts'],
        ['neon-lights', 'Néons & créations lumineuses', 'نيون وإبداعات مضيئة', 'personalized-gifts'],
        ['gift-boxes', 'Coffrets cadeaux', 'علب الهدايا', 'personalized-gifts'],
        ['custom-portraits', 'Portraits & art illustré', 'بورتريهات وفن مرسوم', null],
        ['personalized-posters', 'Affiches & toiles personnalisées', 'ملصقات ولوحات مخصصة', null],
    ];

    /** Recipients and occasions of each template. */
    public const TAGS = [
        'keychain_acrylic_photo' => [['couple', 'amis', 'enfants', 'maman'], ['anniversaire', 'saint-valentin', 'merci']],
        'keychain_photo_metal' => [['papa', 'mari', 'couple', 'amis'], ['fete-des-peres', 'saint-valentin', 'anniversaire']],
        'phone_case_photo' => [['femme', 'amis', 'couple', 'enfants'], ['anniversaire', 'saint-valentin']],
        'mousepad_photo' => [['collegues', 'mari', 'papa', 'enfants'], ['entreprise', 'anniversaire', 'fete-des-peres']],
        'photo_globe' => [['enfants', 'grand-mere', 'couple', 'bebe'], ['naissance', 'anniversaire', 'merci']],
        'photo_magnets' => [['amis', 'couple', 'maman', 'grand-mere'], ['mariage', 'naissance', 'anniversaire']],
        'portrait_family' => [['maman', 'papa', 'grand-mere', 'grand-pere'], ['fete-des-meres', 'fete-des-peres', 'cremaillere']],
        'portrait_couple_line' => [['couple', 'femme', 'mari'], ['saint-valentin', 'mariage', 'anniversaire']],
        'poster_baby_birth' => [['bebe', 'maman', 'papa'], ['naissance']],
        'portrait_pet' => [['amis', 'femme', 'mari', 'enfants'], ['anniversaire', 'merci']],
        'canvas_family_name' => [['couple', 'maman', 'papa'], ['cremaillere', 'mariage']],
        'canvas_wedding' => [['couple'], ['mariage', 'saint-valentin']],
        'poster_city_map' => [['couple', 'amis', 'collegues'], ['cremaillere', 'mariage', 'merci']],
        'poster_star_map' => [['couple', 'bebe', 'femme', 'mari'], ['saint-valentin', 'mariage', 'naissance']],
        'portrait_anime' => [['enfants', 'amis', 'couple'], ['anniversaire']],
        'poster_car' => [['mari', 'papa', 'amis'], ['anniversaire', 'fete-des-peres']],
        'plaque_spotify' => [['couple', 'femme', 'mari', 'amis'], ['saint-valentin', 'anniversaire', 'mariage']],
        'plaque_wood_name' => [['maman', 'grand-mere', 'couple'], ['fete-des-meres', 'cremaillere']],
        'acrylic_photo_block' => [['couple', 'maman', 'grand-mere', 'amis'], ['mariage', 'fete-des-meres', 'anniversaire']],
        'neon_custom' => [['couple', 'enfants', 'amis'], ['mariage', 'anniversaire', 'entreprise']],
        'name_3d_decor' => [['enfants', 'bebe'], ['naissance', 'anniversaire']],
        'box_anniversary' => [['couple', 'femme', 'mari'], ['anniversaire', 'saint-valentin']],
        'box_wedding' => [['couple'], ['mariage']],
        'box_mother' => [['maman', 'grand-mere'], ['fete-des-meres']],
        'box_graduation' => [['enfants', 'amis'], ['diplome']],
        'box_baby' => [['bebe', 'maman', 'papa'], ['naissance']],
        'box_birthday' => [['enfants', 'amis', 'femme', 'mari'], ['anniversaire']],
        'led_photo_round' => [['couple', 'maman', 'enfants'], ['saint-valentin', 'fete-des-meres', 'anniversaire']],
    ];

    /** The 15 products recommended to start with (plan: "start with 12–15 products with mock-ups"). */
    public const PRIORITY = [
        'mug_ceramic', 'puzzle_photo', 'keychain_acrylic_photo', 'phone_case_photo', 'photo_magnets', 'portrait_family',
        'portrait_couple_line', 'poster_baby_birth', 'portrait_pet', 'poster_star_map', 'canvas_wedding', 'plaque_spotify',
        'led_photo_round', 'acrylic_photo_block', 'box_birthday',
    ];

    /** Groups shown in the template library. */
    public const GROUPS = [
        'photo' => ['keychain_acrylic_photo', 'keychain_photo_metal', 'phone_case_photo', 'mousepad_photo', 'photo_globe', 'photo_magnets'],
        'wall' => ['portrait_family', 'portrait_couple_line', 'poster_baby_birth', 'portrait_pet', 'canvas_family_name', 'canvas_wedding', 'poster_city_map', 'poster_star_map', 'portrait_anime', 'poster_car'],
        'creative' => ['led_photo_round', 'plaque_spotify', 'plaque_wood_name', 'acrylic_photo_block', 'neon_custom', 'name_3d_decor'],
        'occasion' => ['box_anniversary', 'box_wedding', 'box_mother', 'box_graduation', 'box_baby', 'box_birthday'],
    ];

    /** Create the catalogue's categories (FR / AR) when missing. Safe to call many times. */
    public static function ensureCategories(): void
    {
        $db = \App\Core\Database::instance();
        $sort = 400;
        foreach (self::CATEGORIES as [$slug, $fr, $ar, $parent]) {
            $sort += 10;
            if ($db->value('SELECT id FROM categories WHERE slug = ?', [$slug]) !== null) {
                continue;
            }
            $parentId = $parent !== null ? $db->value('SELECT id FROM categories WHERE slug = ?', [$parent]) : null;
            if ($parent !== null && $parentId === null) {
                continue; // the print-shop universes are created by the 08_print_shop seeder
            }
            $id = $db->insert('categories', ['slug' => $slug, 'name' => $fr, 'parent_id' => $parentId !== null ? (int) $parentId : null, 'sort_order' => $sort, 'is_active' => 1, 'is_featured' => $parent === null ? 1 : 0]);
            $db->query("INSERT IGNORE INTO translations (entity_type, entity_id, locale, field, value) VALUES ('category', ?, 'ar', 'name', ?)", [$id, $ar]);
        }
        Navigation::forget();
    }

    private static function f(string $type, string $key, string $fr, string $ar, bool $req = false, ?int $max = null, array $choices = [], string $price = '0', ?float $pw = null, ?float $ph = null, string $ph_fr = ''): array
    {
        return compact('type', 'key', 'fr', 'ar', 'req', 'max', 'choices', 'price', 'pw', 'ph', 'ph_fr');
    }

    /** @return array<string,array<string,mixed>> */
    public static function templates(): array
    {
        $photo = fn (float $w, float $h, string $fr = 'Votre photo', string $ar = 'صورتك') => self::f('photo', 'photo', $fr, $ar, true, null, [], '0', $w, $h);
        $photo2 = fn (float $w, float $h) => self::f('photo', 'photo_2', 'Deuxième photo (facultatif)', 'صورة ثانية (اختياري)', false, null, [], '0', $w, $h);
        $text = fn (string $key, string $fr, string $ar, bool $req, int $max, string $ph = '') => self::f('text', $key, $fr, $ar, $req, $max, [], '0', null, null, $ph);
        $message = fn (bool $req = false, int $max = 160) => self::f('textarea', 'message', 'Message', 'الرسالة', $req, $max);
        $date = fn (string $fr = 'Date', string $ar = 'التاريخ', bool $req = false) => self::f('date', 'date', $fr, $ar, $req);
        $giftTiers = [[10, 5], [25, 10], [50, 15]];
        $wallTiers = [[3, 5], [5, 10]];
        $poster = [['21 × 30 cm (A4)', null, '149.00', 21, 30], ['30 × 40 cm', null, '199.00', 30, 40], ['40 × 50 cm', null, '279.00', 40, 50], ['50 × 70 cm', null, '379.00', 50, 70]];
        $canvas = [['30 × 40 cm', null, '299.00', 30, 40], ['40 × 60 cm', null, '399.00', 40, 60], ['50 × 70 cm', null, '499.00', 50, 70], ['60 × 90 cm', null, '649.00', 60, 90]];
        $box = fn (string $key, string $fr, string $ar, string $shortFr, string $shortAr, string $contentFr, string $contentAr) => [
            'family' => 'gift', 'type' => 'gift_other', 'category' => 'gift-boxes', 'sku' => 'BOX-' . strtoupper($key), 'price' => '349.00',
            'title' => [$fr, $ar], 'short' => [$shortFr, $shortAr],
            'desc' => ["Coffret préparé dans notre atelier, prêt à offrir.\n" . $contentFr . "\nChaque article est personnalisé avec votre photo et votre message ; une maquette vous est envoyée avant fabrication.", "علبة محضّرة في ورشتنا، جاهزة للإهداء.\n" . $contentAr . "\nكل قطعة مخصصة بصورتك ورسالتك؛ نرسل لك نموذجاً قبل التصنيع."],
            'options' => [['Coffret', 'العلبة'], null], 'variants' => [['Essentiel', null, '349.00'], ['Premium', null, '549.00']],
            'fields' => [$photo(20, 9), $text('names', 'Prénom(s)', 'الاسم / الأسماء', true, 40, 'Ex. Salma'), $message(false, 200)],
            'tiers' => [], 'components' => [], 'proof' => true, 'max' => 20,
        ];
        return [
            // ------------------------------------------------------------------ A. personalised photo gifts
            'keychain_acrylic_photo' => [
                'family' => 'laser', 'type' => 'laser_cut', 'category' => 'keychains-accessories', 'sku' => 'KEY-ACRYL-PHOTO', 'price' => '39.00',
                'title' => ['Porte-clé acrylique photo', 'ميدالية أكريليك بالصورة'],
                'short' => ['Porte-clé en acrylique transparent 3 mm imprimé avec votre photo, découpé au laser.', 'ميدالية من الأكريليك الشفاف 3 مم مطبوعة بصورتك ومقصوصة بالليزر.'],
                'desc' => ["Acrylique transparent 3 mm, impression haute définition au dos (protégée des rayures), découpe laser aux contours nets.\nAnneau métal inclus. Idéal en lot pour un mariage ou un anniversaire.", "أكريليك شفاف 3 مم، طباعة عالية الدقة على الوجه الخلفي (محمية من الخدوش)، قص بالليزر بحواف دقيقة.\nحلقة معدنية مرفقة. مثالية بالجملة للأعراس وأعياد الميلاد."],
                'options' => [['Forme', 'الشكل'], null], 'variants' => [['Rectangle', null, '39.00', 4, 6], ['Cœur', null, '39.00', 5, 5], ['Rond', null, '39.00', 5, 5]],
                'fields' => [$photo(4, 6), $text('text', 'Texte au dos (facultatif)', 'نص على الخلف (اختياري)', false, 25, 'Ex. Love you')],
                'tiers' => [[10, 10], [25, 15], [50, 20], [100, 25]], 'components' => [['ACRYL-CLEAR3-4040', 0.01]], 'proof' => false, 'max' => 500,
            ],
            'keychain_photo_metal' => [
                'family' => 'gift', 'type' => 'gift_print', 'category' => 'keychains-accessories', 'sku' => 'KEY-PHOTO-METAL', 'price' => '49.00',
                'title' => ['Porte-clé photo double face', 'ميدالية بصورة على الوجهين'],
                'short' => ['Porte-clé métal avec une photo de chaque côté, impression par sublimation.', 'ميدالية معدنية بصورة على كل وجه، طباعة بالتسامي.'],
                'desc' => ["Plaque métal chromée, impression par sublimation résistante à l'usage quotidien.\nUne photo par face : choisissez deux souvenirs, ou une photo et un texte.", "صفيحة معدنية مكروّمة، طباعة بالتسامي تتحمل الاستعمال اليومي.\nصورة على كل وجه: اختر ذكريين أو صورة ونصاً."],
                'options' => [['Forme', 'الشكل'], null], 'variants' => [['Rectangle', null, '49.00', 3, 4.5], ['Cœur', null, '49.00', 4, 4]],
                'fields' => [$photo(3, 4.5, 'Photo recto', 'الصورة الأمامية'), $photo2(3, 4.5), $text('text', 'Texte (facultatif)', 'نص (اختياري)', false, 25)],
                'tiers' => $giftTiers, 'components' => [], 'proof' => false, 'max' => 300,
            ],
            'phone_case_photo' => [
                'family' => 'gift', 'type' => 'gift_print', 'category' => 'phone-cases', 'sku' => 'CASE-PHOTO', 'price' => '129.00',
                'title' => ['Coque de téléphone personnalisée', 'غلاف هاتف مخصص'],
                'short' => ['Coque souple ou rigide imprimée avec votre photo ou votre collage, pour votre modèle de téléphone.', 'غلاف مرن أو صلب مطبوع بصورتك أو مجموعة صورك، لطراز هاتفك.'],
                'desc' => ["Impression couleur haute définition sur toute la surface arrière.\nIndiquez précisément le modèle de votre téléphone : nous vérifions sa disponibilité avant de lancer l'impression.", "طباعة ملونة عالية الدقة على كامل الوجه الخلفي.\nحدّد طراز هاتفك بدقة: نتحقق من توفره قبل الطباعة."],
                'options' => [['Type', 'النوع'], null], 'variants' => [['Silicone souple', null, '129.00'], ['Rigide brillante', null, '149.00']],
                'fields' => [
                    self::f('select', 'brand', 'Marque', 'العلامة', true, null, ['iPhone', 'Samsung', 'Xiaomi / Redmi', 'Oppo', 'Huawei', 'Autre']),
                    $text('model', 'Modèle exact', 'الطراز بالضبط', true, 40, 'Ex. iPhone 15 Pro, Galaxy A54'),
                    $photo(7.5, 15), $text('text', 'Texte (facultatif)', 'نص (اختياري)', false, 30),
                ],
                'tiers' => [], 'components' => [], 'proof' => true, 'max' => 20,
            ],
            'mousepad_photo' => [
                'family' => 'gift', 'type' => 'gift_print', 'category' => 'desk-gifts', 'sku' => 'MOUSEPAD-PHOTO', 'price' => '79.00',
                'title' => ['Tapis de souris personnalisé', 'لوحة فأرة مخصصة'],
                'short' => ['Tapis de souris antidérapant imprimé avec votre photo, votre logo ou un collage.', 'لوحة فأرة مانعة للانزلاق مطبوعة بصورتك أو شعارك أو مجموعة صور.'],
                'desc' => ["Surface textile lisse pour une glisse précise, base caoutchouc antidérapante.\nAussi en version XXL pour tout le bureau et en série pour les entreprises (logo).", "سطح نسيجي أملس لانزلاق دقيق، قاعدة مطاطية مانعة للانزلاق.\nمتوفر أيضاً بمقاس كبير جداً لكامل المكتب وبكميات للشركات (شعار)."],
                'options' => [['Format', 'المقاس'], null], 'variants' => [['Rectangle 23 × 19 cm', null, '79.00', 23, 19], ['Rond 20 cm', null, '79.00', 20, 20], ['XXL 80 × 30 cm', null, '189.00', 80, 30]],
                'fields' => [$photo(23, 19), $text('text', 'Texte (facultatif)', 'نص (اختياري)', false, 40)],
                'tiers' => $giftTiers, 'components' => [], 'proof' => false, 'max' => 300,
            ],
            'photo_globe' => [
                'family' => 'gift', 'type' => 'gift_other', 'category' => 'photo-gifts', 'sku' => 'GLOBE-PHOTO', 'price' => '149.00',
                'title' => ['Boule souvenir photo', 'كرة تذكارية بالصورة'],
                'short' => ['Boule à neige en verre avec votre photo à l’intérieur et un socle personnalisé.', 'كرة ثلج زجاجية بصورتك في الداخل وقاعدة مخصصة.'],
                'desc' => ["Boule en verre remplie d'eau et de paillettes, photo imprimée et plastifiée à l'intérieur.\nSocle avec prénom ou date gravé. Un souvenir à secouer qui émerveille petits et grands.", "كرة زجاجية مملوءة بالماء واللمعان، صورة مطبوعة ومغلّفة في الداخل.\nقاعدة باسم أو تاريخ منقوش. تذكار يُهزّ ويُبهر الصغار والكبار."],
                'options' => [null, null], 'variants' => [],
                'fields' => [$photo(6, 8), $text('text', 'Texte sur le socle', 'نص على القاعدة', false, 25, 'Ex. Inès · 2026')],
                'tiers' => [[10, 5], [25, 10]], 'components' => [], 'proof' => true, 'max' => 100,
            ],
            'photo_magnets' => [
                'family' => 'gift', 'type' => 'gift_print', 'category' => 'photo-magnets', 'sku' => 'MAGNETS-PHOTO', 'price' => '59.00',
                'title' => ['Magnets photo', 'مغناطيس بالصور'],
                'short' => ['Vos photos en magnets carrés pour le frigo, en lot de 4, 9 ou 12.', 'صورك على مغناطيس مربع للثلاجة، علبة من 4 أو 9 أو 12.'],
                'desc' => ["Magnets souples 6 × 6 cm, impression photo brillante, bords arrondis.\nEnvoyez autant de photos que de magnets (ou une seule, répétée). Joli cadeau de mariage ou de naissance.", "مغناطيس مرن 6 × 6 سم، طباعة صور لامعة، حواف مستديرة.\nأرسل عدد صور يساوي عدد المغناطيس (أو صورة واحدة مكررة). هدية جميلة للأعراس والولادات."],
                'options' => [['Lot', 'العلبة'], null], 'variants' => [['4 magnets', null, '59.00', 6, 6], ['9 magnets', null, '119.00', 6, 6], ['12 magnets', null, '149.00', 6, 6]],
                'fields' => [$photo(6, 6, 'Photo(s)', 'الصورة / الصور'), self::f('textarea', 'note', 'Précisions (facultatif)', 'ملاحظات (اختياري)', false, 200)],
                'tiers' => [[5, 5], [10, 10]], 'components' => [], 'proof' => false, 'max' => 100,
            ],

            // ------------------------------------------------------------------ B. premium wall art
            'portrait_family' => [
                'family' => 'wall', 'type' => 'poster', 'category' => 'custom-portraits', 'sku' => 'PORTRAIT-FAMILY', 'price' => '199.00',
                'title' => ['Portrait de famille illustré', 'بورتريه عائلي مرسوم'],
                'short' => ['Votre famille dessinée à partir de vos photos, avec vos prénoms, imprimée sur papier d’art.', 'عائلتك مرسومة انطلاقاً من صورك مع أسمائكم، مطبوعة على ورق فني.'],
                'desc' => ["Illustration réalisée par notre graphiste à partir de vos photos (une photo de groupe ou plusieurs photos).\nVous recevez la maquette pour validation avant impression. Papier d'art mat 230 g, couleurs durables.", "رسم ينجزه مصممنا انطلاقاً من صورك (صورة جماعية أو عدة صور).\nتتوصل بالنموذج للموافقة قبل الطباعة. ورق فني مطفي 230 غ، ألوان تدوم."],
                'options' => [['Format', 'المقاس'], null], 'variants' => $poster,
                'fields' => [$photo(30, 40, 'Photo de la famille', 'صورة العائلة'), $photo2(30, 40), $text('names', 'Prénoms', 'الأسماء', true, 80, 'Ex. Karim, Salma, Adam & Lina'), $text('title', 'Titre (facultatif)', 'العنوان (اختياري)', false, 40, 'Ex. Famille Alaoui')],
                'tiers' => $wallTiers, 'components' => [], 'proof' => true, 'max' => 10,
            ],
            'portrait_couple_line' => [
                'family' => 'wall', 'type' => 'poster', 'category' => 'custom-portraits', 'sku' => 'PORTRAIT-COUPLE', 'price' => '199.00',
                'title' => ['Portrait de couple « line art »', 'بورتريه زوجين بالخطوط'],
                'short' => ['Votre photo de couple transformée en dessin au trait élégant, avec vos prénoms et une date.', 'صورتكما محوّلة إلى رسم أنيق بالخطوط مع اسميكما وتاريخ.'],
                'desc' => ["Dessin minimaliste au trait réalisé à partir de votre photo, sur fond blanc ou crème.\nAjoutez vos prénoms, la date de votre rencontre ou de votre mariage. Maquette envoyée avant impression.", "رسم بسيط بالخطوط انطلاقاً من صورتكما، على خلفية بيضاء أو كريمية.\nأضيفا اسميكما وتاريخ لقائكما أو زواجكما. نرسل النموذج قبل الطباعة."],
                'options' => [['Format', 'المقاس'], null], 'variants' => $poster,
                'fields' => [$photo(30, 40, 'Photo du couple', 'صورة الزوجين'), $text('names', 'Prénoms', 'الاسمان', true, 40, 'Ex. Yasmine & Omar'), $date('Date importante', 'تاريخ مهم')],
                'tiers' => $wallTiers, 'components' => [], 'proof' => true, 'max' => 10,
            ],
            'poster_baby_birth' => [
                'family' => 'wall', 'type' => 'poster', 'category' => 'personalized-posters', 'sku' => 'POSTER-BIRTH', 'price' => '149.00',
                'title' => ['Affiche de naissance', 'ملصق الولادة'],
                'short' => ['Prénom, date, heure, poids et taille de bébé sur une affiche douce pour sa chambre.', 'اسم الرضيع وتاريخ وساعة الولادة والوزن والطول على ملصق رقيق لغرفته.'],
                'desc' => ["Une affiche souvenir avec toutes les informations de la naissance, en option avec la photo de bébé.\nPapier d'art mat 230 g ; existe en cadre. Le cadeau parfait pour les jeunes parents.", "ملصق تذكاري بكل معلومات الولادة، مع صورة الرضيع اختيارياً.\nورق فني مطفي 230 غ؛ متوفر بإطار. الهدية المثالية للوالدين الجدد."],
                'options' => [['Format', 'المقاس'], null], 'variants' => array_slice($poster, 0, 3),
                'fields' => [
                    $text('name', 'Prénom de bébé', 'اسم الرضيع', true, 30), self::f('date', 'birth_date', 'Date de naissance', 'تاريخ الولادة', true),
                    $text('time', 'Heure', 'الساعة', false, 10, 'Ex. 14:35'), $text('weight', 'Poids', 'الوزن', false, 10, 'Ex. 3,2 kg'), $text('height', 'Taille', 'الطول', false, 10, 'Ex. 50 cm'),
                    $text('city', 'Ville', 'المدينة', false, 30), self::f('photo', 'photo', 'Photo de bébé (facultatif)', 'صورة الرضيع (اختياري)', false, null, [], '0', 15, 15),
                ],
                'tiers' => [], 'components' => [], 'proof' => true, 'max' => 10,
            ],
            'portrait_pet' => [
                'family' => 'wall', 'type' => 'poster', 'category' => 'custom-portraits', 'sku' => 'PORTRAIT-PET', 'price' => '179.00',
                'title' => ['Portrait de votre animal', 'بورتريه حيوانك الأليف'],
                'short' => ['Votre chien ou votre chat illustré façon portrait d’art, avec son nom.', 'كلبك أو قطك مرسوم كبورتريه فني مع اسمه.'],
                'desc' => ["Illustration réalisée à partir de votre photo (bien nette, de face de préférence), style moderne ou royal.\nMaquette envoyée avant impression sur papier d'art.", "رسم انطلاقاً من صورتك (واضحة، ويفضل من الأمام)، بأسلوب عصري أو ملكي.\nنرسل النموذج قبل الطباعة على ورق فني."],
                'options' => [['Format', 'المقاس'], null], 'variants' => array_slice($poster, 0, 3),
                'fields' => [$photo(30, 40, 'Photo de l’animal', 'صورة الحيوان'), $text('name', 'Son nom', 'اسمه', true, 25), self::f('select', 'style', 'Style', 'الأسلوب', true, null, ['Moderne', 'Royal (costume)', 'Aquarelle'])],
                'tiers' => $wallTiers, 'components' => [], 'proof' => true, 'max' => 10,
            ],
            'canvas_family_name' => [
                'family' => 'wall', 'type' => 'canvas', 'category' => 'personalized-posters', 'sku' => 'CANVAS-FAMILY-NAME', 'price' => '299.00',
                'title' => ['Toile nom de famille', 'لوحة اسم العائلة'],
                'short' => ['Le nom de votre famille en grand, avec les prénoms et l’année : une toile pour l’entrée ou le salon.', 'اسم عائلتك بخط كبير مع الأسماء والسنة: لوحة للمدخل أو الصالون.'],
                'desc' => ["Typographie élégante sur toile canvas tendue sur châssis bois, prête à accrocher.\nNom, prénoms des membres et date (« depuis 2015 »).", "خط أنيق على قماش كانفاس مشدود على إطار خشبي، جاهز للتعليق.\nالاسم وأسماء الأفراد والتاريخ («منذ 2015»)."],
                'options' => [['Format', 'المقاس'], null], 'variants' => array_slice($canvas, 0, 3),
                'fields' => [$text('family', 'Nom de famille', 'اسم العائلة', true, 30, 'Ex. BENNANI'), $text('names', 'Prénoms', 'الأسماء', false, 80), $text('since', 'Date / année', 'التاريخ / السنة', false, 20, 'Ex. Depuis 2015')],
                'tiers' => $wallTiers, 'components' => [], 'proof' => true, 'max' => 10,
            ],
            'canvas_wedding' => [
                'family' => 'wall', 'type' => 'canvas', 'category' => 'personalized-posters', 'sku' => 'CANVAS-WEDDING', 'price' => '349.00',
                'title' => ['Toile de mariage personnalisée', 'لوحة زفاف مخصصة'],
                'short' => ['Votre plus belle photo de mariage sur toile, avec vos prénoms et la date.', 'أجمل صورة زفافكما على قماش مع اسميكما والتاريخ.'],
                'desc' => ["Impression photo sur toile canvas, châssis bois, finition bord miroir.\nAjout des prénoms et de la date en lettres dorées ou blanches.", "طباعة صورة على قماش كانفاس، إطار خشبي، تشطيب بحافة مرآة.\nإضافة الاسمين والتاريخ بحروف ذهبية أو بيضاء."],
                'options' => [['Format', 'المقاس'], null], 'variants' => $canvas,
                'fields' => [$photo(40, 60, 'Photo de mariage', 'صورة الزفاف'), $text('names', 'Prénoms', 'الاسمان', true, 40), self::f('date', 'date', 'Date du mariage', 'تاريخ الزفاف', false)],
                'tiers' => [], 'components' => [], 'proof' => true, 'max' => 10,
            ],
            'poster_city_map' => [
                'family' => 'wall', 'type' => 'poster', 'category' => 'personalized-posters', 'sku' => 'POSTER-CITY-MAP', 'price' => '179.00',
                'title' => ['Affiche carte de ville', 'ملصق خريطة مدينة'],
                'short' => ['La carte de la ville qui compte pour vous (rencontre, mariage, naissance), avec un titre.', 'خريطة المدينة التي تعني لك الكثير (لقاء، زفاف، ولادة) مع عنوان.'],
                'desc' => ["Carte minimaliste noir & blanc ou couleur, centrée sur le lieu que vous indiquez.\nTitre et sous-titre personnalisés (coordonnées, date…).", "خريطة بسيطة بالأبيض والأسود أو بالألوان، مركزها المكان الذي تحدده.\nعنوان فرعي مخصص (إحداثيات، تاريخ…)."],
                'options' => [['Format', 'المقاس'], null], 'variants' => array_slice($poster, 0, 3),
                'fields' => [$text('place', 'Ville / lieu exact', 'المدينة / المكان بالضبط', true, 80, 'Ex. Marrakech, Jemaa el-Fna'), $text('title', 'Titre', 'العنوان', false, 30), $text('subtitle', 'Sous-titre', 'عنوان فرعي', false, 50, 'Ex. Là où tout a commencé · 2019'), self::f('select', 'style', 'Style', 'الأسلوب', true, null, ['Noir & blanc', 'Beige', 'Bleu nuit'])],
                'tiers' => $wallTiers, 'components' => [], 'proof' => true, 'max' => 10,
            ],
            'poster_star_map' => [
                'family' => 'wall', 'type' => 'poster', 'category' => 'personalized-posters', 'sku' => 'POSTER-STAR-MAP', 'price' => '179.00',
                'title' => ['Carte des étoiles', 'خريطة النجوم'],
                'short' => ['Le ciel étoilé exact d’une date et d’un lieu qui comptent, avec votre message.', 'السماء المرصعة بالنجوم بالضبط في تاريخ ومكان مهمين، مع رسالتك.'],
                'desc' => ["Nous calculons la position des étoiles et des constellations pour la date, l'heure et le lieu indiqués.\nFond bleu nuit ou noir, message personnalisé.", "نحسب موقع النجوم والكوكبات للتاريخ والساعة والمكان المحدد.\nخلفية زرقاء داكنة أو سوداء، رسالة مخصصة."],
                'options' => [['Format', 'المقاس'], null], 'variants' => array_slice($poster, 0, 3),
                'fields' => [self::f('date', 'date', 'Date', 'التاريخ', true), $text('time', 'Heure (facultatif)', 'الساعة (اختياري)', false, 10, 'Ex. 21:30'), $text('place', 'Lieu', 'المكان', true, 60, 'Ex. Casablanca'), $message(false, 120)],
                'tiers' => $wallTiers, 'components' => [], 'proof' => true, 'max' => 10,
            ],
            'portrait_anime' => [
                'family' => 'wall', 'type' => 'poster', 'category' => 'custom-portraits', 'sku' => 'PORTRAIT-ANIME', 'price' => '199.00',
                'title' => ['Portrait style manga', 'بورتريه بأسلوب المانغا'],
                'short' => ['Vous ou vos enfants dessinés en personnage de manga, en affiche personnalisée.', 'أنت أو أطفالك مرسومون كشخصية مانغا على ملصق مخصص.'],
                'desc' => ["Illustration originale de notre graphiste dans un style manga / anime, à partir de votre photo.\nFond et texte au choix. Maquette envoyée avant impression.", "رسم أصلي من مصممنا بأسلوب المانغا / الأنمي انطلاقاً من صورتك.\nالخلفية والنص حسب الاختيار. نرسل النموذج قبل الطباعة."],
                'options' => [['Format', 'المقاس'], null], 'variants' => array_slice($poster, 0, 3),
                'fields' => [$photo(30, 40), $text('title', 'Texte / prénom', 'النص / الاسم', false, 30), self::f('textarea', 'note', 'Idées pour le décor (facultatif)', 'أفكار للخلفية (اختياري)', false, 200)],
                'tiers' => $wallTiers, 'components' => [], 'proof' => true, 'max' => 10,
            ],
            'poster_car' => [
                'family' => 'wall', 'type' => 'poster', 'category' => 'personalized-posters', 'sku' => 'POSTER-CAR', 'price' => '179.00',
                'title' => ['Affiche voiture personnalisée', 'ملصق سيارة مخصص'],
                'short' => ['Votre voiture en affiche design, avec sa plaque ou son nom.', 'سيارتك على ملصق بتصميم أنيق مع لوحتها أو اسمها.'],
                'desc' => ["Illustration de votre voiture (photo de profil ou de 3/4) sur fond épuré, avec la marque, le modèle et l'année.\nUn cadeau original pour les passionnés.", "رسم لسيارتك (صورة جانبية أو 3/4) على خلفية بسيطة، مع العلامة والطراز والسنة.\nهدية مميزة لعشاق السيارات."],
                'options' => [['Format', 'المقاس'], null], 'variants' => array_slice($poster, 0, 3),
                'fields' => [$photo(40, 30, 'Photo de la voiture', 'صورة السيارة'), $text('model', 'Marque, modèle et année', 'العلامة والطراز والسنة', true, 50, 'Ex. Golf 7 GTI · 2018'), $text('plate', 'Texte / plaque (facultatif)', 'نص / لوحة (اختياري)', false, 20)],
                'tiers' => $wallTiers, 'components' => [], 'proof' => true, 'max' => 10,
            ],

            // ------------------------------------------------------------------ C. creative & modern
            'led_photo_round' => [
                'family' => 'laser', 'type' => 'laser_cut', 'category' => 'acrylic-led-lamps', 'sku' => 'LED-PHOTO-ROUND', 'price' => '269.00',
                'title' => ['Lampe LED photo', 'مصباح LED بالصورة'],
                'short' => ['Votre photo imprimée sur acrylique, éclairée par un socle en bois LED : une veilleuse souvenir.', 'صورتك مطبوعة على الأكريليك ومضاءة بقاعدة خشبية LED: مصباح ليلي تذكاري.'],
                'desc' => ["Acrylique 4 mm imprimé en couleur, découpé au laser (rond ou cœur), socle en bois avec LED blanche chaude (USB).\nPrénoms et date gravés sous la photo.", "أكريليك 4 مم مطبوع بالألوان ومقصوص بالليزر (دائري أو قلب)، قاعدة خشبية بإضاءة LED دافئة (USB).\nالأسماء والتاريخ منقوشة تحت الصورة."],
                'options' => [['Forme', 'الشكل'], null], 'variants' => [['Rond 15 cm', null, '269.00', 15, 18], ['Cœur 15 cm', null, '269.00', 15, 18], ['Rond 20 cm', null, '329.00', 20, 23]],
                'fields' => [$photo(15, 15), $text('names', 'Prénoms', 'الأسماء', false, 30), self::f('date', 'date', 'Date (facultatif)', 'التاريخ (اختياري)', false)],
                'tiers' => [[10, 5], [25, 10]], 'components' => [['ACRYL-CLEAR3-4040', 0.03]], 'proof' => true, 'max' => 50,
            ],
            'plaque_spotify' => [
                'family' => 'laser', 'type' => 'laser_cut', 'category' => 'acrylic-led-lamps', 'sku' => 'PLAQUE-SPOTIFY', 'price' => '199.00',
                'title' => ['Plaque chanson (style lecteur musical)', 'لوحة الأغنية (بأسلوب مشغّل الموسيقى)'],
                'short' => ['Votre photo, le titre et l’artiste de « votre » chanson sur une plaque acrylique avec support.', 'صورتك وعنوان أغنيتكما واسم الفنان على لوحة أكريليك مع حامل.'],
                'desc' => ["Plaque en acrylique transparent imprimée façon écran de lecteur musical (photo, titre, artiste, barre de lecture).\nAvec le lien de la chanson, nous ajoutons son code à scanner lorsqu'il est disponible.", "لوحة من الأكريليك الشفاف مطبوعة على شكل شاشة مشغّل موسيقى (صورة، عنوان، فنان، شريط التشغيل).\nمع رابط الأغنية، نضيف رمزها القابل للمسح عند توفره."],
                'options' => [['Format', 'المقاس'], null], 'variants' => [['15 × 20 cm', null, '199.00', 15, 20], ['20 × 30 cm', null, '279.00', 20, 30]],
                'fields' => [$photo(15, 15), $text('song', 'Titre de la chanson', 'عنوان الأغنية', true, 50), $text('artist', 'Artiste', 'الفنان', true, 40), $text('link', 'Lien de la chanson (facultatif)', 'رابط الأغنية (اختياري)', false, 200)],
                'tiers' => [[10, 5], [25, 10]], 'components' => [['ACRYL-CLEAR3-4040', 0.05]], 'proof' => true, 'max' => 50,
            ],
            'plaque_wood_name' => [
                'family' => 'laser', 'type' => 'laser_engraving', 'category' => 'name-signs', 'sku' => 'PLAQUE-WOOD-NAME', 'price' => '149.00',
                'title' => ['Plaque bois gravée personnalisée', 'لوحة خشبية منقوشة مخصصة'],
                'short' => ['Une plaque en bois gravée : « La cuisine de Mamie », nom de la maison, message…', 'لوحة خشبية منقوشة: «مطبخ الجدة»، اسم البيت، رسالة…'],
                'desc' => ["Bois massif ou contreplaqué gravé au laser CO2, finition huilée, crochet d'accroche inclus.\nVotre texte, une date et un petit motif au choix.", "خشب طبيعي أو كونتربلاكي منقوش بليزر CO2، تشطيب بالزيت، خطاف تعليق مرفق.\nنصك وتاريخ وزخرفة صغيرة حسب الاختيار."],
                'options' => [['Format', 'المقاس'], null], 'variants' => [['30 × 10 cm', null, '149.00', 30, 10], ['40 × 15 cm', null, '199.00', 38, 15]],
                'fields' => [$text('text', 'Texte principal', 'النص الرئيسي', true, 40, 'Ex. La cuisine de Mamie'), $text('subtext', 'Petite ligne (facultatif)', 'سطر صغير (اختياري)', false, 40, 'Ex. Depuis 1975'), self::f('font', 'font', 'Police', 'نوع الخط', false)],
                'tiers' => [[10, 10], [25, 15]], 'components' => [], 'proof' => true, 'max' => 50,
            ],
            'acrylic_photo_block' => [
                'family' => 'gift', 'type' => 'gift_other', 'category' => 'photo-gifts', 'sku' => 'ACRYL-PHOTO-BLOCK', 'price' => '189.00',
                'title' => ['Photo sur bloc acrylique', 'صورة على كتلة أكريليك'],
                'short' => ['Votre photo imprimée dans un bloc d’acrylique épais qui tient debout seul.', 'صورتك مطبوعة داخل كتلة أكريليك سميكة تقف وحدها.'],
                'desc' => ["Bloc acrylique 15 mm aux bords polis, impression couleur au dos : effet de profondeur lumineux.\nPrénoms ou date en option.", "كتلة أكريليك 15 مم بحواف مصقولة، طباعة ملونة على الخلف: تأثير عمق مضيء.\nالأسماء أو التاريخ اختيارياً."],
                'options' => [['Format', 'المقاس'], null], 'variants' => [['10 × 15 cm', null, '189.00', 10, 15], ['15 × 20 cm', null, '249.00', 15, 20]],
                'fields' => [$photo(10, 15), $text('text', 'Texte (facultatif)', 'نص (اختياري)', false, 40)],
                'tiers' => [[10, 5], [25, 10]], 'components' => [], 'proof' => true, 'max' => 50,
            ],
            'neon_custom' => [
                'family' => 'gift', 'type' => 'gift_other', 'category' => 'neon-lights', 'sku' => 'NEON-CUSTOM', 'price' => '590.00',
                'title' => ['Néon LED personnalisé', 'نيون LED مخصص'],
                'short' => ['Votre prénom ou votre phrase en néon LED, pour une chambre, un mariage ou une boutique.', 'اسمك أو عبارتك بنيون LED، للغرفة أو الزفاف أو المحل.'],
                'desc' => ["Néon LED souple monté sur plaque acrylique transparente découpée, faible consommation, adaptateur inclus.\nCouleur et police au choix ; maquette envoyée avant fabrication.", "نيون LED مرن مثبت على لوحة أكريليك شفافة مقصوصة، استهلاك منخفض، محوّل مرفق.\nاللون والخط حسب الاختيار؛ نرسل النموذج قبل التصنيع."],
                'options' => [['Largeur', 'العرض'], null], 'variants' => [['40 cm', null, '590.00', 40, 15], ['60 cm', null, '790.00', 60, 20], ['80 cm', null, '990.00', 80, 25]],
                'fields' => [$text('text', 'Texte du néon', 'نص النيون', true, 25, 'Ex. Brooklyn'), self::f('select', 'color', 'Couleur', 'اللون', true, null, ['Blanc chaud', 'Rose', 'Bleu', 'Rouge', 'Vert', 'Jaune']), self::f('font', 'font', 'Police', 'نوع الخط', false)],
                'tiers' => [], 'components' => [], 'proof' => true, 'max' => 10,
            ],
            'name_3d_decor' => [
                'family' => 'laser', 'type' => 'laser_cut', 'category' => 'name-signs', 'sku' => 'NAME-3D-DECOR', 'price' => '179.00',
                'title' => ['Prénom 3D décoratif', 'اسم ثلاثي الأبعاد للديكور'],
                'short' => ['Un prénom en relief, découpé au laser et peint, pour la chambre d’enfant.', 'اسم بارز مقصوص بالليزر ومطلي، لغرفة الطفل.'],
                'desc' => ["Découpe laser en couches (MDF peint ou acrylique) pour un effet 3D, à poser ou à fixer au mur.\nDeux couleurs au choix.", "قص بالليزر على طبقات (MDF مطلي أو أكريليك) لتأثير ثلاثي الأبعاد، يوضع أو يُثبّت على الحائط.\nلونان حسب الاختيار."],
                'options' => [['Largeur', 'العرض'], null], 'variants' => [['30 cm', null, '179.00', 30, 12], ['40 cm', null, '229.00', 38, 15]],
                'fields' => [$text('name', 'Prénom', 'الاسم', true, 12), $text('colors', 'Couleurs', 'الألوان', true, 40, 'Ex. Rose poudré et blanc')],
                'tiers' => [], 'components' => [], 'proof' => true, 'max' => 20,
            ],

            // ------------------------------------------------------------------ D. gift boxes for occasions
            'box_anniversary' => $box('anniversary', 'Coffret anniversaire de couple', 'علبة ذكرى الزواج', 'Un coffret pour fêter vos années ensemble : souvenirs personnalisés et message.', 'علبة للاحتفال بسنواتكما معاً: تذكارات مخصصة ورسالة.', 'Essentiel : mug photo + carte message. Premium : mug, lampe photo et bougie.', 'الأساسية: كوب بالصورة + بطاقة رسالة. المميزة: كوب ومصباح بالصورة وشمعة.'),
            'box_wedding' => $box('wedding', 'Coffret mariage', 'علبة الزفاف', 'Le cadeau des mariés : souvenirs gravés à leurs prénoms et date.', 'هدية العروسين: تذكارات منقوشة باسميهما والتاريخ.', 'Essentiel : cadre photo gravé + carte. Premium : cadre, toile 30 × 40 et deux mugs.', 'الأساسية: إطار منقوش + بطاقة. المميزة: إطار ولوحة 30 × 40 وكوبان.'),
            'box_mother' => $box('mother', 'Coffret fête des mères', 'علبة عيد الأم', 'Pour maman : mug, coussin ou plaque avec vos photos et vos mots.', 'لأمي: كوب أو وسادة أو لوحة بصوركم وكلماتكم.', 'Essentiel : mug photo + carte. Premium : mug, coussin photo et plaque bois gravée.', 'الأساسية: كوب بالصورة + بطاقة. المميزة: كوب ووسادة بالصورة ولوحة خشب منقوشة.'),
            'box_graduation' => $box('graduation', 'Coffret diplôme', 'علبة التخرج', 'Félicitez le diplômé avec des souvenirs à son nom.', 'هنّئ الخريج بتذكارات تحمل اسمه.', 'Essentiel : cadre photo + carte. Premium : cadre, carnet gravé et gourde personnalisée.', 'الأساسية: إطار بالصورة + بطاقة. المميزة: إطار ودفتر منقوش وقنينة مخصصة.'),
            'box_baby' => $box('baby', 'Coffret naissance', 'علبة الولادة', 'Bienvenue bébé : affiche de naissance et souvenirs à son prénom.', 'مرحباً بالرضيع: ملصق ولادة وتذكارات باسمه.', 'Essentiel : affiche de naissance A4 + carte. Premium : affiche, prénom 3D et boule souvenir photo.', 'الأساسية: ملصق ولادة A4 + بطاقة. المميزة: ملصق واسم ثلاثي الأبعاد وكرة تذكارية بالصورة.'),
            'box_birthday' => $box('birthday', 'Coffret anniversaire', 'علبة عيد الميلاد', 'Un coffret d’anniversaire personnalisé, prêt à offrir.', 'علبة عيد ميلاد مخصصة، جاهزة للإهداء.', 'Essentiel : mug photo + porte-clé photo. Premium : mug, coussin photo, porte-clé et carte.', 'الأساسية: كوب بالصورة + ميدالية بالصورة. المميزة: كوب ووسادة بالصورة وميدالية وبطاقة.'),
        ];
    }
}
