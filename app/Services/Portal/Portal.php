<?php
declare(strict_types=1);

namespace App\Services\Portal;

use App\Core\Database;
use App\Core\Lang;
use App\Core\Request;
use App\Core\Session;
use App\Core\Settings;

/**
 * SMART ORDER PORTAL PRO — constantes et utilitaires partagés.
 * Le portail est une enveloppe autour des documents du POS : devis (quotations),
 * bons de commande (sales_orders), ordres de production, factures et paiements.
 */
final class Portal
{
    /** Les 16 statuts du suivi, dans l'ordre du parcours. */
    public const STATUSES = [
        'submitted', 'awaiting_quote', 'quote_sent', 'awaiting_approval', 'awaiting_deposit', 'confirmed',
        'design', 'proof_sent', 'awaiting_proof', 'approved_production', 'production', 'quality_control',
        'ready', 'out_for_delivery', 'completed', 'cancelled',
    ];

    /** Étapes simplifiées de la frise côté client. */
    public const TIMELINE = [
        'submitted'  => ['submitted', 'awaiting_quote'],
        'quote'      => ['quote_sent', 'awaiting_approval', 'awaiting_deposit'],
        'confirmed'  => ['confirmed', 'design', 'proof_sent', 'awaiting_proof', 'approved_production'],
        'production' => ['production', 'quality_control'],
        'ready'      => ['ready', 'out_for_delivery'],
        'completed'  => ['completed'],
    ];

    public const ALLOWED_FILES = ['pdf', 'ai', 'eps', 'svg', 'psd', 'tif', 'png', 'jpg', 'zip'];

    public static function db(): Database
    {
        return Database::instance();
    }

    public static function setting(string $key, mixed $default = null): mixed
    {
        return Settings::get($key, $default);
    }

    public static function enabled(): bool
    {
        return (bool) Settings::get('portal_enabled', true);
    }

    public static function label(string $status): string
    {
        return t('op.status.' . $status);
    }

    /** Couleur Bootstrap d'un statut. */
    public static function color(string $status): string
    {
        return match ($status) {
            'submitted', 'awaiting_quote' => 'secondary',
            'quote_sent', 'awaiting_approval', 'proof_sent', 'awaiting_proof' => 'warning',
            'awaiting_deposit' => 'danger',
            'confirmed', 'approved_production', 'design' => 'info',
            'production', 'quality_control' => 'primary',
            'ready', 'out_for_delivery' => 'success',
            'completed' => 'dark',
            default => 'light',
        };
    }

    public static function timelineIndex(string $status): int
    {
        $i = 0;
        foreach (self::TIMELINE as $steps) {
            if (in_array($status, $steps, true)) {
                return $i;
            }
            $i++;
        }
        return -1;
    }

    /** Langue du portail (session du client), appliquée à la requête. */
    public static function applyLocale(): void
    {
        $l = (string) Session::get('portal_lang', '');
        if ($l === '') {
            $pc = PortalAuth::current();
            $l = $pc['lang'] ?? 'fr';
        }
        Lang::use(in_array($l, ['fr', 'ar'], true) ? $l : 'fr');
    }

    public static function token(): string
    {
        // Jeton en hexadécimal minuscule, jamais entièrement numérique (paramètre de route converti en entier sinon)
        do {
            $t = bin2hex(random_bytes(16));
        } while (ctype_digit($t));
        return $t;
    }

    public static function log(string $action, string $details = '', ?int $pcId = null, ?int $requestId = null): void
    {
        try {
            self::db()->insert('portal_activity_logs', [
                'portal_customer_id' => $pcId, 'request_id' => $requestId, 'action' => mb_substr($action, 0, 40),
                'details' => mb_substr($details, 0, 500) ?: null, 'ip_address' => Request::ip(),
            ]);
        } catch (\Throwable) {
        }
    }

    /** Limitation par IP : true si l'action est encore permise. */
    public static function allowed(string $action, int $limit, int $minutes): bool
    {
        $n = (int) self::db()->fetchColumn('SELECT COUNT(*) FROM portal_activity_logs WHERE ip_address = ? AND action = ? AND created_at > (NOW() - INTERVAL ? MINUTE)',
            [Request::ip(), $action, $minutes]);
        return $n < $limit;
    }

    public static function money(float $v): string
    {
        return number_format($v, 2, ',', ' ') . ' DH';
    }

    public static function localized(array $row, string $field): string
    {
        $ar = Lang::locale() === 'ar';
        $v = $ar ? trim((string) ($row[$field . '_ar'] ?? '')) : '';
        return $v !== '' ? $v : (string) ($row[$field . '_fr'] ?? '');
    }

    public static function tablesExist(): bool
    {
        static $ok = null;
        return $ok ??= (bool) self::db()->fetchColumn("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'portal_order_requests'");
    }
}
