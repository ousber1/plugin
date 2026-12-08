<?php

declare(strict_types=1);

namespace App\Services\Catalog;

/**
 * "Linge brodé & lampes LED" pack (v3.4): embroidered bathrobes and towels, LED photo lamps and night-lights —
 * the personalised gifts that sell well for couples, weddings, births and birthdays.
 *
 * Same format as ProductTemplates::all(). Each product is created HIDDEN with suggested prices for the Moroccan
 * market (to check against the owner's own costs), with original illustrations drawn by TemplateArt ("art") and a
 * short presentation video when the clip ships with the application ("video"). The owner replaces them with photos
 * and films of his own production, then activates the products.
 */
final class HomeGiftCatalog
{
    /** [slug, FR, AR, parent slug] */
    public const CATEGORIES = [
        ['embroidered-bath', 'Peignoirs & linge brodé', 'برانس ومناشف مطرزة', 'personalized-gifts'],
        ['photo-led-lamps', 'Lampes & veilleuses LED photo', 'مصابيح وأضواء ليلية LED بالصور', 'personalized-gifts'],
    ];

    public const GROUPS = [
        'bath' => ['robe_couple_set', 'robe_hooded_terry', 'robe_kids_hooded', 'robe_satin_bride', 'towel_set_embroidered', 'box_spa'],
        'led' => ['led_photo_night', 'led_moon_photo', 'led_heart_her', 'led_name_night', 'led_lightbox_photo', 'led_crystal_3d'],
    ];

    public const TAGS = [
        'robe_couple_set' => [['couple', 'femme', 'mari'], ['mariage', 'saint-valentin', 'anniversaire', 'noel']],
        'robe_hooded_terry' => [['femme', 'mari', 'maman', 'papa', 'grand-pere'], ['anniversaire', 'fete-des-meres', 'fete-des-peres', 'noel', 'fete-des-grands-peres']],
        'robe_kids_hooded' => [['enfants', 'bebe'], ['anniversaire', 'naissance', 'bapteme', 'aid', 'noel']],
        'robe_satin_bride' => [['femme', 'amis'], ['mariage']],
        'towel_set_embroidered' => [['couple', 'maman', 'grand-mere'], ['mariage', 'cremaillere', 'fete-des-meres', 'fete-des-grands-meres']],
        'box_spa' => [['femme', 'maman', 'amis'], ['fete-des-meres', 'anniversaire', 'merci']],
        'led_photo_night' => [['couple', 'femme', 'mari', 'maman'], ['saint-valentin', 'anniversaire', 'mariage', 'relation-a-distance', 'noel']],
        'led_moon_photo' => [['couple', 'femme', 'enfants'], ['saint-valentin', 'anniversaire', 'relation-a-distance', 'noel']],
        'led_heart_her' => [['femme', 'maman', 'couple'], ['saint-valentin', 'fete-des-meres', 'anniversaire', 'relation-a-distance']],
        'led_name_night' => [['enfants', 'bebe'], ['naissance', 'bapteme', 'anniversaire']],
        'led_lightbox_photo' => [['couple', 'amis', 'maman', 'papa'], ['anniversaire', 'mariage', 'merci']],
        'led_crystal_3d' => [['couple', 'grand-mere', 'grand-pere', 'maman'], ['mariage', 'anniversaire', 'fete-des-meres', 'fete-des-grands-meres', 'fete-des-grands-peres']],
    ];

    /** Thread colours offered on embroidered products (the first word is read by the live preview). */
    public const THREAD_CHOICES = ['Or', 'Argent', 'Blanc', 'Noir', 'Marine', 'Rose', 'Bordeaux'];

    public const LED_CHOICES = ['Blanc chaud', 'Rose', 'Bleu', 'Violet', 'Vert', 'Rouge', '7 couleurs (télécommande)'];

    private static function f(string $type, string $key, string $fr, string $ar, bool $req = false, ?int $max = null, array $choices = [], string $price = '0', ?float $pw = null, ?float $ph = null, string $ph_fr = ''): array
    {
        return compact('type', 'key', 'fr', 'ar', 'req', 'max', 'choices', 'price', 'pw', 'ph', 'ph_fr');
    }

    /** Every combination of two option lists: [[label1, label2, price], …]; $extra adds to the price of a label. */
    private static function grid(array $first, array $second, string $base, array $extra = []): array
    {
        $out = [];
        foreach ($first as $a) {
            foreach ($second as $b) {
                $out[] = [$a, $b, number_format((float) $base + (float) ($extra[$a] ?? 0) + (float) ($extra[$b] ?? 0), 2, '.', '')];
            }
        }
        return $out;
    }

    /** @return array<string,array<string,mixed>> */
    public static function templates(): array
    {
        $thread = self::f('select', 'color', 'Couleur du fil', 'لون الخيط', true, null, self::THREAD_CHOICES);
        $photo = fn (float $w, float $h, string $fr = 'Votre photo', string $ar = 'صورتك') => self::f('photo', 'photo', $fr, $ar, true, null, [], '0', $w, $h);
        $text = fn (string $key, string $fr, string $ar, bool $req, int $max, string $ph = '') => self::f('text', $key, $fr, $ar, $req, $max, [], '0', null, null, $ph);
        $robeCare = "Lavage à 40 °C, la broderie ne déteint pas et ne s'abîme pas au sèche-linge.";
        $robeCareAr = 'غسل على 40 درجة، التطريز لا يبهت ولا يتلف في المجفف.';
        $ledCare = 'Alimentation USB (câble fourni) ; fonctionne aussi sur une prise murale avec un adaptateur USB classique.';
        $ledCareAr = 'تغذية عبر USB (الكابل مرفق)؛ يعمل أيضاً على مقبس حائطي بمحوّل USB عادي.';
        $sizes = ['S/M', 'L/XL', 'XXL'];
        $robeColors = ['Blanc', 'Gris perle', 'Bleu marine'];

        return [
            // ------------------------------------------------------------------ peignoirs & linge brodé
            'robe_couple_set' => [
                'family' => 'gift', 'type' => 'textile', 'category' => 'embroidered-bath', 'sku' => 'ROBE-COUPLE', 'price' => '799.00',
                'title' => ['Coffret 2 peignoirs brodés pour couple', 'طقم برنسين مطرزين للزوجين'],
                'short' => ['Deux peignoirs assortis brodés à vos prénoms, livrés dans un coffret : le cadeau de mariage qui sert tous les jours.', 'برنسان متناسقان مطرزان باسميكما، في علبة هدية: هدية زواج تُستعمل كل يوم.'],
                'desc' => ["Deux peignoirs doux et absorbants, brodés sur la poitrine avec le prénom (ou le mot) de votre choix, et en option une date sous le prénom.\nChaque peignoir a sa taille. Choisissez la couleur du fil : or, argent, blanc, noir…\nLivrés pliés dans un coffret, avec une maquette de la broderie envoyée sur WhatsApp avant fabrication.\n" . $robeCare, "برنسان ناعمان وماصّان، مطرزان على الصدر بالاسم (أو الكلمة) التي تختارونها، ومع تاريخ تحت الاسم اختيارياً.\nلكل برنس مقاسه. اختاروا لون الخيط: ذهبي، فضي، أبيض، أسود…\nيُسلَّمان مطويين في علبة، مع نموذج للتطريز يُرسل عبر واتساب قبل الإنجاز.\n" . $robeCareAr],
                'highlights' => ["Brodés à vos prénoms\nUne taille par peignoir\nCoffret cadeau inclus\nMaquette avant fabrication", "مطرزان باسميكما\nمقاس لكل برنس\nعلبة هدية مرفقة\nنموذج قبل الإنجاز"],
                'options' => [['Matière', 'الخامة'], null],
                'variants' => [['Éponge coton 400 g', null, '799.00'], ['Gaufré nid d’abeille', null, '749.00'], ['Satin léger', null, '599.00']],
                'fields' => [
                    $text('name_1', 'Prénom — peignoir 1', 'الاسم — البرنس 1', true, 14, 'Ex. Omar'),
                    $text('name_2', 'Prénom — peignoir 2', 'الاسم — البرنس 2', true, 14, 'Ex. Salma'),
                    self::f('select', 'size_1', 'Taille — peignoir 1', 'المقاس — البرنس 1', true, null, $sizes),
                    self::f('select', 'size_2', 'Taille — peignoir 2', 'المقاس — البرنس 2', true, null, $sizes),
                    $thread,
                    self::f('date', 'date', 'Date brodée sous les prénoms (facultatif)', 'تاريخ مطرز تحت الاسمين (اختياري)'),
                ],
                'tiers' => [], 'components' => [], 'proof' => true, 'max' => 10,
                'art' => [
                    ['robe_couple', ['text' => 'Omar', 'text2' => 'Salma', 'subtext' => '12.06.2026'], 1, .5, .5],
                    ['robe_couple', ['text' => 'Adam', 'text2' => 'Inès', 'color' => 'F6F3EE', 'color2' => 'C9CBD0', 'thread' => '233257', 'waffle' => true], 1, .5, .5],
                    ['robe_couple', ['text' => 'Omar', 'text2' => 'Salma', 'subtext' => '12.06.2026'], 2.4, .73, .5],
                ],
                'video' => ['robe_couple', ['text' => 'Omar', 'text2' => 'Salma', 'subtext' => '12.06.2026'], 'Brodés à vos prénoms'],
            ],
            'robe_hooded_terry' => [
                'family' => 'gift', 'type' => 'textile', 'category' => 'embroidered-bath', 'sku' => 'ROBE-HOODED', 'price' => '399.00',
                'title' => ['Peignoir éponge à capuche brodé', 'برنس إسفنجي بقلنسوة مطرز'],
                'short' => ['Peignoir en éponge épaisse avec capuche, brodé à votre prénom sur la poitrine ou en grand dans le dos.', 'برنس من الإسفنج السميك بقلنسوة، مطرز باسمك على الصدر أو بحروف كبيرة على الظهر.'],
                'desc' => ["Éponge de coton 400 g/m², capuche doublée, deux poches et ceinture.\nBroderie du prénom sur la poitrine (côté cœur) ; ajoutez un texte en grandes lettres dans le dos pour un cadeau qui se remarque.\n" . $robeCare, "إسفنج قطني 400 غ/م²، قلنسوة مبطنة، جيبان وحزام.\nتطريز الاسم على الصدر (جهة القلب)؛ أضف نصاً بحروف كبيرة على الظهر لهدية لافتة.\n" . $robeCareAr],
                'highlights' => ["Éponge épaisse 400 g/m²\nCapuche doublée\nPrénom brodé sur la poitrine\nTexte au dos en option", "إسفنج سميك 400 غ/م²\nقلنسوة مبطنة\nالاسم مطرز على الصدر\nنص على الظهر اختيارياً"],
                'options' => [['Taille', 'المقاس'], ['Couleur', 'اللون']],
                'variants' => self::grid($sizes, $robeColors, '399.00', ['XXL' => 30]),
                'fields' => [
                    $text('name', 'Prénom brodé', 'الاسم المطرز', true, 14, 'Ex. Yasmine'),
                    $thread,
                    self::f('text', 'back', 'Texte au dos (facultatif, + 40 DH)', 'نص على الظهر (اختياري، + 40 درهم)', false, 18, [], '40', null, null, 'Ex. Queen'),
                ],
                'tiers' => [[3, 5], [6, 10]], 'components' => [], 'proof' => true, 'max' => 30,
                'art' => [
                    ['robe_hooded', ['text' => 'Yasmine', 'color' => 'C9CBD0'], 1, .5, .5],
                    ['robe_hooded', ['text' => 'Karim', 'color' => '2E3B5B', 'thread' => 'C9A14A'], 1, .5, .5],
                    ['robe_hooded', ['text' => 'Yasmine', 'color' => 'F6F3EE'], 2.4, .63, .42],
                ],
                'video' => ['robe_hooded', ['text' => 'Yasmine', 'color' => 'C9CBD0'], 'Votre prénom brodé'],
            ],
            'robe_kids_hooded' => [
                'family' => 'gift', 'type' => 'textile', 'category' => 'embroidered-bath', 'sku' => 'ROBE-KIDS', 'price' => '249.00',
                'title' => ['Peignoir enfant à capuche brodé', 'برنس أطفال بقلنسوة مطرز'],
                'short' => ['Le peignoir de bain de votre enfant, à son prénom, avec une capuche à oreilles d’ourson en option.', 'برنس الحمام لطفلك باسمه، مع قلنسوة بأذني دبدوب اختيارياً.'],
                'desc' => ["Éponge de coton douce pour la peau des enfants, capuche, poches et ceinture cousue (elle ne se perd pas).\nPrénom brodé sur la poitrine, motif au choix sur la capuche. Idéal pour le hammam, la piscine ou un cadeau de l'Aïd.\n" . $robeCare, "إسفنج قطني ناعم لبشرة الأطفال، قلنسوة، جيوب وحزام مخيط (لا يضيع).\nالاسم مطرز على الصدر، وزخرفة حسب الاختيار على القلنسوة. مثالي للحمام أو المسبح أو كهدية العيد.\n" . $robeCareAr],
                'highlights' => ["Prénom brodé\nOreilles d’ourson en option\nCeinture cousue\nDe 2 à 13 ans", "الاسم مطرز\nأذنا دبدوب اختيارياً\nحزام مخيط\nمن 2 إلى 13 سنة"],
                'options' => [['Âge', 'العمر'], ['Couleur', 'اللون']],
                'variants' => self::grid(['2–4 ans', '5–7 ans', '8–10 ans', '11–13 ans'], ['Rose', 'Bleu ciel', 'Blanc'], '249.00', ['8–10 ans' => 20, '11–13 ans' => 40]),
                'fields' => [
                    $text('name', 'Prénom de l’enfant', 'اسم الطفل', true, 12, 'Ex. Adam'),
                    $thread,
                    self::f('select', 'motif', 'Motif sur la capuche', 'الزخرفة على القلنسوة', false, null, ['Sans motif', 'Oreilles d’ourson', 'Couronne', 'Étoile', 'Nuage']),
                ],
                'tiers' => [[2, 5], [4, 10]], 'components' => [], 'proof' => true, 'max' => 20,
                'art' => [
                    ['robe_kids', ['text' => 'Adam', 'color' => 'A9CFEA', 'thread' => 'FFFFFF'], 1, .5, .5],
                    ['robe_kids', ['text' => 'Lina', 'color' => 'F2C1CC', 'thread' => 'FFFFFF'], 1, .5, .5],
                    ['robe_kids', ['text' => 'Adam', 'color' => 'A9CFEA', 'thread' => 'FFFFFF'], 2.3, .6, .44],
                ],
                'video' => ['robe_kids', ['text' => 'Lina', 'color' => 'F2C1CC', 'thread' => 'FFFFFF'], 'À son prénom'],
            ],
            'robe_satin_bride' => [
                'family' => 'gift', 'type' => 'textile', 'category' => 'embroidered-bath', 'sku' => 'ROBE-SATIN', 'price' => '279.00',
                'title' => ['Peignoir satin brodé — mariée & henné', 'روب ساتان مطرز — العروس والحناء'],
                'short' => ['Kimono en satin brodé (« Mariée », prénom…) pour la préparation, le henné et les photos avec les amies.', 'كيمونو ساتان مطرز («العروس»، الاسم…) للتحضير والحناء والصور مع الصديقات.'],
                'desc' => ["Satin fluide et léger, manches kimono, ceinture assortie.\nBroderie sur la poitrine et, en option, un texte au dos. Tarif dégressif pour équiper la mariée et ses amies (lot de 3, 6 ou 10).\nLavage délicat à 30 °C.", "ساتان خفيف ومنساب، أكمام كيمونو، حزام متناسق.\nتطريز على الصدر ونص على الظهر اختيارياً. ثمن متناقص لتجهيز العروس وصديقاتها (3 أو 6 أو 10 قطع).\nغسل لطيف على 30 درجة."],
                'highlights' => ["Satin fluide\nBrodé à votre texte\nPrix dégressif dès 3 pièces\nParfait pour le henné", "ساتان منساب\nمطرز بنصك\nثمن متناقص ابتداءً من 3 قطع\nمثالي ليوم الحناء"],
                'options' => [['Taille', 'المقاس'], ['Couleur', 'اللون']],
                'variants' => self::grid($sizes, ['Blanc', 'Rose poudré', 'Champagne'], '279.00', ['XXL' => 20]),
                'fields' => [
                    $text('name', 'Texte brodé (prénom, « Mariée »…)', 'النص المطرز (الاسم، «العروس»…)', true, 14, 'Ex. Mariée'),
                    $thread,
                    self::f('text', 'back', 'Texte au dos (facultatif, + 30 DH)', 'نص على الظهر (اختياري، + 30 درهم)', false, 20, [], '30', null, null, 'Ex. Team Salma'),
                ],
                'tiers' => [[3, 5], [6, 10], [10, 15]], 'components' => [], 'proof' => true, 'max' => 30,
                'art' => [
                    ['robe_satin', ['text' => 'Mariée', 'color' => 'EBC3C3', 'thread' => 'FFFFFF'], 1, .5, .5],
                    ['robe_satin', ['text' => 'Salma', 'color' => 'F6F3EE', 'thread' => 'C9A14A'], 1, .5, .5],
                    ['robe_satin', ['text' => 'Mariée', 'color' => 'E9D5B0', 'thread' => 'FFFFFF'], 2.3, .63, .42],
                ],
                'video' => ['robe_satin', ['text' => 'Mariée', 'color' => 'EBC3C3', 'thread' => 'FFFFFF'], 'Brodé pour le grand jour'],
            ],
            'towel_set_embroidered' => [
                'family' => 'gift', 'type' => 'textile', 'category' => 'embroidered-bath', 'sku' => 'TOWEL-SET', 'price' => '299.00',
                'title' => ['Parure de serviettes brodées', 'طقم مناشف مطرزة'],
                'short' => ['Serviettes en éponge épaisse brodées à votre prénom ou à vos initiales : cadeau de mariage ou de crémaillère.', 'مناشف إسفنجية سميكة مطرزة باسمك أو بأحرفك الأولى: هدية زواج أو سكن جديد.'],
                'desc' => ["Éponge de coton 500 g/m², bordure tissée, broderie au-dessus de la bordure.\nDuo (serviette invité + serviette de bain), trio ou grand drap de bain. Choisissez la couleur des serviettes et celle du fil.\n" . $robeCare, "إسفنج قطني 500 غ/م²، حاشية منسوجة، تطريز فوق الحاشية.\nثنائي (منشفة ضيف + منشفة حمام)، ثلاثي أو منشفة حمام كبيرة. اختر لون المناشف ولون الخيط.\n" . $robeCareAr],
                'highlights' => ["Éponge 500 g/m²\nPrénom ou initiales brodés\nDuo, trio ou drap de bain\nEmballage cadeau possible", "إسفنج 500 غ/م²\nالاسم أو الأحرف الأولى مطرزة\nثنائي أو ثلاثي أو منشفة حمام كبيرة\nتغليف هدية ممكن"],
                'options' => [['Parure', 'الطقم'], null],
                'variants' => [['Duo (invité + bain)', null, '249.00'], ['Trio (invité, mains, bain)', null, '349.00'], ['Drap de bain 100 × 150 cm', null, '229.00']],
                'fields' => [
                    $text('name', 'Prénom ou initiales', 'الاسم أو الأحرف الأولى', true, 14, 'Ex. Lina ou S & O'),
                    $thread,
                    self::f('select', 'towel_color', 'Couleur des serviettes', 'لون المناشف', true, null, ['Blanc', 'Gris', 'Beige', 'Sauge', 'Bleu marine']),
                ],
                'tiers' => [[3, 5], [6, 10]], 'components' => [], 'proof' => false, 'max' => 30,
                'art' => [
                    ['towels', ['text' => 'Lina', 'color' => 'F6F3EE', 'color2' => 'DCCBB0'], 1, .5, .5],
                    ['towels', ['text' => 'S & O', 'color' => 'B5C4AE', 'color2' => 'F6F3EE', 'thread' => 'FFFFFF'], 1, .5, .5],
                ],
                'video' => ['towels', ['text' => 'Lina', 'color' => 'F6F3EE', 'color2' => 'DCCBB0'], 'Brodées à votre nom'],
            ],
            'box_spa' => [
                'family' => 'gift', 'type' => 'gift_other', 'category' => 'embroidered-bath', 'sku' => 'BOX-SPA', 'price' => '449.00',
                'title' => ['Coffret spa personnalisé', 'علبة سبا مخصصة'],
                'short' => ['Un coffret bien-être prêt à offrir : peignoir brodé à son prénom, serviette et bougie parfumée.', 'علبة عناية جاهزة للإهداء: برنس مطرز باسمها ومنشفة وشمعة معطرة.'],
                'desc' => ["Essentiel : peignoir brodé + bougie parfumée.\nPremium : peignoir brodé, serviette assortie, chaussons, bougie et carte avec votre message.\nLe coffret est préparé et emballé dans notre atelier, prêt à offrir.", "الأساسية: برنس مطرز + شمعة معطرة.\nالمميزة: برنس مطرز ومنشفة متناسقة وخف وشمعة وبطاقة برسالتك.\nتُحضَّر العلبة وتُغلَّف في ورشتنا، جاهزة للإهداء."],
                'highlights' => ["Peignoir brodé à son prénom\nBougie parfumée\nCarte avec votre message\nPrêt à offrir", "برنس مطرز باسمها\nشمعة معطرة\nبطاقة برسالتك\nجاهزة للإهداء"],
                'options' => [['Coffret', 'العلبة'], null],
                'variants' => [['Essentiel', null, '449.00'], ['Premium', null, '649.00']],
                'fields' => [
                    $text('name', 'Prénom brodé', 'الاسم المطرز', true, 14, 'Ex. Salma'),
                    $thread,
                    self::f('select', 'size', 'Taille du peignoir', 'مقاس البرنس', true, null, $sizes),
                    self::f('textarea', 'message', 'Message de la carte', 'رسالة البطاقة', false, 200),
                ],
                'tiers' => [], 'components' => [], 'proof' => true, 'max' => 10,
                'art' => [
                    ['spa_box', ['text' => 'Salma'], 1, .5, .5],
                    ['spa_box', ['text' => 'Maman', 'color2' => 'F2C1CC', 'lid' => 'Merci maman'], 1, .5, .5],
                ],
                'video' => ['spa_box', ['text' => 'Salma'], 'Un coffret prêt à offrir'],
            ],

            // ------------------------------------------------------------------ lampes LED
            'led_photo_night' => [
                'family' => 'laser', 'type' => 'laser_engraving', 'category' => 'photo-led-lamps', 'sku' => 'LED-NIGHT-PHOTO', 'price' => '229.00',
                'title' => ['Veilleuse LED photo gravée', 'ضوء ليلي LED بصورة منقوشة'],
                'short' => ['Votre photo gravée au laser sur une plaque acrylique qui s’illumine sur un socle en bois : un souvenir qui brille la nuit.', 'صورتك منقوشة بالليزر على لوح أكريليك يضيء فوق قاعدة خشبية: ذكرى تلمع في الليل.'],
                'desc' => ["Plaque en acrylique transparent 4 mm, photo gravée au laser (rendu « dessin lumineux »), prénoms et date gravés.\nSocle en bois avec LED blanc chaud, ou socle 16 couleurs avec télécommande.\nNous retouchons votre photo pour la gravure et vous envoyons l'aperçu avant fabrication.\n" . $ledCare, "لوح أكريليك شفاف 4 مم، صورة منقوشة بالليزر (بمظهر «رسم مضيء»)، والأسماء والتاريخ منقوشة.\nقاعدة خشبية بضوء أبيض دافئ، أو قاعدة 16 لوناً مع جهاز تحكم.\nنعالج صورتك للنقش ونرسل لك المعاينة قبل الإنجاز.\n" . $ledCareAr],
                'highlights' => ["Photo gravée au laser\nSocle bois LED\nPrénoms & date gravés\nAperçu avant fabrication", "صورة منقوشة بالليزر\nقاعدة خشبية LED\nالأسماء والتاريخ منقوشة\nمعاينة قبل الإنجاز"],
                'options' => [['Socle', 'القاعدة'], ['Format', 'المقاس']],
                'variants' => [
                    ['Bois · blanc chaud', '15 × 20 cm', '229.00', 15, 20], ['Bois · blanc chaud', '20 × 25 cm', '299.00', 20, 25],
                    ['16 couleurs + télécommande', '15 × 20 cm', '279.00', 15, 20], ['16 couleurs + télécommande', '20 × 25 cm', '349.00', 20, 25],
                ],
                'fields' => [$photo(15, 15), $text('names', 'Prénoms', 'الأسماء', false, 30, 'Ex. Salma & Omar'), self::f('date', 'date', 'Date (facultatif)', 'التاريخ (اختياري)')],
                'tiers' => [[5, 5], [10, 10]], 'components' => [['ACRYL-CLEAR3-4040', 0.04]], 'proof' => true, 'max' => 50,
                'art' => [
                    ['led_plaque', [], 1, .5, .5],
                    ['led_plaque', ['led' => TemplateArt::LEDS['blue'], 'text' => 'Adam & Inès', 'subtext' => '03 · 09 · 2025'], 1, .5, .5],
                    ['led_plaque', ['led' => TemplateArt::LEDS['violet']], 1, .5, .5],
                ],
                'video' => ['led_plaque', ['cycle' => true], 'Votre photo gravée, illuminée'],
            ],
            'led_moon_photo' => [
                'family' => 'gift', 'type' => 'gift_other', 'category' => 'photo-led-lamps', 'sku' => 'LED-MOON', 'price' => '299.00',
                'title' => ['Lampe lune 3D avec photo', 'مصباح القمر ثلاثي الأبعاد بالصورة'],
                'short' => ['Une lune imprimée en 3D qui révèle votre photo quand elle s’allume, avec un texte et un socle en bois.', 'قمر مطبوع ثلاثي الأبعاد يكشف صورتك عند إضاءته، مع نص وقاعدة خشبية.'],
                'desc' => ["Sphère imprimée en 3D au relief lunaire ; votre photo apparaît en transparence quand la lampe est allumée.\nLumière tactile : blanc chaud, blanc froid ou 16 couleurs avec télécommande. Socle en bois inclus.\n" . $ledCare, "كرة مطبوعة ثلاثية الأبعاد بتضاريس القمر؛ تظهر صورتك بشفافية عند تشغيل المصباح.\nإضاءة باللمس: أبيض دافئ أو أبيض بارد أو 16 لوناً مع جهاز تحكم. القاعدة الخشبية مرفقة.\n" . $ledCareAr],
                'highlights' => ["Photo visible quand elle s’allume\nTactile + télécommande\nSocle en bois inclus\nTexte personnalisé", "الصورة تظهر عند الإضاءة\nباللمس + جهاز تحكم\nقاعدة خشبية مرفقة\nنص مخصص"],
                'options' => [['Diamètre', 'القطر'], null],
                'variants' => [['15 cm', null, '299.00', 15, 15], ['18 cm', null, '349.00', 18, 18], ['20 cm', null, '399.00', 20, 20]],
                'fields' => [$photo(12, 12), $text('text', 'Texte (facultatif)', 'نص (اختياري)', false, 30, 'Ex. Notre lune · 2026')],
                'tiers' => [[5, 5]], 'components' => [], 'proof' => true, 'max' => 30,
                'art' => [
                    ['led_moon', [], 1, .5, .5],
                    ['led_moon', ['led' => 'FFC4DD', 'text' => 'Je t’aime'], 1, .5, .5],
                ],
                'video' => ['led_moon', ['cycle' => true], 'Votre photo dans la lune'],
            ],
            'led_heart_her' => [
                'family' => 'laser', 'type' => 'laser_cut', 'category' => 'photo-led-lamps', 'sku' => 'LED-HEART-HER', 'price' => '259.00',
                'title' => ['Lampe LED photo cœur « pour elle »', 'مصباح LED قلب بالصورة «لها»'],
                'short' => ['Un cœur lumineux avec votre photo gravée, son prénom et un petit mot sur le socle.', 'قلب مضيء بصورتكما المنقوشة واسمها وكلمة صغيرة على القاعدة.'],
                'desc' => ["Cœur en acrylique 4 mm découpé et gravé au laser, éclairé par un socle LED.\nGravure de votre photo et d'une phrase (« Pour toi, Salma »), et un petit mot sur le socle.\nLumière rose, blanc chaud ou 7 couleurs.\n" . $ledCare, "قلب من الأكريليك 4 مم مقصوص ومنقوش بالليزر، يضيء بقاعدة LED.\nنقش صورتكما وجملة («لكِ يا سلمى») وكلمة صغيرة على القاعدة.\nإضاءة وردية أو بيضاء دافئة أو 7 ألوان.\n" . $ledCareAr],
                'highlights' => ["Photo + phrase gravées\nPetit mot sur le socle\nRose, blanc chaud ou 7 couleurs\nIdéal Saint-Valentin & fête des mères", "صورة وجملة منقوشتان\nكلمة على القاعدة\nوردي أو أبيض دافئ أو 7 ألوان\nمثالي لعيد الحب وعيد الأم"],
                'options' => [['Lumière', 'الإضاءة'], null],
                'variants' => [['Rose', null, '259.00', 18, 18], ['Blanc chaud', null, '259.00', 18, 18], ['7 couleurs + télécommande', null, '299.00', 18, 18]],
                'fields' => [$photo(15, 15), $text('names', 'Phrase gravée', 'الجملة المنقوشة', false, 28, 'Ex. Pour toi, Salma'), $text('message', 'Petit mot sur le socle', 'كلمة على القاعدة', false, 20, 'Ex. Je t’aime')],
                'tiers' => [[5, 5]], 'components' => [['ACRYL-CLEAR3-4040', 0.03]], 'proof' => true, 'max' => 30,
                'art' => [
                    ['led_heart', [], 1, .5, .5],
                    ['led_heart', ['led' => TemplateArt::LEDS['warm'], 'text' => 'Pour toi, maman', 'subtext' => 'Merci'], 1, .5, .5],
                ],
                'video' => ['led_heart', ['cycle' => true], 'Un cœur qui s’illumine pour elle'],
            ],
            'led_name_night' => [
                'family' => 'laser', 'type' => 'laser_cut', 'category' => 'photo-led-lamps', 'sku' => 'LED-NAME', 'price' => '219.00',
                'title' => ['Veilleuse LED prénom', 'ضوء ليلي LED بالاسم'],
                'short' => ['Le prénom de votre enfant en lettres lumineuses sur une plaque transparente : déco de chambre et veilleuse douce.', 'اسم طفلك بحروف مضيئة على لوح شفاف: ديكور للغرفة وضوء ليلي هادئ.'],
                'desc' => ["Prénom en écriture manuscrite, éclairage LED sur plaque acrylique transparente avec petites étoiles.\nÀ poser ou à accrocher au mur, variateur d'intensité inclus.\n" . $ledCare, "الاسم بخط يدوي، إضاءة LED على لوح أكريليك شفاف مع نجوم صغيرة.\nللوضع أو للتعليق على الحائط، مع منظم شدة الإضاءة.\n" . $ledCareAr],
                'highlights' => ["Prénom en lettres lumineuses\nVariateur d’intensité\nÀ poser ou à accrocher\n7 couleurs au choix", "الاسم بحروف مضيئة\nمنظم شدة الإضاءة\nللوضع أو للتعليق\n7 ألوان للاختيار"],
                'options' => [['Largeur', 'العرض'], null],
                'variants' => [['25 cm', null, '219.00', 25, 18], ['30 cm', null, '249.00', 30, 20], ['40 cm', null, '329.00', 40, 25]],
                'fields' => [$text('name', 'Prénom', 'الاسم', true, 10, 'Ex. Lina'), self::f('select', 'color', 'Couleur de la lumière', 'لون الإضاءة', true, null, self::LED_CHOICES)],
                'tiers' => [[3, 5]], 'components' => [['ACRYL-CLEAR3-4040', 0.06]], 'proof' => true, 'max' => 20,
                'art' => [
                    ['led_name', ['text' => 'Lina'], 1, .5, .5],
                    ['led_name', ['text' => 'Adam', 'led' => TemplateArt::LEDS['blue']], 1, .5, .5],
                    ['led_name', ['text' => 'Yasmine', 'led' => TemplateArt::LEDS['warm']], 1, .5, .5],
                ],
                'video' => ['led_name', ['text' => 'Lina', 'cycle' => true], 'Son prénom en lumière'],
            ],
            'led_lightbox_photo' => [
                'family' => 'gift', 'type' => 'gift_other', 'category' => 'photo-led-lamps', 'sku' => 'LED-LIGHTBOX', 'price' => '349.00',
                'title' => ['Boîte lumineuse photo personnalisée', 'صندوق مضيء بالصورة مخصص'],
                'short' => ['Votre photo rétroéclairée dans un cadre lumineux, avec vos prénoms et une date : une déco qui raconte votre histoire.', 'صورتك بإضاءة خلفية في إطار مضيء، مع أسمائكم وتاريخ: ديكور يحكي قصتكم.'],
                'desc' => ["Cadre en bois noir ou naturel, photo imprimée sur film translucide, éclairage LED uniforme.\nAjoutez un titre et une ligne (date, lieu, phrase). À poser sur un meuble ou à accrocher.\n" . $ledCare, "إطار خشبي أسود أو طبيعي، صورة مطبوعة على فيلم شفاف، إضاءة LED متجانسة.\nأضف عنواناً وسطراً (تاريخ، مكان، جملة). للوضع على أثاث أو للتعليق.\n" . $ledCareAr],
                'highlights' => ["Photo rétroéclairée\nTitre + date personnalisés\nCadre bois noir ou naturel\nÀ poser ou à accrocher", "صورة بإضاءة خلفية\nعنوان وتاريخ مخصصان\nإطار خشبي أسود أو طبيعي\nللوضع أو للتعليق"],
                'options' => [['Format', 'المقاس'], ['Cadre', 'الإطار']],
                'variants' => [['A5', 'Noir', '349.00', 15, 21], ['A5', 'Bois naturel', '349.00', 15, 21], ['A4', 'Noir', '449.00', 21, 30], ['A4', 'Bois naturel', '449.00', 21, 30]],
                'fields' => [$photo(14, 12), $text('title', 'Titre', 'العنوان', false, 26, 'Ex. Salma & Omar'), $text('line', 'Ligne sous le titre', 'سطر تحت العنوان', false, 34, 'Ex. Depuis le 14 février 2022')],
                'tiers' => [[5, 5]], 'components' => [], 'proof' => true, 'max' => 20,
                'art' => [
                    ['led_lightbox', [], 1, .5, .5],
                    ['led_lightbox', ['led' => 'DDEBFF', 'text' => 'Famille Alaoui', 'subtext' => 'Marrakech · été 2025'], 1, .5, .5],
                ],
                'video' => ['led_lightbox', [], 'Votre photo en lumière'],
            ],
            'led_crystal_3d' => [
                'family' => 'laser', 'type' => 'laser_engraving', 'category' => 'photo-led-lamps', 'sku' => 'LED-CRYSTAL', 'price' => '349.00',
                'title' => ['Cristal photo gravé 3D + socle LED', 'كريستال بصورة منقوشة ثلاثية الأبعاد + قاعدة LED'],
                'short' => ['Votre photo gravée en 3D au cœur d’un bloc de cristal, révélée par un socle lumineux.', 'صورتك منقوشة ثلاثية الأبعاد داخل كتلة كريستال، تكشفها قاعدة مضيئة.'],
                'desc' => ["Gravure laser intérieure en points microscopiques : le portrait flotte dans le verre optique.\nSocle LED inclus (blanc ou multicolore). Texte gravé sous le portrait.\nUne photo nette, de face, donne le meilleur rendu : nous vérifions votre photo avant gravure.", "نقش ليزر داخلي بنقاط دقيقة جداً: يطفو البورتريه داخل الزجاج البصري.\nقاعدة LED مرفقة (بيضاء أو متعددة الألوان). نص منقوش تحت البورتريه.\nالصورة الواضحة والأمامية تعطي أفضل نتيجة: نتحقق من صورتك قبل النقش."],
                'highlights' => ["Gravure intérieure 3D\nSocle LED inclus\nTexte gravé\nPhoto vérifiée avant gravure", "نقش داخلي ثلاثي الأبعاد\nقاعدة LED مرفقة\nنص منقوش\nالصورة تُراجع قبل النقش"],
                'options' => [['Forme', 'الشكل'], null],
                'variants' => [['Rectangle 5 × 8 cm', null, '299.00', 5, 8], ['Cube 6 cm', null, '349.00', 6, 6], ['Cœur 9 cm', null, '399.00', 9, 9]],
                'fields' => [$photo(5, 8), $text('text', 'Texte gravé (facultatif)', 'النص المنقوش (اختياري)', false, 30, 'Ex. Salma & Omar · 2026')],
                'tiers' => [[5, 5]], 'components' => [], 'proof' => true, 'max' => 20,
                'art' => [
                    ['led_crystal', [], 1, .5, .5],
                    ['led_crystal', ['led' => TemplateArt::LEDS['violet'], 'text' => 'Mamie & Papi'], 1, .5, .5],
                ],
                'video' => ['led_crystal', ['cycle' => true], 'Votre portrait dans le cristal'],
            ],
        ];
    }

    /** Create the categories of the pack (FR / AR) when missing. */
    public static function ensureCategories(): void
    {
        $db = \App\Core\Database::instance();
        $sort = 480;
        foreach (self::CATEGORIES as [$slug, $fr, $ar, $parent]) {
            $sort += 10;
            if ($db->value('SELECT id FROM categories WHERE slug = ?', [$slug]) !== null) {
                continue;
            }
            $parentId = $db->value('SELECT id FROM categories WHERE slug = ?', [$parent]);
            $id = $db->insert('categories', ['slug' => $slug, 'name' => $fr, 'parent_id' => $parentId !== null ? (int) $parentId : null, 'sort_order' => $sort, 'is_active' => 1, 'is_featured' => 0]);
            $db->query("INSERT IGNORE INTO translations (entity_type, entity_id, locale, field, value) VALUES ('category', ?, 'ar', 'name', ?)", [$id, $ar]);
        }
        Navigation::forget();
    }

    /** @return list<string> */
    public static function keys(): array
    {
        return array_merge(...array_values(self::GROUPS));
    }

    /** Path of the presentation clip shipped with the application, or null. */
    /**
     * Pre-rendered picture n (1-based) of a template: photorealistic 3D render made with tools/renders (Blender),
     * shipped in resources/template-media/images. Null when absent (the GD drawing is used instead).
     */
    public static function imageFile(string $key, int $n): ?string
    {
        if (preg_match('/^[a-z0-9_]+$/', $key) !== 1 || $n < 1) {
            return null;
        }
        $f = base_path('resources/template-media/images/' . $key . '-' . $n . '.jpg');
        return is_file($f) ? $f : null;
    }

    public static function videoFile(string $key): ?string
    {
        $f = base_path('resources/template-media/' . $key . '.mp4');
        return is_file($f) ? $f : null;
    }
}
