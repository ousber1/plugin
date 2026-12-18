<?php
declare(strict_types=1);

namespace App\Services\BonDesigner;

use App\Core\Settings;

/**
 * Profil société des bons : réutilise les paramètres « Entreprise » (aucune donnée en double).
 * Une modification est reprise par tous les modèles (placeholders {company.*}) sans les redessiner.
 */
final class BonCompany
{
    public const KEYS = [
        'name' => 'business_name', 'name_ar' => 'business_name_ar', 'activity' => 'business_activity', 'activity_ar' => 'business_activity_ar',
        'address' => 'business_address', 'address_ar' => 'business_address_ar', 'city' => 'business_city', 'phone' => 'business_phone',
        'phone2' => 'business_phone2', 'whatsapp' => 'business_whatsapp', 'email' => 'business_email', 'website' => 'business_website',
        'ice' => 'business_ice', 'if' => 'business_if', 'rc' => 'business_rc', 'patente' => 'business_patente', 'slogan' => 'business_slogan',
        'brand' => 'brand_color_primary', 'brand2' => 'brand_color_secondary',
    ];

    public static function profile(): array
    {
        $out = [];
        foreach (self::KEYS as $k => $setting) {
            $out[$k] = trim((string) Settings::get($setting, ''));
        }
        foreach (['brand' => '#1f3a93', 'brand2' => '#f39c12'] as $k => $def) {
            if (!preg_match('/^#[0-9a-f]{6}$/i', $out[$k])) {
                $out[$k] = $def;
            }
        }
        $logo = trim((string) Settings::get('business_logo', ''));
        $out['logo'] = $logo;
        $out['logo_path'] = null;
        if ($logo !== '' && !str_contains($logo, '..')) {
            $p = BASE_PATH . '/assets/' . ltrim($logo, '/');
            $out['logo_path'] = is_file($p) ? $p : null;
        }
        return $out;
    }

    /** Placeholders proposés dans le concepteur. */
    public static function placeholders(): array
    {
        $c = [];
        foreach (array_keys(self::KEYS) as $k) {
            if ($k !== 'brand' && $k !== 'brand2') {
                $c[] = '{company.' . $k . '}';
            }
        }
        return array_merge(['{number}', '{copy_label}', '{copy_label_ar}', '{footer}', '{page}', '{pages}', '{date}', '{series}', '{sheet}', '{sheets}', '{doc_title}', '{total}', '{total_words}'], $c);
    }
}
