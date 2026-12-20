<?php
declare(strict_types=1);

namespace App\Services\Qr;

use App\Core\Auth;
use App\Core\Database;

/**
 * Bibliothèque de modèles : 11 modèles système (créés au premier accès, idempotent) et modèles de marque
 * enregistrés depuis un QR. Un modèle fournit le type, le mode, des données d'exemple et le design.
 */
final class QrTemplates
{
    private static bool $ensured = false;

    private static function db(): Database
    {
        return Database::instance();
    }

    /** Modèles système. Chaque design respecte les règles de contraste (aucun avertissement à l'analyse). */
    public static function starters(): array
    {
        $navy = '#1f3a93';
        return [
            ['code' => 'sys_business_card', 'name' => 'Carte de visite (vCard)', 'name_ar' => 'بطاقة زيارة (vCard)', 'use_case' => 'business_card',
                'description' => 'Contact enregistrable en un scan, au dos d\'une carte de visite.', 'qr_type' => 'vcard', 'mode' => 'static',
                'data' => ['first_name' => 'Prénom', 'last_name' => 'Nom', 'org' => 'Société', 'job_title' => 'Fonction', 'mobile' => '0600000000', 'email' => 'contact@example.com'],
                'design' => ['module' => 'rounded', 'eye_outer' => 'rounded', 'eye_inner' => 'rounded', 'fg' => $navy, 'ecc' => 'Q', 'size_mm' => 22]],
            ['code' => 'sys_whatsapp', 'name' => 'Contact WhatsApp', 'name_ar' => 'تواصل واتساب', 'use_case' => 'whatsapp',
                'description' => 'Ouvre une discussion WhatsApp avec un message pré-rempli.', 'qr_type' => 'whatsapp', 'mode' => 'static',
                'data' => ['phone' => '0600000000', 'message' => 'Bonjour, je souhaite des informations.'],
                'design' => ['module' => 'dots', 'eye_outer' => 'circle', 'eye_inner' => 'circle', 'fg' => '#075e54', 'frame' => 'banner_bottom', 'frame_color' => '#075e54',
                    'caption' => 'WHATSAPP', 'cta' => 'Scannez pour nous écrire', 'size_mm' => 35]],
            ['code' => 'sys_menu', 'name' => 'Menu de restaurant', 'name_ar' => 'قائمة المطعم', 'use_case' => 'menu',
                'description' => 'Menu digital modifiable sans réimprimer (QR dynamique).', 'qr_type' => 'menu', 'mode' => 'dynamic',
                'data' => ['url' => 'https://www.example.com/menu', 'restaurant' => 'Restaurant'],
                'design' => ['module' => 'extra_rounded', 'eye_outer' => 'rounded', 'eye_inner' => 'circle', 'fg' => '#3e2723', 'frame' => 'banner_bottom', 'frame_color' => '#3e2723',
                    'caption' => 'MENU', 'cta' => 'Scannez pour voir le menu', 'size_mm' => 40]],
            ['code' => 'sys_packaging', 'name' => 'Emballage produit', 'name_ar' => 'تغليف المنتج', 'use_case' => 'packaging',
                'description' => 'Petit QR pour étiquette ou emballage, renvoie vers la fiche produit.', 'qr_type' => 'product', 'mode' => 'dynamic',
                'data' => ['name' => 'Produit', 'url' => 'https://www.example.com/produit'],
                'design' => ['module' => 'square', 'fg' => '#000000', 'ecc' => 'M', 'quiet' => 3, 'size_mm' => 18]],
            ['code' => 'sys_authenticity', 'name' => 'Authenticité produit', 'name_ar' => 'أصالة المنتج', 'use_case' => 'authenticity',
                'description' => 'Page de vérification d\'authenticité, désactivable à distance.', 'qr_type' => 'url', 'mode' => 'dynamic',
                'data' => ['url' => 'https://www.example.com/verifier'],
                'design' => ['module' => 'square', 'eye_outer' => 'square', 'fg' => '#1b2631', 'ecc' => 'H', 'frame' => 'border', 'frame_color' => '#1b2631',
                    'caption' => 'AUTHENTIQUE', 'size_mm' => 25]],
            ['code' => 'sys_social', 'name' => 'Réseaux sociaux', 'name_ar' => 'شبكات التواصل', 'use_case' => 'social',
                'description' => 'Profil Instagram, Facebook ou TikTok.', 'qr_type' => 'social', 'mode' => 'dynamic',
                'data' => ['network' => 'instagram', 'handle' => 'hocreative'],
                'design' => ['module' => 'dots', 'eye_outer' => 'rounded', 'eye_inner' => 'rounded', 'gradient' => 'linear', 'fg' => '#6a1b9a', 'fg2' => '#ad1457', 'angle' => 45,
                    'frame' => 'banner_bottom', 'frame_color' => '#6a1b9a', 'caption' => 'SUIVEZ-NOUS', 'size_mm' => 35]],
            ['code' => 'sys_ticket', 'name' => 'Billet d\'événement', 'name_ar' => 'تذكرة حدث', 'use_case' => 'ticket',
                'description' => 'Événement ajouté à l\'agenda du téléphone.', 'qr_type' => 'event', 'mode' => 'static',
                'data' => ['title' => 'Événement', 'start' => date('Y-m-d', strtotime('+30 days')) . 'T19:00', 'end' => date('Y-m-d', strtotime('+30 days')) . 'T23:00', 'location' => 'Casablanca'],
                'design' => ['module' => 'square', 'fg' => '#000000', 'frame' => 'banner_top', 'frame_color' => '#c0392b', 'caption' => 'ENTRÉE', 'ecc' => 'Q', 'size_mm' => 28]],
            ['code' => 'sys_wifi', 'name' => 'Accès Wi-Fi', 'name_ar' => 'الولوج إلى الواي فاي', 'use_case' => 'wifi',
                'description' => 'Connexion au réseau Wi-Fi sans saisir le mot de passe.', 'qr_type' => 'wifi', 'mode' => 'static',
                'data' => ['ssid' => 'MonReseau', 'auth' => 'WPA', 'password' => 'motdepasse'],
                'design' => ['module' => 'rounded', 'eye_outer' => 'rounded', 'eye_inner' => 'rounded', 'fg' => $navy, 'frame' => 'banner_bottom', 'frame_color' => $navy,
                    'caption' => 'WI-FI GRATUIT', 'cta' => 'Scannez pour vous connecter', 'size_mm' => 40]],
            ['code' => 'sys_maps', 'name' => 'Localisation Google Maps', 'name_ar' => 'الموقع على خرائط جوجل', 'use_case' => 'maps',
                'description' => 'Itinéraire vers la boutique.', 'qr_type' => 'maps', 'mode' => 'dynamic',
                'data' => ['query' => 'HO CREATIVE Casablanca'],
                'design' => ['module' => 'square', 'eye_outer' => 'leaf', 'eye_inner' => 'leaf', 'fg' => '#922b21', 'frame' => 'banner_bottom', 'frame_color' => '#922b21',
                    'caption' => 'NOUS TROUVER', 'size_mm' => 35]],
            ['code' => 'sys_review', 'name' => 'Avis client', 'name_ar' => 'رأي الزبون', 'use_case' => 'review',
                'description' => 'Lien direct vers la page d\'avis Google.', 'qr_type' => 'url', 'mode' => 'dynamic',
                'data' => ['url' => 'https://g.page/r/exemple/review'],
                'design' => ['module' => 'rounded', 'eye_outer' => 'circle', 'eye_inner' => 'circle', 'fg' => $navy, 'eye_color' => '#7e5109', 'frame' => 'banner_bottom',
                    'frame_color' => $navy, 'caption' => 'VOTRE AVIS', 'cta' => 'Laissez-nous un avis', 'size_mm' => 35]],
            ['code' => 'sys_website', 'name' => 'Promotion site web', 'name_ar' => 'ترويج الموقع', 'use_case' => 'website',
                'description' => 'Campagne vers le site, destination modifiable.', 'qr_type' => 'url', 'mode' => 'dynamic',
                'data' => ['url' => 'https://www.example.com'],
                'design' => ['module' => 'extra_rounded', 'eye_outer' => 'rounded', 'eye_inner' => 'rounded', 'gradient' => 'linear', 'fg' => $navy, 'fg2' => '#0e6655', 'angle' => 45,
                    'frame' => 'banner_bottom', 'frame_color' => $navy, 'caption' => 'VISITEZ NOTRE SITE', 'size_mm' => 35]],
        ];
    }

    public static function ensure(): void
    {
        if (self::$ensured) {
            return;
        }
        self::$ensured = true;
        $have = array_flip(array_column(self::db()->fetchAll('SELECT code FROM qr_code_templates WHERE is_system = 1'), 'code'));
        foreach (self::starters() as $s) {
            if (isset($have[$s['code']])) {
                continue;
            }
            self::db()->query('INSERT IGNORE INTO qr_code_templates (code, name, name_ar, description, qr_type, mode, data_json, design_json, use_case, is_system)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1)', [$s['code'], $s['name'], $s['name_ar'], $s['description'], $s['qr_type'], $s['mode'],
                json_encode($s['data'], JSON_UNESCAPED_UNICODE), json_encode(QrDesign::normalize($s['design']), JSON_UNESCAPED_UNICODE), $s['use_case']]);
        }
    }

    public static function list(?int $customerId = null): array
    {
        self::ensure();
        $rows = self::db()->fetchAll('SELECT t.*, c.full_name AS customer_name, (SELECT COUNT(*) FROM qr_codes q WHERE q.template_id = t.id) AS uses
            FROM qr_code_templates t LEFT JOIN customers c ON c.id = t.customer_id WHERE t.is_active = 1'
            . ($customerId ? ' AND (t.customer_id IS NULL OR t.customer_id = ' . (int) $customerId . ')' : '') . ' ORDER BY t.is_system DESC, t.name');
        return array_map([self::class, 'hydrate'], $rows);
    }

    public static function get(int $id): ?array
    {
        self::ensure();
        $r = self::db()->fetch('SELECT * FROM qr_code_templates WHERE id = ? AND is_active = 1', [$id]);
        return $r ? self::hydrate($r) : null;
    }

    private static function hydrate(array $r): array
    {
        $r['data'] = json_decode((string) $r['data_json'], true) ?: [];
        $r['design'] = QrDesign::normalize(json_decode((string) $r['design_json'], true) ?: []);
        if ($r['logo_asset_id']) {
            $r['design']['logo']['asset_id'] = (int) $r['logo_asset_id'];
        }
        return $r;
    }

    /** Enregistre le contenu et le design d'un QR comme modèle de marque. */
    public static function saveFromQr(int $qrId, string $name, bool $withCustomer): int
    {
        $q = QrCodes::find($qrId);
        $name = mb_substr(trim($name), 0, 150);
        if ($name === '') {
            throw new QrValidationException(['name' => 'required']);
        }
        $id = self::db()->insert('qr_code_templates', ['code' => 'tpl_' . bin2hex(random_bytes(6)), 'name' => $name, 'description' => mb_substr('Depuis ' . $q['number'], 0, 255),
            'qr_type' => $q['qr_type'], 'mode' => $q['mode'], 'data_json' => json_encode($q['data'], JSON_UNESCAPED_UNICODE),
            'design_json' => json_encode($q['design'], JSON_UNESCAPED_UNICODE), 'use_case' => 'custom', 'is_system' => 0,
            'customer_id' => $withCustomer ? $q['customer_id'] : null, 'logo_asset_id' => $q['logo_asset_id'], 'created_by' => Auth::id()]);
        QrLog::log('template_save', 'Modèle « ' . $name . ' » enregistré depuis ' . $q['number'], $qrId);
        return $id;
    }

    public static function delete(int $id): void
    {
        $t = self::get($id);
        if (!$t) {
            throw new \DomainException(t('qr.err.not_found'));
        }
        if ((int) $t['is_system']) {
            throw new \DomainException(t('qr.err.system_template'));
        }
        self::db()->update('qr_code_templates', ['is_active' => 0], 'id = :id', ['id' => $id]);
        QrLog::log('template_delete', 'Modèle retiré : ' . $t['name']);
    }
}
