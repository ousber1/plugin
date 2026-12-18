<?php
declare(strict_types=1);

namespace App\Services\Serial;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Settings;

/**
 * Vérification et utilisation des numéros (scan QR, saisie, code-barres).
 *
 * Les changements d'état sont des UPDATE conditionnels : deux scans simultanés du même billet ne peuvent
 * pas le valider deux fois (une seule requête modifie la ligne, l'autre reçoit « déjà utilisé »).
 * La page publique n'affiche jamais de donnée client : numéro, statut, produit, validité.
 */
final class SerialVerify
{
    public const STATUSES = ['generated', 'printed', 'active', 'used', 'redeemed', 'expired', 'cancelled'];
    public const ACTIONS = ['activate', 'use', 'redeem', 'expire', 'cancel', 'reactivate'];
    public const PUBLIC_LIMIT = 30; // recherches infructueuses par IP et par 10 minutes

    private static function db(): Database
    {
        return Database::instance();
    }

    /** Extrait la clé d'une saisie : URL de vérification, jeton, numéro ou valeur de code-barres. */
    public static function key(string $input): string
    {
        $v = trim($input);
        if (preg_match('#/v/([A-Za-z0-9]{24})(?:[/?\#]|$)#', $v, $m) || preg_match('#[?&]route=v/([A-Za-z0-9]{24})#', $v, $m)) {
            return $m[1];
        }
        return mb_substr($v, 0, 190);
    }

    /** Recherche : jeton, numéro (toutes séries), valeur de code-barres, contenu exact d'un QR. */
    public static function lookup(string $input): ?array
    {
        $k = self::key($input);
        if ($k === '') {
            return null;
        }
        $sql = 'SELECT r.*, b.number AS batch_number, b.name AS batch_name, JSON_UNQUOTE(JSON_EXTRACT(b.template_snapshot, \'$.settings.policy\')) AS tpl_policy,
                s.name AS series_name, p.name AS product_name, c.full_name AS customer_name, u.full_name AS status_by_name
            FROM serial_generated_records r
            JOIN serial_production_batches b ON b.id = r.batch_id
            JOIN serial_numbering_series s ON s.id = r.series_id
            LEFT JOIN serial_products p ON p.id = b.product_id LEFT JOIN customers c ON c.id = r.customer_id LEFT JOIN users u ON u.id = r.status_by ';
        $r = null;
        if (preg_match('/^[A-Za-z0-9]{24}$/', $k)) {
            $r = self::db()->fetch($sql . 'WHERE r.token = ?', [$k]);
        }
        $r ??= self::db()->fetch($sql . 'WHERE r.serial = ? ORDER BY r.id DESC LIMIT 1', [$k]);
        if (!$r) {
            $id = self::db()->fetchColumn('SELECT record_id FROM serial_barcode_records WHERE value = ? ORDER BY id DESC LIMIT 1', [$k]);
            $id = $id ?: self::db()->fetchColumn('SELECT record_id FROM serial_qr_codes WHERE payload_hash = ? ORDER BY id DESC LIMIT 1', [sha1(trim($input))]);
            if ($id) {
                $r = self::db()->fetch($sql . 'WHERE r.id = ?', [(int) $id]);
            }
        }
        if (!$r) {
            return null;
        }
        return self::expireIfDue($r);
    }

    public static function record(int $id): ?array
    {
        $r = self::db()->fetch('SELECT token FROM serial_generated_records WHERE id = ?', [$id]);
        return $r ? self::lookup($r['token']) : null;
    }

    /** Expiration automatique à la date prévue. */
    private static function expireIfDue(array $r): array
    {
        if ($r['expires_on'] && $r['expires_on'] < date('Y-m-d') && in_array($r['status'], ['generated', 'printed', 'active'], true)) {
            self::db()->query("UPDATE serial_generated_records SET status = 'expired', status_at = NOW() WHERE id = ? AND status IN ('generated','printed','active')", [$r['id']]);
            $r['status'] = 'expired';
        }
        $r['data'] = json_decode((string) $r['data'], true) ?: [];
        $r['policy'] = in_array($r['tpl_policy'] ?? '', SerialTemplates::POLICIES, true) ? $r['tpl_policy'] : 'single_use';
        return $r;
    }

    /** Statut lisible et verdict pour l'écran de contrôle. */
    public static function verdict(array $r): array
    {
        return match ($r['status']) {
            'generated', 'printed', 'active' => ['ok' => true, 'tone' => 'success', 'label' => t('sr.v.valid')],
            'used' => $r['policy'] === 'multi' ? ['ok' => true, 'tone' => 'success', 'label' => sprintf(t('sr.v.valid_multi'), (int) $r['use_count'])]
                : ['ok' => false, 'tone' => 'warning', 'label' => t('sr.v.used')],
            'redeemed' => ['ok' => false, 'tone' => 'warning', 'label' => t('sr.v.redeemed')],
            'expired' => ['ok' => false, 'tone' => 'danger', 'label' => t('sr.v.expired')],
            'cancelled' => ['ok' => false, 'tone' => 'danger', 'label' => t('sr.v.cancelled')],
            default => ['ok' => false, 'tone' => 'secondary', 'label' => $r['status']],
        };
    }

    /**
     * Applique une action. Retourne ['result' => ok|refused|already_used|expired|cancelled, 'message', 'record'].
     */
    public static function act(int $recordId, string $action, string $channel = 'staff', string $note = ''): array
    {
        if (!in_array($action, self::ACTIONS, true)) {
            throw new \DomainException('Action inconnue.');
        }
        $r = self::record($recordId) ?? throw new \DomainException('Numéro introuvable.');
        $db = self::db();
        $uid = Auth::id();
        $n = 0;
        $result = 'ok';
        switch ($action) {
            case 'use':
                if ($r['policy'] === 'multi') {
                    $n = $db->query("UPDATE serial_generated_records SET status = 'used', use_count = use_count + 1, status_at = NOW(), status_by = ?
                        WHERE id = ? AND status IN ('generated','printed','active','used')", [$uid, $recordId])->rowCount();
                } else {
                    $n = $db->query("UPDATE serial_generated_records SET status = 'used', use_count = use_count + 1, status_at = NOW(), status_by = ?
                        WHERE id = ? AND status IN ('generated','printed','active')", [$uid, $recordId])->rowCount();
                }
                break;
            case 'redeem':
                $n = $db->query("UPDATE serial_generated_records SET status = 'redeemed', use_count = use_count + 1, status_at = NOW(), status_by = ?
                    WHERE id = ? AND status IN ('generated','printed','active')", [$uid, $recordId])->rowCount();
                break;
            case 'activate':
                $n = $db->query("UPDATE serial_generated_records SET status = 'active', status_at = NOW(), status_by = ? WHERE id = ? AND status IN ('generated','printed')", [$uid, $recordId])->rowCount();
                break;
            case 'expire':
                $n = $db->query("UPDATE serial_generated_records SET status = 'expired', status_at = NOW(), status_by = ? WHERE id = ? AND status IN ('generated','printed','active','used')", [$uid, $recordId])->rowCount();
                break;
            case 'cancel':
                if (mb_strlen(trim($note)) < 3) {
                    throw new \DomainException('Indiquez le motif de l\'annulation.');
                }
                $n = $db->query("UPDATE serial_generated_records SET status = 'cancelled', status_at = NOW(), status_by = ? WHERE id = ? AND status <> 'cancelled'", [$uid, $recordId])->rowCount();
                break;
            case 'reactivate':
                if (!Auth::can('serial.settings')) {
                    throw new \DomainException('Seul un responsable peut réactiver un numéro.');
                }
                if (mb_strlen(trim($note)) < 3) {
                    throw new \DomainException('Indiquez le motif de la réactivation.');
                }
                $n = $db->query("UPDATE serial_generated_records SET status = 'active', status_at = NOW(), status_by = ? WHERE id = ? AND status IN ('used','redeemed','expired','cancelled')", [$uid, $recordId])->rowCount();
                break;
        }
        if ($n === 0) {
            $fresh = self::record($recordId);
            $result = match ($fresh['status'] ?? '') {
                'used', 'redeemed' => 'already_used',
                'expired' => 'expired',
                'cancelled' => 'cancelled',
                default => 'refused',
            };
        }
        self::log($recordId, $action, $result, $channel, $note);
        $after = self::record($recordId);
        $when = $after['status_at'] ? ' — ' . date('d/m/Y H:i', strtotime((string) $after['status_at'])) : '';
        $message = $result === 'ok' ? t('sr.m.' . $action) : match ($result) {
            'already_used' => t($after['status'] === 'redeemed' ? 'sr.m.already_redeemed' : 'sr.m.already_used') . $when,
            'expired' => t('sr.m.refused_expired'),
            'cancelled' => t('sr.m.refused_cancelled'),
            default => sprintf(t('sr.m.impossible'), t('sr.st.' . $after['status'])),
        };
        return ['result' => $result, 'message' => $message, 'record' => $after];
    }

    public static function log(?int $recordId, string $action, string $result, string $channel, string $note = '', string $query = ''): void
    {
        self::db()->insert('serial_verification_logs', ['record_id' => $recordId, 'action' => $action, 'result' => $result, 'channel' => $channel,
            'query' => $query !== '' ? mb_substr($query, 0, 200) : null, 'message' => $note !== '' ? mb_substr($note, 0, 255) : null,
            'user_id' => Auth::id(), 'ip' => mb_substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45)]);
    }

    public static function logs(int $recordId): array
    {
        return self::db()->fetchAll('SELECT l.*, u.full_name AS user_name FROM serial_verification_logs l LEFT JOIN users u ON u.id = l.user_id WHERE l.record_id = ? ORDER BY l.id DESC LIMIT 100', [$recordId]);
    }

    /** Recherche publique limitée : protège contre l'énumération de jetons. */
    public static function publicAllowed(): bool
    {
        if (!(bool) Settings::get('serial_public_verify', true)) {
            return false;
        }
        $ip = mb_substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
        $n = (int) self::db()->fetchColumn("SELECT COUNT(*) FROM serial_verification_logs WHERE channel = 'public' AND result = 'not_found' AND ip = ? AND created_at > (NOW() - INTERVAL 10 MINUTE)", [$ip]);
        return $n < self::PUBLIC_LIMIT;
    }

    /** Données affichables publiquement (aucune donnée client). */
    public static function publicView(?array $r): array
    {
        if (!$r) {
            return ['found' => false];
        }
        $v = self::verdict($r);
        return ['found' => true, 'serial' => $r['serial'], 'product' => $r['product_name'] ?: $r['batch_name'], 'status' => $r['status'], 'label' => $v['label'], 'ok' => $v['ok'],
            'tone' => $v['tone'], 'expires_on' => $r['expires_on'], 'status_at' => in_array($r['status'], ['used', 'redeemed'], true) ? $r['status_at'] : null];
    }

    /** Statistiques par statut (tableau de bord). */
    public static function stats(): array
    {
        $out = array_fill_keys(self::STATUSES, 0);
        foreach (self::db()->fetchAll('SELECT status, COUNT(*) n FROM serial_generated_records GROUP BY status') as $r) {
            $out[$r['status']] = (int) $r['n'];
        }
        return $out;
    }

    public static function recent(int $limit = 30): array
    {
        return self::db()->fetchAll('SELECT l.*, r.serial, u.full_name AS user_name FROM serial_verification_logs l LEFT JOIN serial_generated_records r ON r.id = l.record_id
            LEFT JOIN users u ON u.id = l.user_id ORDER BY l.id DESC LIMIT ' . max(1, min(200, $limit)));
    }
}
