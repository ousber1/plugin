<?php
declare(strict_types=1);

namespace App\Services\Qr;

use App\Core\Auth;
use App\Core\Database;
use App\Core\DocumentNumber;

/** Campagnes QR : regroupement, dates, activation, destination commune, statistiques et rapport. */
final class QrCampaigns
{
    public const TYPES = ['marketing', 'menu', 'event', 'product', 'packaging', 'loyalty', 'recruitment', 'other'];

    private static function db(): Database
    {
        return Database::instance();
    }

    public static function list(bool $activeOnly = false): array
    {
        return self::db()->fetchAll('SELECT c.*, cu.full_name AS customer_name,
                (SELECT COUNT(*) FROM qr_codes q WHERE q.campaign_id = c.id AND q.status <> \'archived\') AS codes,
                (SELECT COALESCE(SUM(q.scan_count), 0) FROM qr_codes q WHERE q.campaign_id = c.id) AS scans
            FROM qr_code_campaigns c LEFT JOIN customers cu ON cu.id = c.customer_id'
            . ($activeOnly ? ' WHERE c.is_active = 1' : '') . ' ORDER BY c.is_active DESC, c.id DESC LIMIT 300');
    }

    public static function get(int $id): ?array
    {
        return self::db()->fetch('SELECT c.*, cu.full_name AS customer_name FROM qr_code_campaigns c LEFT JOIN customers cu ON cu.id = c.customer_id WHERE c.id = ?', [$id]);
    }

    public static function find(int $id): array
    {
        $c = self::get($id);
        if (!$c) {
            throw new \DomainException(t('qr.err.not_found'));
        }
        return $c;
    }

    public static function save(?int $id, array $in): int
    {
        $name = mb_substr(trim((string) ($in['name'] ?? '')), 0, 150);
        $e = [];
        if ($name === '') {
            $e['name'] = 'required';
        }
        $start = self::date($in['starts_on'] ?? '');
        $end = self::date($in['ends_on'] ?? '');
        if ($start && $end && $end < $start) {
            $e['ends_on'] = 'end_before_start';
        }
        $dest = trim((string) ($in['default_destination'] ?? ''));
        if ($dest !== '') {
            $dest = QrPayload::url($dest, $e, 'default_destination');
            if (!isset($e['default_destination']) && QrCodes::blocked($dest)) {
                $e['default_destination'] = 'blocked_domain';
            }
        }
        $cid = (int) ($in['customer_id'] ?? 0) ?: null;
        if ($cid && !self::db()->fetchColumn('SELECT id FROM customers WHERE id = ? AND deleted_at IS NULL', [$cid])) {
            $e['customer_id'] = 'link';
        }
        if ($e) {
            throw new QrValidationException($e);
        }
        $row = ['name' => $name, 'customer_id' => $cid, 'campaign_type' => in_array($in['campaign_type'] ?? '', self::TYPES, true) ? $in['campaign_type'] : 'marketing',
            'starts_on' => $start, 'ends_on' => $end, 'is_active' => !empty($in['is_active']) ? 1 : 0, 'default_destination' => $dest ?: null,
            'notes' => mb_substr(trim((string) ($in['notes'] ?? '')), 0, 5000) ?: null];
        if ($id) {
            self::find($id);
            self::db()->update('qr_code_campaigns', $row, 'id = :id', ['id' => $id]);
            QrLog::log('campaign_update', 'Campagne modifiée : ' . $name, null, $id);
            return $id;
        }
        $id = (int) self::db()->transaction(static function (Database $db) use ($row) {
            $row['number'] = DocumentNumber::next('qr_campaign');
            $row['created_by'] = Auth::id();
            return $db->insert('qr_code_campaigns', $row);
        });
        QrLog::log('campaign_create', 'Campagne créée : ' . $name, null, $id);
        return $id;
    }

    private static function date($v): ?string
    {
        $v = trim((string) $v);
        return $v !== '' && ($ts = strtotime($v)) ? date('Y-m-d', $ts) : null;
    }

    public static function attach(int $campaignId, array $qrIds): int
    {
        self::find($campaignId);
        $n = 0;
        foreach (array_unique(array_map('intval', $qrIds)) as $qid) {
            $n += self::db()->update('qr_codes', ['campaign_id' => $campaignId], 'id = :id', ['id' => $qid]);
        }
        QrLog::log('campaign_attach', $n . ' QR ajouté(s) à la campagne', null, $campaignId);
        return $n;
    }

    /**
     * Applique la destination commune à tous les QR dynamiques de la campagne (types web de type URL / menu / document).
     * L'image imprimée ne change pas.
     */
    public static function applyDestination(int $id): int
    {
        $c = self::find($id);
        if (!$c['default_destination']) {
            throw new QrValidationException(['default_destination' => 'required']);
        }
        $n = 0;
        foreach (self::db()->fetchAll("SELECT id FROM qr_codes WHERE campaign_id = ? AND mode = 'dynamic' AND status <> 'archived' AND qr_type IN ('url','menu','document','social','product')", [$id]) as $r) {
            QrCodes::setDestination((int) $r['id'], (string) $c['default_destination'], 'Campagne ' . $c['number']);
            $n++;
        }
        QrLog::log('campaign_destination', 'Destination appliquée à ' . $n . ' QR : ' . $c['default_destination'], null, $id);
        return $n;
    }

    /** Rapport CSV : un QR par ligne avec ses scans sur la période. */
    public static function reportRows(int $id, string $from, string $to): array
    {
        return self::db()->fetchAll("SELECT q.number, q.name, q.qr_type, q.mode, q.destination, q.is_active, q.expires_at,
                (SELECT COUNT(*) FROM qr_code_scans s WHERE s.qr_id = q.id AND s.scan_date BETWEEN ? AND ? AND s.outcome = 'redirected' AND s.device <> 'bot') AS scans,
                (SELECT COUNT(DISTINCT s.scan_date, s.visitor_hash) FROM qr_code_scans s WHERE s.qr_id = q.id AND s.scan_date BETWEEN ? AND ? AND s.outcome = 'redirected' AND s.device <> 'bot') AS uniques,
                q.scan_count, q.last_scan_at
            FROM qr_codes q WHERE q.campaign_id = ? ORDER BY scans DESC, q.id", [$from, $to, $from, $to, $id]);
    }
}
