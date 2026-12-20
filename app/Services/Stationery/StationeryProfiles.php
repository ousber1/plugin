<?php
declare(strict_types=1);

namespace App\Services\Stationery;

use App\Core\AuditLog;
use App\Core\Auth;
use App\Core\Database;
use App\Services\BonDesigner\BonAssets;

/**
 * Profils de marque client : identité réutilisable (société, logo, ICE / IF / RC, couleurs, police, réseaux).
 * Un client peut en avoir plusieurs (succursales, enseignes). Les informations médicales ne sont jamais
 * inventées : elles sont saisies à partir des pièces du praticien et vérifiées par un membre habilité.
 */
final class StationeryProfiles
{
    public const SOCIALS = ['facebook', 'instagram', 'linkedin', 'whatsapp', 'tiktok'];

    private static function db(): Database
    {
        return Database::instance();
    }

    public static function forCustomer(int $customerId): array
    {
        return self::db()->fetchAll('SELECT * FROM stationery_customer_profiles WHERE customer_id = ? AND deleted_at IS NULL ORDER BY is_default DESC, label', [$customerId]);
    }

    public static function find(int $id): ?array
    {
        return self::db()->fetch('SELECT p.*, COALESCE(NULLIF(c.company_name, \'\'), c.full_name) AS customer_name, c.code AS customer_code, u.full_name AS verifier_name
            FROM stationery_customer_profiles p JOIN customers c ON c.id = p.customer_id LEFT JOIN users u ON u.id = p.medical_verified_by
            WHERE p.id = ? AND p.deleted_at IS NULL', [$id]);
    }

    public static function get(int $id): array
    {
        return self::find($id) ?? throw new \DomainException(t('st.err.profile_not_found'));
    }

    public static function search(string $q, int $limit = 50, int $offset = 0): array
    {
        $w = 'p.deleted_at IS NULL';
        $params = [];
        if ($q !== '') {
            $w .= ' AND (p.company_name LIKE ? OR p.label LIKE ? OR c.full_name LIKE ? OR c.company_name LIKE ? OR p.ice LIKE ?)';
            $like = '%' . $q . '%';
            $params = [$like, $like, $like, $like, $like];
        }
        return [
            'rows' => self::db()->fetchAll("SELECT p.*, COALESCE(NULLIF(c.company_name, ''), c.full_name) AS customer_name,
                    (SELECT COUNT(*) FROM stationery_designs d WHERE d.profile_id = p.id AND d.deleted_at IS NULL) AS designs
                FROM stationery_customer_profiles p JOIN customers c ON c.id = p.customer_id WHERE {$w} ORDER BY p.updated_at DESC, p.id DESC LIMIT {$limit} OFFSET {$offset}", $params),
            'total' => (int) self::db()->fetchColumn("SELECT COUNT(*) FROM stationery_customer_profiles p JOIN customers c ON c.id = p.customer_id WHERE {$w}", $params),
        ];
    }

    private static function s(array $in, string $k, int $max): ?string
    {
        $v = trim((string) ($in[$k] ?? ''));
        $v = preg_replace('/[\x00-\x1F\x7F]/u', ' ', $v) ?? '';
        return $v === '' ? null : mb_substr($v, 0, $max);
    }

    public static function input(array $in): array
    {
        $company = self::s($in, 'company_name', 190);
        if (!$company) {
            throw new \DomainException(t('st.err.company_required'));
        }
        $email = self::s($in, 'email', 190);
        if ($email && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new \DomainException(t('st.err.email_invalid'));
        }
        $site = self::s($in, 'website', 190);
        if ($site && !preg_match('#^(https?://)?[a-z0-9.-]+\.[a-z]{2,}(/\S*)?$#i', $site)) {
            throw new \DomainException(t('st.err.website_invalid'));
        }
        $ice = self::s($in, 'ice', 30);
        if ($ice && !preg_match('/^\d{15}$/', $ice)) {
            throw new \DomainException(t('st.err.ice_invalid'));
        }
        $socials = [];
        foreach (self::SOCIALS as $k) {
            $v = self::s(is_array($in['socials'] ?? null) ? $in['socials'] : [], $k, 120);
            if ($v) {
                $socials[$k] = $v;
            }
        }
        $font = (string) ($in['font_family'] ?? 'sans');
        $color = static fn($c, $d) => is_string($c) && preg_match('/^#[0-9a-f]{6}$/i', $c) ? strtolower($c) : $d;
        return [
            'label' => self::s($in, 'label', 120) ?? $company,
            'company_name' => $company, 'company_name_ar' => self::s($in, 'company_name_ar', 190),
            'activity' => self::s($in, 'activity', 190), 'activity_ar' => self::s($in, 'activity_ar', 190),
            'address' => self::s($in, 'address', 255), 'address_ar' => self::s($in, 'address_ar', 255), 'city' => self::s($in, 'city', 100),
            'phone' => self::s($in, 'phone', 40), 'phone2' => self::s($in, 'phone2', 40), 'email' => $email, 'website' => $site,
            'ice' => $ice, 'if_number' => self::s($in, 'if_number', 30), 'rc' => self::s($in, 'rc', 40), 'patente' => self::s($in, 'patente', 40),
            'cnss' => self::s($in, 'cnss', 40),
            'brand_color' => $color($in['brand_color'] ?? null, '#1f3a93'), 'brand2_color' => $color($in['brand2_color'] ?? null, '#f39c12'),
            'font_family' => preg_match('/^(sans|serif|mono|cf_\d{1,6})$/', $font) ? $font : 'sans',
            'socials' => $socials ? json_encode($socials, JSON_UNESCAPED_UNICODE) : null,
            'preferences' => json_encode(['language' => in_array($in['pref_language'] ?? '', ['fr', 'ar', 'mixed'], true) ? $in['pref_language'] : 'fr',
                'notes' => self::s($in, 'pref_notes', 500)], JSON_UNESCAPED_UNICODE),
            'authorized_contact' => self::s($in, 'authorized_contact', 150), 'authorized_phone' => self::s($in, 'authorized_phone', 40),
            'is_medical' => !empty($in['is_medical']) ? 1 : 0,
            'medical_title' => self::s($in, 'medical_title', 150), 'medical_specialty' => self::s($in, 'medical_specialty', 150),
            'medical_registration' => self::s($in, 'medical_registration', 80),
        ];
    }

    public static function save(?int $id, int $customerId, array $in): int
    {
        $db = self::db();
        if (!$db->fetchColumn('SELECT id FROM customers WHERE id = ? AND deleted_at IS NULL', [$customerId])) {
            throw new \DomainException(t('st.err.customer_required'));
        }
        $row = self::input($in);
        return $db->transaction(static function (Database $db) use ($id, $customerId, $row, $in): int {
            if ($id) {
                $old = $db->fetch('SELECT * FROM stationery_customer_profiles WHERE id = ? AND customer_id = ? AND deleted_at IS NULL FOR UPDATE', [$id, $customerId])
                    ?? throw new \DomainException(t('st.err.profile_not_found'));
                // Toute modification des données médicales annule la vérification précédente
                foreach (['is_medical', 'medical_title', 'medical_specialty', 'medical_registration', 'company_name'] as $k) {
                    if ((string) $old[$k] !== (string) $row[$k]) {
                        $row['medical_verified_by'] = null;
                        $row['medical_verified_at'] = null;
                        $row['medical_verification'] = null;
                        break;
                    }
                }
                $db->update('stationery_customer_profiles', $row, 'id = :id', ['id' => $id]);
            } else {
                $first = !$db->fetchColumn('SELECT id FROM stationery_customer_profiles WHERE customer_id = ? AND deleted_at IS NULL', [$customerId]);
                $id = $db->insert('stationery_customer_profiles', $row + ['customer_id' => $customerId, 'is_default' => $first ? 1 : 0, 'created_by' => Auth::id()]);
            }
            if (!empty($in['is_default'])) {
                $db->query('UPDATE stationery_customer_profiles SET is_default = (id = ?) WHERE customer_id = ?', [$id, $customerId]);
            }
            return (int) $id;
        });
    }

    /** Pré-remplit un profil depuis la fiche client POS (aucune double saisie). */
    public static function fromCustomer(int $customerId): array
    {
        $c = self::db()->fetch('SELECT * FROM customers WHERE id = ? AND deleted_at IS NULL', [$customerId]) ?? throw new \DomainException(t('st.err.customer_required'));
        $name = ($c['company_name'] ?? '') ?: (string) $c['full_name'];
        return ['label' => $name, 'company_name' => $name, 'address' => $c['address'] ?? null,
            'city' => $c['city'] ?? null, 'phone' => $c['phone'] ?? null, 'email' => $c['email'] ?? null, 'ice' => $c['ice'] ?? null,
            'if_number' => $c['if_number'] ?? null, 'rc' => $c['rc'] ?? null];
    }

    public static function setLogo(int $id, string $tmp, int $size): void
    {
        $p = self::get($id);
        $asset = BonAssets::store($tmp, $size);
        self::db()->update('stationery_customer_profiles', ['logo' => $asset], 'id = :id', ['id' => $id]);
        AuditLog::log('update', 'stationery', 'stationery_profile', $id, 'Logo du profil ' . $p['label'] . ' remplacé');
    }

    /** Vérification d'un professionnel de santé (pièce présentée, auteur, date). */
    public static function verifyMedical(int $id, string $evidence): void
    {
        $p = self::get($id);
        $evidence = trim($evidence);
        if (!(int) $p['is_medical']) {
            throw new \DomainException(t('st.err.not_medical'));
        }
        if (mb_strlen($evidence) < 5 || !$p['medical_title'] || !$p['medical_registration']) {
            throw new \DomainException(t('st.err.medical_evidence'));
        }
        self::db()->update('stationery_customer_profiles', ['medical_verified_by' => Auth::id(), 'medical_verified_at' => date('Y-m-d H:i:s'),
            'medical_verification' => mb_substr($evidence, 0, 255)], 'id = :id', ['id' => $id]);
        AuditLog::log('update', 'stationery', 'stationery_profile', $id, 'Qualité de professionnel de santé vérifiée : ' . mb_substr($evidence, 0, 120));
    }

    public static function medicalVerified(?array $p): bool
    {
        return $p && (int) ($p['is_medical'] ?? 0) === 1 && !empty($p['medical_verified_at']) && !empty($p['medical_verified_by']);
    }

    public static function delete(int $id): void
    {
        $p = self::get($id);
        self::db()->update('stationery_customer_profiles', ['deleted_at' => date('Y-m-d H:i:s'), 'is_default' => 0], 'id = :id', ['id' => $id]);
        AuditLog::log('delete', 'stationery', 'stationery_profile', $id, 'Profil ' . $p['label'] . ' supprimé');
    }

    /** Données « société » pour le moteur de rendu (couleurs de marque, logo, nom). */
    public static function company(?array $p): array
    {
        $logo = $p && !empty($p['logo']) ? BonAssets::path((string) $p['logo']) : null;
        return ['name' => $p['company_name'] ?? '', 'brand' => $p['brand_color'] ?? '#1f3a93', 'brand2' => $p['brand2_color'] ?? '#f39c12', 'logo_path' => $logo];
    }

    /** Valeurs des champs {{…}} pour un profil et un client. */
    public static function values(?array $p, ?array $customer): array
    {
        $soc = $p && !empty($p['socials']) ? (json_decode((string) $p['socials'], true) ?: []) : [];
        $med = self::medicalVerified($p);
        return [
            'company_name' => $p['company_name'] ?? '', 'company_name_ar' => $p['company_name_ar'] ?? '',
            'company_activity' => $p['activity'] ?? '', 'company_activity_ar' => $p['activity_ar'] ?? '',
            'company_address' => $p['address'] ?? '', 'company_address_ar' => $p['address_ar'] ?? '', 'company_city' => $p['city'] ?? '',
            'company_phone' => $p['phone'] ?? '', 'company_phone2' => $p['phone2'] ?? '', 'company_email' => $p['email'] ?? '',
            'company_website' => $p['website'] ?? '', 'company_ice' => $p['ice'] ?? '', 'company_if' => $p['if_number'] ?? '', 'company_rc' => $p['rc'] ?? '',
            'company_patente' => $p['patente'] ?? '', 'company_cnss' => $p['cnss'] ?? '', 'company_logo' => '',
            'company_facebook' => $soc['facebook'] ?? '', 'company_instagram' => $soc['instagram'] ?? '', 'company_linkedin' => $soc['linkedin'] ?? '',
            'company_whatsapp' => $soc['whatsapp'] ?? '', 'authorized_contact' => $p['authorized_contact'] ?? '',
            'customer_name' => ($customer['company_name'] ?? '') ?: ($customer['full_name'] ?? ''), 'customer_address' => $customer['address'] ?? '', 'customer_phone' => $customer['phone'] ?? '',
            // Jamais de titre ou de n° d'Ordre non vérifiés sur un document
            'medical_title' => $med ? (string) $p['medical_title'] : '', 'medical_specialty' => $med ? (string) $p['medical_specialty'] : '',
            'medical_registration' => $med ? (string) $p['medical_registration'] : '',
        ];
    }
}
