<?php
declare(strict_types=1);

namespace App\Services\Nfc;

use App\Core\Database;
use App\Core\Settings;
use App\Services\BonDesigner\BonAssets;

/**
 * Données de base du module (idempotent) : matières POS des puces et cartes, modèles NTAG, matières de carte,
 * finitions, deux produits POS de démarrage (parcours A et B), icônes (symbole NFC, réseaux) et modèles de cartes.
 * Les produits et matières créés sont de vrais articles POS (stock, coût moyen, ventes).
 */
final class NfcSetup
{
    private static bool $done = false;

    /** Champs de la carte liés au profil hébergé (champs personnalisés du studio). */
    public const FIELDS = [
        'custom_field_1' => ['Nom (profil NFC)', 'الاسم'],
        'custom_field_2' => ['Fonction', 'الوظيفة'],
        'custom_field_3' => ['Société', 'الشركة'],
        'custom_field_4' => ['Téléphone', 'الهاتف'],
        'custom_field_5' => ['E-mail', 'البريد الإلكتروني'],
        'custom_field_6' => ['Site web', 'الموقع'],
        'custom_field_7' => ['URL du profil (puce + QR)', 'رابط الملف'],
    ];

    public const NETWORKS = [
        'facebook' => ['Facebook', '#1877f2', 'f'], 'instagram' => ['Instagram', '#c13584', 'IG'], 'linkedin' => ['LinkedIn', '#0a66c2', 'in'],
        'whatsapp' => ['WhatsApp', '#25d366', 'WA'], 'tiktok' => ['TikTok', '#111111', 'TT'], 'x' => ['X', '#111111', 'X'],
        'youtube' => ['YouTube', '#ff0000', 'YT'], 'snapchat' => ['Snapchat', '#f7d300', 'SC'], 'behance' => ['Behance', '#1769ff', 'Bē'],
    ];

    private static function db(): Database
    {
        return Database::instance();
    }

    public static function tablesExist(): bool
    {
        try {
            return (bool) self::db()->fetchColumn("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'nfc_card_production_jobs'");
        } catch (\Throwable) {
            return false;
        }
    }

    public static function ensure(): void
    {
        if (self::$done) {
            return;
        }
        self::$done = true;
        $db = self::db();
        if ((int) $db->fetchColumn('SELECT COUNT(*) FROM nfc_chip_models') === 0) {
            foreach ([['NTAG213', 'NTAG213 — 144 octets', 'ntag213', 144, 0x12, 1.60], ['NTAG215', 'NTAG215 — 496 octets', 'ntag215', 496, 0x3E, 2.40],
                         ['NTAG216', 'NTAG216 — 872 octets', 'ntag216', 872, 0x6D, 3.20]] as [$code, $name, $ic, $bytes, $cc, $cost]) {
                $mat = self::material('NFC-' . $code, 'Puce NFC ' . $code . ' (inlay)', $cost, 100);
                $db->insert('nfc_chip_models', ['code' => $code, 'name' => $name, 'ic_type' => $ic, 'user_memory_bytes' => $bytes, 'cc_size_byte' => $cc,
                    'material_id' => $mat, 'unit_cost' => $cost, 'min_stock' => 100]);
            }
        }
        if ((int) $db->fetchColumn('SELECT COUNT(*) FROM nfc_card_materials') === 0) {
            foreach ([
                ['PVC-NFC-BLANK', 'Carte PVC blanche NFC vierge (NTAG213 intégrée)', 'بطاقة PVC بيضاء بشريحة', 'pvc', 0.84, 1, 0, 6.50],
                ['PVC-WHITE', 'PVC blanc 0,76 mm (feuille à découper)', 'PVC أبيض', 'pvc', 0.76, 0, 0, 1.20],
                ['PVC-CLEAR', 'PVC transparent 0,76 mm', 'PVC شفاف', 'pvc_transparent', 0.76, 0, 0, 1.80],
                ['WOOD-BAMBOO', 'Bois de bambou 1 mm', 'خشب الخيزران', 'wood', 1.00, 0, 0, 7.00],
                ['PAPER-400', 'Carton couché 400 g pelliculé', 'ورق مقوى 400 غ', 'paper', 0.45, 0, 0, 0.60],
                ['METAL-STEEL', 'Acier inoxydable brossé 0,8 mm (puce anti-métal obligatoire)', 'فولاذ مقاوم للصدأ', 'metal', 0.80, 0, 1, 22.00],
            ] as [$code, $name, $ar, $kind, $th, $blank, $metal, $cost]) {
                $mat = self::material('NFCM-' . $code, $name, $cost, $blank ? 50 : 20);
                $db->insert('nfc_card_materials', ['code' => $code, 'name' => $name, 'name_ar' => $ar, 'kind' => $kind, 'thickness_mm' => $th, 'is_blank_card' => $blank,
                    'requires_on_metal_chip' => $metal, 'material_id' => $mat, 'unit_cost' => $cost,
                    'notes' => $metal ? 'Le métal bloque le champ NFC : utiliser une puce avec ferrite (anti-métal) placée dans la zone prévue, et tester chaque carte.' : null]);
            }
        }
        if ((int) $db->fetchColumn('SELECT COUNT(*) FROM nfc_finishing_options') === 0) {
            foreach ([['matte_lamination', 'Pelliculage mat', 'تغليف مطفي', 'all', 0.35, 0, 0.10], ['gloss_lamination', 'Pelliculage brillant', 'تغليف لامع', 'all', 0.35, 0, 0.10],
                         ['spot_uv', 'Vernis sélectif', 'ورنيش انتقائي', 'all', 0.80, 60, 0.15], ['gold_foil', 'Dorure à chaud', 'تذهيب', 'all', 1.50, 120, 0.30],
                         ['rounded_corners', 'Coins arrondis', 'زوايا مستديرة', 'custom', 0.10, 0, 0.05], ['laser_engraving', 'Gravure laser', 'نقش بالليزر', 'custom', 2.50, 0, 1.00],
                         ['gift_box', 'Étui cadeau', 'علبة هدية', 'all', 4.00, 0, 0.20]] as $i => [$code, $name, $ar, $to, $u, $s, $min]) {
                $db->insert('nfc_finishing_options', ['code' => $code, 'name' => $name, 'name_ar' => $ar, 'applies_to' => $to, 'unit_cost' => $u, 'setup_cost' => $s,
                    'minutes_per_unit' => $min, 'sort_order' => $i]);
            }
        }
        if ((int) $db->fetchColumn('SELECT COUNT(*) FROM nfc_card_products') === 0) {
            $chip = (int) $db->fetchColumn("SELECT id FROM nfc_chip_models WHERE ic_type = 'ntag213'");
            $chip216 = (int) $db->fetchColumn("SELECT id FROM nfc_chip_models WHERE ic_type = 'ntag215'");
            $blank = (int) $db->fetchColumn("SELECT id FROM nfc_card_materials WHERE code = 'PVC-NFC-BLANK'");
            $wood = (int) $db->fetchColumn("SELECT id FROM nfc_card_materials WHERE code = 'WOOD-BAMBOO'");
            $tiers = json_encode([['min_qty' => 50, 'discount' => 5], ['min_qty' => 100, 'discount' => 10], ['min_qty' => 500, 'discount' => 18]]);
            NfcCatalog::saveProduct(0, ['code' => 'NFC-PVC', 'name' => 'Carte de visite NFC PVC personnalisée', 'name_ar' => 'بطاقة أعمال NFC من PVC', 'route' => 'ready_made',
                'card_material_id' => $blank, 'chip_model_id' => $chip, 'print_cost_per_side' => 0.90, 'assembly_cost' => 0, 'design_cost' => 50, 'programming_minutes' => 0.5,
                'qc_minutes' => 0.3, 'labor_rate_hour' => 60, 'packaging_cost' => 0.50, 'waste_percent' => 4, 'hosting_cost_year' => 12, 'other_cost' => 0, 'margin_percent' => 70,
                'price_tiers' => $tiers, 'default_finishings' => ['matte_lamination'], 'description' => 'Carte PVC NFC vierge imprimée recto verso, programmée et vérifiée, profil hébergé inclus.']);
            NfcCatalog::saveProduct(0, ['code' => 'NFC-WOOD', 'name' => 'Carte de visite NFC bois sur mesure', 'name_ar' => 'بطاقة أعمال NFC من الخشب', 'route' => 'custom',
                'card_material_id' => $wood, 'chip_model_id' => $chip216, 'print_cost_per_side' => 1.50, 'assembly_cost' => 2.00, 'design_cost' => 80, 'programming_minutes' => 0.5,
                'qc_minutes' => 0.5, 'labor_rate_hour' => 60, 'packaging_cost' => 1.00, 'waste_percent' => 8, 'hosting_cost_year' => 12, 'other_cost' => 0, 'margin_percent' => 80,
                'price_tiers' => $tiers, 'default_finishings' => ['laser_engraving'], 'description' => 'Carte en bambou gravée, puce NTAG215 intégrée à la main, programmée et vérifiée.']);
        }
        // Modèles système : créés, puis tenus à jour avec le code (ils ne sont pas modifiables par l'utilisateur)
        $rev = 2;
        if ((int) Settings::get('nfc_templates_rev', 0) < $rev || (int) $db->fetchColumn('SELECT COUNT(*) FROM nfc_card_templates WHERE is_system = 1') === 0) {
            foreach (self::templates() as $t) {
                $row = ['name' => $t['name'], 'name_ar' => $t['name_ar'], 'route' => $t['route'], 'layout' => json_encode($t['layout'], JSON_UNESCAPED_UNICODE),
                    'zones' => json_encode($t['zones']), 'is_system' => 1];
                $id = $db->fetchColumn('SELECT id FROM nfc_card_templates WHERE code = ?', [$t['code']]);
                $id ? $db->update('nfc_card_templates', $row, 'id = :id', ['id' => $id]) : $db->insert('nfc_card_templates', $row + ['code' => $t['code']]);
            }
            Settings::set('nfc_templates_rev', $rev, 'nfc', 'int');
        }
    }

    /** Matière POS (stock, coût moyen) créée si absente. */
    private static function material(string $code, string $name, float $cost, int $min): int
    {
        $db = self::db();
        $id = (int) $db->fetchColumn('SELECT id FROM materials WHERE code = ? AND deleted_at IS NULL', [$code]);
        if ($id) {
            return $id;
        }
        $unit = (int) ($db->fetchColumn("SELECT id FROM units WHERE symbol IN ('pc','u') ORDER BY symbol = 'pc' DESC LIMIT 1") ?: 1);
        return (int) $db->insert('materials', ['code' => $code, 'name' => $name, 'material_type' => 'other', 'unit_id' => $unit, 'unit_cost' => $cost,
            'last_purchase_cost' => $cost, 'stock_quantity' => 0, 'min_stock' => $min, 'notes' => 'Module cartes NFC', 'is_active' => 1]);
    }

    /* ================================================================== Icônes */

    /** Référence « asset:… » d'une icône du studio (générée et enregistrée au premier usage). */
    public static function icon(string $code): ?string
    {
        $db = self::db();
        $row = $db->fetch('SELECT id, src FROM nfc_card_assets WHERE code = ?', [$code]);
        if ($row && BonAssets::path((string) $row['src'])) {
            return (string) $row['src'];
        }
        $png = $code === 'nfc_symbol' ? self::nfcSymbolPng() : (isset(self::NETWORKS[substr($code, 7)]) ? self::badgePng(...array_slice(self::NETWORKS[substr($code, 7)], 1)) : null);
        if ($png === null) {
            return null;
        }
        $tmp = tempnam(sys_get_temp_dir(), 'nfi');
        file_put_contents($tmp, $png);
        $src = BonAssets::store($tmp, strlen($png));
        @unlink($tmp);
        $name = $code === 'nfc_symbol' ? 'Symbole NFC' : self::NETWORKS[substr($code, 7)][0];
        if ($row) {
            $db->update('nfc_card_assets', ['src' => $src], 'id = :id', ['id' => $row['id']]);
        } else {
            $db->insert('nfc_card_assets', ['kind' => 'icon', 'code' => $code, 'name' => $name, 'src' => $src]);
        }
        return $src;
    }

    /** Symbole « sans contact » (quatre arcs), dessiné en sur-échantillonnage pour un rendu net. */
    public static function nfcSymbolPng(int $size = 400, string $color = '#1f3a93'): string
    {
        $k = 3;
        $S = $size * $k;
        $im = imagecreatetruecolor($S, $S);
        imagesavealpha($im, true);
        imagealphablending($im, false);
        imagefill($im, 0, 0, imagecolorallocatealpha($im, 0, 0, 0, 127));
        imagealphablending($im, true);
        [$r, $g, $b] = sscanf($color, '#%02x%02x%02x');
        $c = imagecolorallocate($im, $r, $g, $b);
        $cx = (int) ($S * 0.18);
        $cy = (int) ($S / 2);
        $t = (int) ($S * 0.055);
        foreach ([0.22, 0.42, 0.62, 0.82] as $i => $rad) {
            $R = (int) ($S * $rad);
            for ($d = -$t / 2; $d <= $t / 2; $d++) {
                imagearc($im, $cx, $cy, $R + (int) $d * 2, $R + (int) $d * 2, -50, 50, $c);
            }
        }
        $out = imagecreatetruecolor($size, $size);
        imagesavealpha($out, true);
        imagealphablending($out, false);
        imagefill($out, 0, 0, imagecolorallocatealpha($out, 0, 0, 0, 127));
        imagecopyresampled($out, $im, 0, 0, 0, 0, $size, $size, $S, $S);
        ob_start();
        imagepng($out);
        imagedestroy($im);
        imagedestroy($out);
        return (string) ob_get_clean();
    }

    /** Pastille ronde colorée avec monogramme (icône de réseau social, sans logo de marque déposé). */
    public static function badgePng(string $color, string $txt, int $size = 240): string
    {
        $k = 3;
        $S = $size * $k;
        $im = imagecreatetruecolor($S, $S);
        imagesavealpha($im, true);
        imagealphablending($im, false);
        imagefill($im, 0, 0, imagecolorallocatealpha($im, 0, 0, 0, 127));
        imagealphablending($im, true);
        [$r, $g, $b] = sscanf($color, '#%02x%02x%02x');
        imagefilledellipse($im, (int) ($S / 2), (int) ($S / 2), $S - 4, $S - 4, imagecolorallocate($im, $r, $g, $b));
        $font = BASE_PATH . '/assets/fonts/bon/DejaVuSans-Bold.ttf';
        $fs = $S * (mb_strlen($txt) > 1 ? 0.30 : 0.45);
        $bb = imagettfbbox($fs, 0, $font, $txt);
        $tw = $bb[2] - $bb[0];
        $th = $bb[1] - $bb[7];
        $light = ($r * 299 + $g * 587 + $b * 114) / 1000 > 170;
        imagettftext($im, $fs, 0, (int) (($S - $tw) / 2 - $bb[0]), (int) (($S + $th) / 2 - $bb[1]), $light ? imagecolorallocate($im, 17, 17, 17) : imagecolorallocate($im, 255, 255, 255), $font, $txt);
        $out = imagecreatetruecolor($size, $size);
        imagesavealpha($out, true);
        imagealphablending($out, false);
        imagefill($out, 0, 0, imagecolorallocatealpha($out, 0, 0, 0, 127));
        imagecopyresampled($out, $im, 0, 0, 0, 0, $size, $size, $S, $S);
        ob_start();
        imagepng($out);
        imagedestroy($im);
        imagedestroy($out);
        return (string) ob_get_clean();
    }

    /* ================================================================== Modèles de cartes */

    private static int $seq = 0;

    private static function id(): string
    {
        return 'n' . (++self::$seq) . bin2hex(random_bytes(2));
    }

    private static function text(float $x, float $y, float $w, float $h, string $t, array $st = []): array
    {
        return ['id' => self::id(), 'type' => 'text', 'x' => $x, 'y' => $y, 'w' => $w, 'h' => $h, 'rot' => 0, 'props' => ['text' => $t] + $st + ['size' => 8, 'color' => '#222222']];
    }

    private static function rect(float $x, float $y, float $w, float $h, array $p): array
    {
        return ['id' => self::id(), 'type' => 'rect', 'x' => $x, 'y' => $y, 'w' => $w, 'h' => $h, 'rot' => 0, 'props' => $p];
    }

    private static function img(float $x, float $y, float $w, float $h, string $src, string $name, string $align = 'center'): array
    {
        return ['id' => self::id(), 'type' => 'image', 'name' => $name, 'x' => $x, 'y' => $y, 'w' => $w, 'h' => $h, 'rot' => 0, 'props' => ['src' => $src, 'fit' => 'contain', 'align' => $align]];
    }

    private static function qr(float $x, float $y, float $s, string $color = '#000000'): array
    {
        return ['id' => self::id(), 'type' => 'qrcode', 'name' => 'QR du profil', 'x' => $x, 'y' => $y, 'w' => $s, 'h' => $s, 'rot' => 0,
            'props' => ['content' => '{{custom_field_7}}', 'color' => $color]];
    }

    /** QR sur fond sombre : plaque blanche arrondie (contraste et zone de silence garantis). */
    private static function plate(float $x, float $y, float $s): array
    {
        return self::rect($x - 1.5, $y - 1.5, $s + 3, $s + 3, ['fill' => '#ffffff', 'radius' => 1.5]);
    }

    public static function fields(): array
    {
        $f = [];
        foreach (self::FIELDS as $k => [$l, $ar]) {
            $f[$k] = ['label' => $l, 'label_ar' => $ar, 'default' => '', 'portal' => false];
        }
        return $f;
    }

    /** Six modèles 85 × 55 mm recto / verso : QR du profil au verso, symbole NFC, zone d'antenne dégagée. */
    public static function templates(): array
    {
        $nfc = self::icon('nfc_symbol') ?? 'logo';
        $W = 85.0;
        $H = 55.0;
        $base = static fn(array $front, array $back, ?string $bgF = null, ?string $bgB = null): array => [
            'page' => ['format' => 'custom', 'w' => $W, 'h' => $H, 'orientation' => 'landscape', 'bleed' => 2, 'safe' => 3.5, 'sides' => 2, 'page_numbers' => false, 'crop_marks' => true],
            'pages' => [['name' => 'Recto', 'bg' => $bgF, 'elements' => $front], ['name' => 'Verso', 'bg' => $bgB, 'elements' => $back]],
            'fields' => self::fields(), 'qr_content' => '{{custom_field_7}}', 'barcode_content' => '{{document_number}}'];
        // Zone de l'antenne : inlay rond de 25 mm (NTAG21x standard) au verso, côté opposé au QR
        $zoneRight = [['side' => 1, 'kind' => 'antenna_zone', 'x' => 50, 'y' => 12, 'w' => 30, 'h' => 30, 'note' => 'Inlay Ø 25 mm']];
        $zoneLeft = [['side' => 1, 'kind' => 'antenna_zone', 'x' => 5, 'y' => 12, 'w' => 30, 'h' => 30, 'note' => 'Inlay Ø 25 mm']];
        $contact = "{{custom_field_4}}\n{{custom_field_5}}\n{{custom_field_6}}";
        $t = [];
        $t[] = ['code' => 'classic_blue', 'name' => 'Classique bleu', 'name_ar' => 'كلاسيكي أزرق', 'route' => 'any', 'zones' => $zoneRight, 'layout' => $base(
            [self::rect(-2, -2, 30, $H + 4, ['fill' => '#1f3a93']), self::img(4, 17, 20, 20, 'logo', 'Logo'),
             self::text(33, 9, 48, 7, '{{custom_field_1}}', ['size' => 11, 'bold' => true, 'color' => '#1f3a93', 'fit' => true]),
             self::text(33, 17, 48, 5, '{{custom_field_2}} — {{custom_field_3}}', ['size' => 7, 'color' => '#555555', 'fit' => true]),
             self::text(33, 27, 48, 16, $contact, ['size' => 6.6, 'lh' => 1.4, 'color' => '#333333'])],
            [self::plate(8, 13, 24), self::qr(8, 13, 24), self::text(5, 40, 30, 5, 'Scannez ou touchez', ['size' => 5.5, 'align' => 'center', 'color' => '#ffffff']),
             self::img(57, 16, 16, 16, $nfc, 'Symbole NFC'), self::text(46, 36, 38, 5, 'Approchez votre téléphone', ['size' => 5.5, 'align' => 'center', 'color' => '#ffffff'])],
            null, '#1f3a93')];
        $t[] = ['code' => 'minimal_white', 'name' => 'Minimal blanc', 'name_ar' => 'بسيط أبيض', 'route' => 'any', 'zones' => $zoneLeft, 'layout' => $base(
            [self::text(6, 14, 73, 8, '{{custom_field_1}}', ['size' => 13, 'bold' => true, 'align' => 'center', 'fit' => true]),
             self::text(6, 23, 73, 5, '{{custom_field_2}}', ['size' => 7.5, 'align' => 'center', 'color' => '#777777', 'upper' => true]),
             self::rect(37.5, 31, 10, 0.4, ['fill' => '#f15a24']), self::text(6, 36, 73, 12, "{{custom_field_4}} · {{custom_field_5}}\n{{custom_field_6}}", ['size' => 6.5, 'align' => 'center', 'lh' => 1.4, 'color' => '#444444'])],
            [self::img(12, 18, 14, 14, $nfc, 'Symbole NFC'), self::qr(52, 12, 26), self::text(44, 40, 40, 5, '{{custom_field_3}}', ['size' => 6, 'align' => 'center', 'color' => '#555555'])])];
        $t[] = ['code' => 'bold_black', 'name' => 'Noir premium', 'name_ar' => 'أسود فاخر', 'route' => 'any', 'zones' => $zoneRight, 'layout' => $base(
            [self::img(6, 6, 22, 12, 'logo', 'Logo', 'left'), self::text(6, 28, 73, 8, '{{custom_field_1}}', ['size' => 12, 'bold' => true, 'color' => '#ffffff', 'fit' => true]),
             self::text(6, 36, 73, 5, '{{custom_field_2}}', ['size' => 7, 'color' => '#d4af37']), self::text(6, 43, 73, 8, '{{custom_field_4}}  ·  {{custom_field_5}}', ['size' => 6.2, 'color' => '#cccccc', 'fit' => true])],
            [self::plate(8, 12, 26), self::qr(8, 12, 26, '#000000'), self::img(55, 15, 18, 18, $nfc, 'Symbole NFC'), self::text(44, 37, 40, 5, 'Tap • Scan', ['size' => 6, 'align' => 'center', 'color' => '#d4af37'])],
            '#111111', '#111111')];
        $t[] = ['code' => 'arabic_green', 'name' => 'Bilingue arabe', 'name_ar' => 'ثنائي اللغة', 'route' => 'any', 'zones' => $zoneLeft, 'layout' => $base(
            [self::rect(-2, -2, $W + 4, 12, ['fill' => '#0f7a5a']), self::text(6, 15, 73, 8, '{{custom_field_1}}', ['size' => 11, 'bold' => true, 'align' => 'right', 'dir' => 'auto', 'fit' => true]),
             self::text(6, 24, 73, 5, '{{custom_field_2}} — {{custom_field_3}}', ['size' => 7, 'align' => 'right', 'color' => '#555555', 'fit' => true]),
             self::text(6, 33, 73, 16, $contact, ['size' => 6.5, 'align' => 'right', 'lh' => 1.4, 'color' => '#333333'])],
            [self::img(12, 18, 14, 14, $nfc, 'Symbole NFC'), self::qr(52, 12, 26), self::text(44, 40, 40, 5, 'امسح أو قرّب هاتفك', ['size' => 6, 'align' => 'center', 'color' => '#0f7a5a'])])];
        $t[] = ['code' => 'wood_engraved', 'name' => 'Bois gravé', 'name_ar' => 'خشب منقوش', 'route' => 'custom', 'zones' => $zoneRight, 'layout' => $base(
            [self::img(30, 6, 25, 16, 'logo', 'Logo'), self::text(6, 26, 73, 8, '{{custom_field_1}}', ['size' => 12, 'bold' => true, 'align' => 'center', 'color' => '#3b2a1a', 'fit' => true]),
             self::text(6, 35, 73, 5, '{{custom_field_2}}', ['size' => 7, 'align' => 'center', 'color' => '#3b2a1a']),
             self::text(6, 43, 73, 6, '{{custom_field_4}} · {{custom_field_6}}', ['size' => 6, 'align' => 'center', 'color' => '#3b2a1a', 'fit' => true])],
            [self::qr(8, 13, 24, '#3b2a1a'), self::img(57, 16, 16, 16, $nfc, 'Symbole NFC')], '#d9b98c', '#d9b98c')];
        $t[] = ['code' => 'transparent_frost', 'name' => 'PVC transparent', 'name_ar' => 'PVC شفاف', 'route' => 'custom', 'zones' => $zoneRight, 'layout' => $base(
            [self::text(6, 8, 73, 8, '{{custom_field_1}}', ['size' => 12, 'bold' => true, 'color' => '#ffffff', 'fit' => true]),
             self::text(6, 17, 73, 5, '{{custom_field_2}} — {{custom_field_3}}', ['size' => 7, 'color' => '#e0e6ff', 'fit' => true]),
             self::text(6, 36, 73, 12, $contact, ['size' => 6.2, 'lh' => 1.35, 'color' => '#ffffff'])],
            [self::plate(8, 13, 24), self::qr(8, 13, 24, '#1f3a93'), self::img(57, 16, 16, 16, $nfc, 'Symbole NFC')], '#4a6cd4', null)];
        return $t;
    }

    public static function publicBase(): string
    {
        return rtrim((string) Settings::get('nfc_public_base_url', 'https://card.hocreative.shop'), '/');
    }
}
