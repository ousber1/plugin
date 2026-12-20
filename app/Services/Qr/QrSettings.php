<?php
declare(strict_types=1);

namespace App\Services\Qr;

use App\Core\Auth;
use App\Core\Database;

/** Réglages du module (table qr_code_settings), avec valeurs par défaut sûres. */
final class QrSettings
{
    public const DEFAULTS = [
        'public_base_url' => '', 'min_module_mm' => '0.4', 'scan_distance_cm' => '30', 'default_ecc' => 'M', 'default_size_mm' => '30',
        'rate_limit_per_minute' => '30', 'scan_retention_days' => '395', 'blocked_domains' => '', 'max_bulk_rows' => '5000',
        'logo_max_kb' => '2048', 'document_max_kb' => '10240', 'trust_country_header' => '0',
    ];

    private static ?array $cache = null;

    public static function all(): array
    {
        if (self::$cache === null) {
            $rows = [];
            try {
                foreach (Database::instance()->fetchAll('SELECT setting_key, setting_value FROM qr_code_settings') as $r) {
                    $rows[$r['setting_key']] = (string) $r['setting_value'];
                }
            } catch (\Throwable) {
            }
            self::$cache = $rows + self::DEFAULTS;
        }
        return self::$cache;
    }

    public static function get(string $key): string
    {
        return (string) (self::all()[$key] ?? self::DEFAULTS[$key] ?? '');
    }

    public static function num(string $key): float
    {
        return (float) str_replace(',', '.', self::get($key));
    }

    public static function save(array $in): void
    {
        $clean = [
            'public_base_url' => rtrim(trim((string) ($in['public_base_url'] ?? '')), '/'),
            'min_module_mm' => (string) max(0.25, min(2.0, (float) str_replace(',', '.', (string) ($in['min_module_mm'] ?? '0.4')))),
            'scan_distance_cm' => (string) max(5, min(5000, (int) ($in['scan_distance_cm'] ?? 30))),
            'default_ecc' => in_array($in['default_ecc'] ?? '', QrDesign::ECC, true) ? $in['default_ecc'] : 'M',
            'default_size_mm' => (string) max(10, min(1000, (float) str_replace(',', '.', (string) ($in['default_size_mm'] ?? '30')))),
            'rate_limit_per_minute' => (string) max(5, min(1000, (int) ($in['rate_limit_per_minute'] ?? 30))),
            'scan_retention_days' => (string) max(30, min(3650, (int) ($in['scan_retention_days'] ?? 395))),
            'blocked_domains' => implode("\n", array_values(array_unique(array_filter(array_map(
                static fn($d) => strtolower(trim((string) $d, " .\t")), preg_split('/[\s,;]+/', (string) ($in['blocked_domains'] ?? ''))))))),
            'max_bulk_rows' => (string) max(10, min(20000, (int) ($in['max_bulk_rows'] ?? 5000))),
            'logo_max_kb' => (string) max(100, min(10240, (int) ($in['logo_max_kb'] ?? 2048))),
            'document_max_kb' => (string) max(500, min(51200, (int) ($in['document_max_kb'] ?? 10240))),
            'trust_country_header' => !empty($in['trust_country_header']) ? '1' : '0',
        ];
        if ($clean['public_base_url'] !== '' && !preg_match('#^https?://[a-z0-9.-]+(:\d+)?(/[A-Za-z0-9._~/-]*)?$#i', $clean['public_base_url'])) {
            throw new \DomainException(t('qr.err.base_url'));
        }
        $db = Database::instance();
        foreach ($clean as $k => $v) {
            $db->query('INSERT INTO qr_code_settings (setting_key, setting_value, updated_by) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_by = VALUES(updated_by)',
                [$k, $v, Auth::id()]);
        }
        self::$cache = null;
        QrLog::log('settings', 'Réglages QR modifiés');
    }

    /** Adresse publique des QR dynamiques : domaine court configuré, sinon l'adresse de l'application. */
    public static function redirectUrl(string $code): string
    {
        $base = self::get('public_base_url');
        return $base !== '' ? $base . '/q/' . $code : url('q/' . $code);
    }

    public static function documentUrl(string $token): string
    {
        $base = self::get('public_base_url');
        return $base !== '' ? $base . '/qr/f/' . $token : url('qr/f/' . $token);
    }

    /** Analyse : réglages d'impression utilisés par QrEngine::analyse(). */
    public static function printRules(): array
    {
        return ['min_module_mm' => self::num('min_module_mm'), 'scan_distance_cm' => self::num('scan_distance_cm')];
    }

    public static function reset(): void
    {
        self::$cache = null;
    }
}
