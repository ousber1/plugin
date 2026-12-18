<?php
declare(strict_types=1);

namespace App\Services\Serial;

/**
 * Modèles prêts à l'emploi (mm). Couleurs « brand / brand2 » = couleurs du profil société.
 * Tous utilisent le numéro de série, et un QR de vérification ou un code-barres selon l'usage.
 */
final class SerialPresets
{
    /** code => [nom, type de produit, largeur, hauteur] */
    public const PRESETS = [
        'raffle' => ['Ticket de tombola (avec souche)', 'raffle', 150, 55],
        'event' => ['Ticket d\'événement (souche + QR)', 'event', 180, 60],
        'membership' => ['Carte de membre CR80 recto verso', 'membership', 85.6, 53.98],
        'warranty' => ['Carte de garantie recto verso', 'warranty', 105, 74],
        'coupon' => ['Coupon de réduction', 'coupon', 99, 50],
        'voucher' => ['Bon cadeau', 'voucher', 210, 99],
        'parking' => ['Ticket de parking', 'parking', 80, 50],
        'label' => ['Étiquette produit', 'product_id', 70, 40],
        'sticker' => ['Sticker numéro de série', 'serial_label', 40, 20],
    ];

    private static int $n = 0;

    private static function el(string $type, float $x, float $y, float $w, float $h, array $props = [], string $name = ''): array
    {
        return ['id' => 'p' . (++self::$n), 'type' => $type, 'name' => $name, 'x' => $x, 'y' => $y, 'w' => $w, 'h' => $h, 'props' => $props];
    }

    private static function text(float $x, float $y, float $w, float $h, string $text, array $st = [], string $name = ''): array
    {
        return self::el('text', $x, $y, $w, $h, ['text' => $text] + $st, $name);
    }

    public static function build(string $code): array
    {
        if (!isset(self::PRESETS[$code])) {
            throw new \DomainException('Modèle prêt à l\'emploi inconnu.');
        }
        self::$n = 0;
        [$name, , $w, $h] = self::PRESETS[$code];
        $settings = ['bleed' => 2, 'safe' => 3, 'radius' => 0, 'double' => false, 'grid' => 1, 'stub' => ['enabled' => false], 'verify' => true, 'policy' => 'single_use'];
        $front = [];
        $back = [];
        $fields = [];
        $brand = ['color' => 'brand'];
        switch ($code) {
            case 'raffle':
                $settings['stub'] = ['enabled' => true, 'side' => 'left', 'size' => 40, 'perforation' => true];
                $settings['policy'] = 'single_use';
                $fields = ['name' => ['label' => 'Nom', 'label_ar' => 'الاسم'], 'phone' => ['label' => 'Téléphone', 'label_ar' => 'الهاتف']];
                $front = [
                    self::el('rect', -2, -2, 44, 59, ['fill' => 'brand'], 'Fond souche'),
                    self::text(3, 4, 34, 5, 'SOUCHE', ['size' => 7, 'bold' => true, 'color' => '#ffffff', 'align' => 'center']),
                    self::el('serial', 3, 10, 34, 7, ['size' => 11, 'color' => '#ffffff', 'align' => 'center'], 'N° souche'),
                    self::text(3, 21, 34, 4, 'Nom :', ['size' => 6.5, 'color' => '#ffffff']),
                    self::el('line', 3, 30, 34, 0.5, ['stroke' => '#ffffff', 'stroke_w' => 0.2]),
                    self::text(3, 33, 34, 4, 'Tél. :', ['size' => 6.5, 'color' => '#ffffff']),
                    self::el('line', 3, 42, 34, 0.5, ['stroke' => '#ffffff', 'stroke_w' => 0.2]),
                    self::el('rect', 40, -2, 112, 6, ['fill' => 'brand2'], 'Bandeau'),
                    self::el('image', 45, 8, 26, 16, ['src' => 'logo'], 'Logo'),
                    self::text(74, 8, 72, 10, 'GRANDE TOMBOLA', ['size' => 17, 'bold' => true, 'color' => 'brand', 'fit' => true]),
                    self::text(74, 18, 72, 6, '{company.name} · Tirage le 31/12', ['size' => 8, 'color' => '#444444']),
                    self::text(45, 28, 60, 5, 'Prix du ticket : 20 DH', ['size' => 9, 'bold' => true]),
                    self::text(45, 35, 60, 10, 'Conservez ce ticket : il sera demandé pour retirer votre lot.', ['size' => 7, 'color' => '#555555']),
                    self::el('rect', 108, 27, 38, 12, ['fill' => '#ffffff', 'stroke' => 'brand', 'stroke_w' => 0.5, 'radius' => 2]),
                    self::el('serial', 109, 28, 36, 10, ['size' => 14, 'align' => 'center', 'valign' => 'middle', 'color' => '#c0392b'], 'N° ticket'),
                    self::el('barcode', 45, 44, 60, 9, ['symbology' => 'code128', 'content' => '{serial}', 'text' => false], 'Code-barres'),
                    self::el('qrcode', 133, 40, 13, 13, ['content' => '{verify_url}', 'quiet' => 1], 'QR'),
                ];
                break;
            case 'event':
                $settings['stub'] = ['enabled' => true, 'side' => 'right', 'size' => 50, 'perforation' => true];
                $fields = ['event' => ['label' => 'Événement', 'default' => 'Festival HO CREATIVE', 'sample' => 'Festival HO CREATIVE'],
                    'event_date' => ['label' => 'Date', 'type' => 'date', 'default' => '31/12/2026', 'sample' => '31/12/2026'],
                    'section' => ['label' => 'Section', 'sample' => 'B'], 'seat' => ['label' => 'Siège', 'sample' => '24']];
                $front = [
                    self::el('rect', -2, -2, 134, 64, ['fill' => '#101828'], 'Fond'),
                    self::el('rect', -2, -2, 6, 64, ['fill' => 'brand2'], 'Accent'),
                    self::el('image', 9, 6, 24, 14, ['src' => 'logo'], 'Logo'),
                    self::el('field', 9, 22, 110, 11, ['text' => '{field.event}', 'size' => 19, 'bold' => true, 'color' => '#ffffff'], 'Événement'),
                    self::el('field', 9, 34, 60, 6, ['text' => '{field.event_date}', 'size' => 10, 'color' => 'brand2'], 'Date'),
                    self::text(9, 44, 22, 4, 'SECTION', ['size' => 6, 'color' => '#98a2b3']),
                    self::el('field', 9, 48, 22, 7, ['text' => '{field.section}', 'size' => 13, 'bold' => true, 'color' => '#ffffff'], 'Section'),
                    self::text(34, 44, 22, 4, 'SIÈGE', ['size' => 6, 'color' => '#98a2b3']),
                    self::el('field', 34, 48, 22, 7, ['text' => '{field.seat}', 'size' => 13, 'bold' => true, 'color' => '#ffffff'], 'Siège'),
                    self::el('serial', 70, 47, 56, 8, ['size' => 11, 'color' => '#ffffff', 'align' => 'right'], 'N° ticket'),
                    self::el('qrcode', 140, 6, 34, 34, ['content' => '{verify_url}', 'quiet' => 2], 'QR'),
                    self::el('serial', 134, 42, 43, 6, ['size' => 9, 'align' => 'center'], 'N° souche'),
                    self::text(134, 49, 43, 7, 'Présentez ce QR à l\'entrée', ['size' => 6.5, 'align' => 'center', 'color' => '#555555']),
                ];
                break;
            case 'membership':
                $settings['double'] = true;
                $settings['radius'] = 3;
                $settings['policy'] = 'multi';
                $settings['expiry_field'] = 'expires';
                $fields = ['name' => ['label' => 'Nom du membre', 'label_ar' => 'اسم العضو', 'sample' => 'Yasmine El Idrissi', 'required' => true],
                    'level' => ['label' => 'Niveau', 'sample' => 'GOLD', 'default' => 'STANDARD'],
                    'customer_id' => ['label' => 'N° client', 'sample' => 'C-00125'],
                    'expires' => ['label' => 'Expiration', 'type' => 'date', 'sample' => '2027-12-31']];
                $front = [
                    self::el('rect', -2, -2, 89.6, 57.98, ['fill' => 'brand'], 'Fond'),
                    self::el('ellipse', 50, -25, 70, 70, ['fill' => 'brand2'], 'Décor'),
                    self::el('image', 5, 5, 24, 12, ['src' => 'logo'], 'Logo'),
                    self::text(5, 20, 60, 5, 'CARTE DE MEMBRE · بطاقة العضوية', ['size' => 7, 'bold' => true, 'color' => '#ffffff']),
                    self::el('field', 5, 30, 60, 7, ['text' => '{field.name}', 'size' => 12, 'bold' => true, 'color' => '#ffffff'], 'Nom'),
                    self::el('field', 5, 38, 30, 5, ['text' => '{field.level}', 'size' => 8, 'bold' => true, 'color' => 'brand2'], 'Niveau'),
                    self::el('serial', 5, 45, 50, 5, ['size' => 9, 'color' => '#ffffff'], 'N°'),
                    self::el('field', 50, 45, 32, 5, ['text' => 'Exp. {field.expires}', 'size' => 7, 'color' => '#ffffff', 'align' => 'right'], 'Expiration'),
                ];
                $back = [
                    self::el('rect', -2, 6, 89.6, 9, ['fill' => '#222222'], 'Bande'),
                    self::el('qrcode', 5, 19, 26, 26, ['content' => '{verify_url}', 'quiet' => 1], 'QR'),
                    self::text(35, 19, 47, 5, 'N° client : {field.customer_id}', ['size' => 7]),
                    self::el('barcode', 35, 26, 47, 14, ['symbology' => 'code128', 'content' => '{serial}'], 'Code-barres'),
                    self::text(5, 46, 77, 5, '{company.name} · {company.phone} · {company.website}', ['size' => 6, 'color' => '#555555', 'align' => 'center']),
                ];
                break;
            case 'warranty':
                $settings['double'] = true;
                $settings['policy'] = 'multi';
                $settings['expiry_field'] = 'warranty_end';
                $fields = ['product' => ['label' => 'Produit', 'sample' => 'Imprimante DTF 60 cm'], 'product_code' => ['label' => 'Réf. produit', 'sample' => 'DTF-600'],
                    'customer' => ['label' => 'Client', 'sample' => 'Atlas Print SARL'], 'warranty_end' => ['label' => 'Fin de garantie', 'type' => 'date', 'sample' => '2028-06-30']];
                $front = [
                    self::el('rect', -2, -2, 109, 16, ['fill' => 'brand'], 'Bandeau'),
                    self::el('image', 5, 2, 22, 10, ['src' => 'logo'], 'Logo'),
                    self::text(30, 2, 70, 10, 'CERTIFICAT DE GARANTIE', ['size' => 12, 'bold' => true, 'color' => '#ffffff', 'valign' => 'middle', 'fit' => true]),
                    self::text(5, 19, 30, 4, 'Produit', ['size' => 6.5, 'color' => '#667085']),
                    self::el('field', 5, 23, 95, 6, ['text' => '{field.product} ({field.product_code})', 'size' => 9.5, 'bold' => true], 'Produit'),
                    self::text(5, 31, 30, 4, 'Client', ['size' => 6.5, 'color' => '#667085']),
                    self::el('field', 5, 35, 95, 6, ['text' => '{field.customer}', 'size' => 9.5], 'Client'),
                    self::text(5, 43, 50, 4, 'Garantie valable jusqu\'au', ['size' => 6.5, 'color' => '#667085']),
                    self::el('field', 5, 47, 50, 6, ['text' => '{field.warranty_end}', 'size' => 10, 'bold' => true, 'color' => 'brand'], 'Fin'),
                    self::text(5, 57, 50, 4, 'N° de série', ['size' => 6.5, 'color' => '#667085']),
                    self::el('serial', 5, 61, 55, 7, ['size' => 11], 'N°'),
                    self::el('qrcode', 74, 42, 27, 27, ['content' => '{verify_url}', 'quiet' => 1], 'QR'),
                ];
                $back = [
                    self::text(5, 5, 95, 6, 'Conditions de garantie', ['size' => 10, 'bold' => true, 'color' => 'brand']),
                    self::text(5, 13, 95, 40, "La garantie couvre les défauts de fabrication dans des conditions normales d'utilisation. Elle ne couvre pas la casse, l'usure normale ni les consommables. Présentez cette carte et la facture pour toute intervention. Scannez le QR code au recto pour vérifier l'authenticité de la garantie.", ['size' => 7, 'lh' => 1.35, 'color' => '#333333']),
                    self::el('barcode', 5, 55, 60, 14, ['symbology' => 'code128', 'content' => '{serial}'], 'Code-barres'),
                    self::text(68, 58, 33, 10, '{company.name}' . "\n" . '{company.phone}', ['size' => 6.5, 'align' => 'right', 'color' => '#555555']),
                ];
                break;
            case 'coupon':
                $settings['policy'] = 'redeem';
                $settings['expiry_field'] = 'expires';
                $fields = ['discount' => ['label' => 'Remise', 'default' => '-20 %', 'sample' => '-20 %'], 'expires' => ['label' => 'Expiration', 'type' => 'date', 'sample' => '2027-03-31']];
                $front = [
                    self::el('rect', -2, -2, 103, 54, ['fill' => '#fff7e6'], 'Fond'),
                    self::el('rect', 3, 3, 93, 44, ['stroke' => 'brand2', 'stroke_w' => 0.6, 'dash' => 'dashed', 'fill' => null, 'radius' => 3], 'Cadre'),
                    self::el('image', 8, 7, 22, 11, ['src' => 'logo'], 'Logo'),
                    self::el('field', 8, 19, 50, 17, ['text' => '{field.discount}', 'size' => 30, 'bold' => true, 'color' => 'brand', 'fit' => true], 'Remise'),
                    self::text(8, 36, 55, 5, 'sur votre prochaine commande', ['size' => 7.5, 'color' => '#444444']),
                    self::el('field', 8, 41, 55, 4, ['text' => 'Valable jusqu\'au {field.expires}', 'size' => 6.5, 'color' => '#777777'], 'Validité'),
                    self::el('qrcode', 66, 7, 25, 25, ['content' => '{verify_url}', 'quiet' => 1], 'QR'),
                    self::el('serial', 62, 34, 32, 6, ['size' => 9, 'align' => 'center'], 'Code'),
                ];
                break;
            case 'voucher':
                $settings['bleed'] = 3;
                $settings['policy'] = 'redeem';
                $settings['expiry_field'] = 'expires';
                $fields = ['amount' => ['label' => 'Montant', 'default' => '500 DH', 'sample' => '500 DH'], 'beneficiary' => ['label' => 'Bénéficiaire', 'sample' => 'Salma Benali'],
                    'expires' => ['label' => 'Expiration', 'type' => 'date', 'sample' => '2027-06-30']];
                $front = [
                    self::el('rect', -3, -3, 216, 105, ['fill' => 'brand'], 'Fond'),
                    self::el('rect', 140, -3, 73, 105, ['fill' => 'brand2'], 'Panneau'),
                    self::el('image', 10, 8, 34, 16, ['src' => 'logo'], 'Logo'),
                    self::text(10, 30, 125, 14, 'BON CADEAU', ['size' => 30, 'bold' => true, 'color' => '#ffffff']),
                    self::text(10, 45, 125, 8, 'قسيمة هدية', ['size' => 16, 'color' => '#ffffff', 'dir' => 'rtl', 'align' => 'start']),
                    self::text(10, 60, 40, 5, 'Offert à', ['size' => 8, 'color' => '#dde3f0']),
                    self::el('field', 10, 65, 125, 9, ['text' => '{field.beneficiary}', 'size' => 15, 'bold' => true, 'color' => '#ffffff'], 'Bénéficiaire'),
                    self::el('field', 10, 82, 125, 6, ['text' => 'Valable jusqu\'au {field.expires} · {company.name}', 'size' => 8, 'color' => '#dde3f0'], 'Validité'),
                    self::el('field', 145, 10, 60, 18, ['text' => '{field.amount}', 'size' => 28, 'bold' => true, 'color' => '#ffffff', 'align' => 'center'], 'Montant'),
                    self::el('qrcode', 155, 32, 40, 40, ['content' => '{verify_url}', 'quiet' => 2], 'QR'),
                    self::el('serial', 145, 76, 60, 8, ['size' => 11, 'align' => 'center', 'color' => '#ffffff'], 'N°'),
                ];
                break;
            case 'parking':
                $settings['policy'] = 'single_use';
                $fields = ['place' => ['label' => 'Parking', 'default' => 'Parking principal', 'sample' => 'Parking principal'], 'date' => ['label' => 'Date', 'type' => 'date', 'sample' => '15/07/2026']];
                $front = [
                    self::el('rect', -2, -2, 84, 14, ['fill' => '#1d4ed8'], 'Bandeau'),
                    self::text(4, 1, 12, 10, 'P', ['size' => 24, 'bold' => true, 'color' => '#ffffff', 'valign' => 'middle']),
                    self::el('field', 16, 1, 60, 10, ['text' => '{field.place}', 'size' => 11, 'bold' => true, 'color' => '#ffffff', 'valign' => 'middle', 'fit' => true], 'Parking'),
                    self::el('field', 4, 15, 40, 5, ['text' => 'Date : {field.date}', 'size' => 8], 'Date'),
                    self::el('serial', 4, 21, 50, 7, ['size' => 13], 'N°'),
                    self::el('barcode', 4, 30, 50, 16, ['symbology' => 'code128', 'content' => '{serial}'], 'Code-barres'),
                    self::el('qrcode', 57, 22, 19, 19, ['content' => '{verify_url}', 'quiet' => 1], 'QR'),
                    self::text(54, 42, 24, 5, 'Ticket unique', ['size' => 6, 'align' => 'center', 'color' => '#555555']),
                ];
                break;
            case 'label':
                $settings['bleed'] = 1;
                $settings['safe'] = 2;
                $settings['radius'] = 2;
                $settings['policy'] = 'multi';
                $settings['verify'] = false;
                $fields = ['product' => ['label' => 'Produit', 'sample' => 'Mug céramique 330 ml'], 'sku' => ['label' => 'Référence', 'sample' => 'MUG-330-W'],
                    'ean' => ['label' => 'EAN-13', 'sample' => '611123456789']];
                $front = [
                    self::el('field', 3, 3, 64, 6, ['text' => '{field.product}', 'size' => 8.5, 'bold' => true, 'fit' => true], 'Produit'),
                    self::el('field', 3, 9, 40, 4, ['text' => 'Réf. {field.sku}', 'size' => 6.5, 'color' => '#555555'], 'Référence'),
                    self::el('serial', 3, 13, 40, 4, ['text' => 'S/N {serial}', 'size' => 6.5, 'bold' => false], 'N° de série'),
                    self::el('barcode', 3, 18, 40, 19, ['symbology' => 'ean13', 'content' => '{field.ean}'], 'EAN-13'),
                    self::el('qrcode', 46, 15, 21, 21, ['content' => '{serial}', 'quiet' => 1], 'QR'),
                ];
                break;
            case 'sticker':
                $settings['bleed'] = 1;
                $settings['safe'] = 1.5;
                $settings['radius'] = 1.5;
                $settings['policy'] = 'multi';
                $settings['verify'] = false;
                $front = [
                    self::el('barcode', 2, 2, 36, 11, ['symbology' => 'code128', 'content' => '{serial}', 'text' => false], 'Code-barres'),
                    self::el('serial', 2, 13.5, 36, 4.5, ['size' => 8, 'align' => 'center'], 'N°'),
                ];
                break;
        }
        foreach ($fields as $k => &$f) {
            $f = ['key' => $k] + $f;
        }
        unset($f);
        return ['name' => $name, 'preset' => $code, 'w' => $w, 'h' => $h, 'settings' => $settings, 'fields' => $fields,
            'sides' => [['bg' => null, 'elements' => $front], ['bg' => null, 'elements' => $back]]];
    }
}
