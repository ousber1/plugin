<?php
declare(strict_types=1);

namespace App\Services\Stationery;

use App\Core\AuditLog;
use App\Core\Auth;
use App\Core\Database;
use App\Services\Serial\SerialFormat;
use App\Services\Serial\SerialSeries;

/**
 * Numérotation des documents et carnets.
 * Chaque série papeterie s'appuie sur une série du moteur de numérotation (serial_numbering_series) :
 * réservation sous verrou (SELECT … FOR UPDATE), plages uniques (clé unique + contrôle de chevauchement),
 * compteur qui ne recule jamais. Remise à zéro annuelle : une nouvelle série technique est ouverte chaque année
 * (le motif contient l'année), les anciennes restent consultables et vérifiables.
 */
final class StationeryNumbering
{
    private static function db(): Database
    {
        return Database::instance();
    }

    public static function list(?int $customerId = null): array
    {
        $w = $customerId ? 'WHERE n.customer_id = ' . (int) $customerId : '';
        return self::db()->fetchAll("SELECT n.*, s.prefix, s.suffix, s.digits, s.pattern, s.start_number, s.end_number, s.next_number, s.step, s.zero_pad, s.separator_char,
                s.num_format, s.mode, s.random_length, s.charset, COALESCE(NULLIF(c.company_name, ''), c.full_name) AS customer_name, d.name AS type_name,
                (SELECT COUNT(*) FROM stationery_numbering_reservations r WHERE r.numbering_id = n.id AND r.status <> 'cancelled') AS reservations,
                (SELECT COALESCE(SUM(r.quantity), 0) FROM stationery_numbering_reservations r WHERE r.numbering_id = n.id AND r.status = 'printed') AS printed,
                (SELECT COALESCE(SUM(r.quantity), 0) FROM stationery_numbering_reservations r WHERE r.numbering_id = n.id AND r.status = 'reserved') AS reserved
            FROM stationery_numbering_series n JOIN serial_numbering_series s ON s.id = n.serial_series_id
            LEFT JOIN customers c ON c.id = n.customer_id LEFT JOIN stationery_document_types d ON d.id = n.document_type_id {$w}
            ORDER BY n.is_active DESC, n.name");
    }

    public static function find(int $id): ?array
    {
        return self::db()->fetch('SELECT n.*, s.prefix, s.suffix, s.digits, s.pattern, s.start_number, s.end_number, s.next_number, s.step, s.zero_pad,
                s.separator_char, s.num_format, s.mode, s.random_length, s.charset, s.is_active AS serial_active
            FROM stationery_numbering_series n JOIN serial_numbering_series s ON s.id = n.serial_series_id WHERE n.id = ?', [$id]);
    }

    public static function get(int $id): array
    {
        return self::find($id) ?? throw new \DomainException(t('st.err.series_not_found'));
    }

    private static function serialInput(array $in, string $name): array
    {
        $yearly = ($in['reset_rule'] ?? '') === 'yearly';
        $pattern = trim((string) ($in['pattern'] ?? ''));
        if ($pattern === '') {
            $pattern = $yearly ? '{prefix}{yyyy}{sep}{n}{suffix}' : '{prefix}{n}{suffix}';
        }
        if ($yearly && !str_contains($pattern, '{yyyy}') && !str_contains($pattern, '{yy}')) {
            throw new \DomainException(t('st.err.yearly_pattern'));
        }
        return ['name' => 'Papeterie — ' . $name, 'mode' => 'sequential', 'pattern' => $pattern, 'prefix' => (string) ($in['prefix'] ?? ''),
            'suffix' => (string) ($in['suffix'] ?? ''), 'separator_char' => (string) ($in['separator_char'] ?? '-'), 'digits' => (int) ($in['digits'] ?? 6),
            'zero_pad' => !isset($in['zero_pad']) || !empty($in['zero_pad']), 'num_format' => 'numeric', 'step' => 1,
            'start_number' => max(1, (int) ($in['start_number'] ?? 1)), 'end_number' => $in['end_number'] ?? '', 'is_active' => 1];
    }

    public static function create(array $in): int
    {
        $name = mb_substr(trim((string) ($in['name'] ?? '')), 0, 150);
        if ($name === '') {
            throw new \DomainException(t('st.err.name_required'));
        }
        $customer = (int) ($in['customer_id'] ?? 0) ?: null;
        $type = (int) ($in['document_type_id'] ?? 0) ?: null;
        $serialRow = SerialSeries::input(self::serialInput($in, $name));
        return self::db()->transaction(static function (Database $db) use ($name, $customer, $type, $serialRow, $in): int {
            $serialRow['next_number'] = $serialRow['start_number'];
            $serialRow['created_by'] = Auth::id();
            $sid = (int) $db->insert('serial_numbering_series', $serialRow);
            $id = (int) $db->insert('stationery_numbering_series', ['name' => $name, 'customer_id' => $customer, 'document_type_id' => $type, 'serial_series_id' => $sid,
                'reset_rule' => ($in['reset_rule'] ?? '') === 'yearly' ? 'yearly' : 'never', 'period' => date('Y'), 'created_by' => Auth::id()]);
            self::log(null, 'numbering', $id, 'series_created', 'Série « ' . $name . ' » créée');
            return $id;
        });
    }

    /** Modifie préfixe / suffixe / chiffres / fin (le premier numéro et la règle restent figés après usage : SerialSeries le vérifie). */
    public static function update(int $id, array $in): void
    {
        $n = self::get($id);
        $data = self::serialInput($in + ['reset_rule' => $n['reset_rule']], (string) ($in['name'] ?? $n['name']));
        SerialSeries::save((int) $n['serial_series_id'], $data);
        self::db()->update('stationery_numbering_series', ['name' => mb_substr(trim((string) ($in['name'] ?? $n['name'])), 0, 150) ?: $n['name'],
            'is_active' => !isset($in['is_active']) || !empty($in['is_active']) ? 1 : 0], 'id = :id', ['id' => $id]);
        self::log(null, 'numbering', $id, 'series_updated', 'Série modifiée');
    }

    public static function preview(int $id, int $count = 5): array
    {
        $n = self::get($id);
        $cfg = SerialSeries::config($n);
        $out = [];
        for ($i = 0; $i < $count; $i++) {
            $out[] = SerialFormat::format($cfg, (int) $n['next_number'] + $i);
        }
        return $out;
    }

    /**
     * Réserve une plage de $qty numéros pour une création. Transaction + verrou : deux réservations simultanées
     * ne peuvent jamais recevoir le même numéro.
     */
    public static function reserve(int $id, int $qty, ?int $start = null, ?int $designId = null, string $note = ''): array
    {
        if ($qty < 1 || $qty > 1000000) {
            throw new \DomainException(t('st.err.qty_invalid'));
        }
        return self::db()->transaction(static function (Database $db) use ($id, $qty, $start, $designId, $note): array {
            $n = $db->fetch('SELECT * FROM stationery_numbering_series WHERE id = ? FOR UPDATE', [$id]) ?? throw new \DomainException(t('st.err.series_not_found'));
            if (!(int) $n['is_active']) {
                throw new \DomainException(t('st.err.series_inactive'));
            }
            if ($designId && $db->fetchColumn("SELECT id FROM stationery_numbering_reservations WHERE design_id = ? AND status = 'reserved'", [$designId])) {
                throw new \DomainException(t('st.err.already_reserved'));
            }
            $serialId = (int) $n['serial_series_id'];
            // Remise à zéro annuelle : nouvelle série technique (même réglage) pour la nouvelle année
            if ($n['reset_rule'] === 'yearly' && (string) $n['period'] !== date('Y')) {
                $old = $db->fetch('SELECT * FROM serial_numbering_series WHERE id = ?', [$serialId]);
                $row = array_intersect_key($old, array_flip(['name', 'mode', 'pattern', 'prefix', 'suffix', 'separator_char', 'digits', 'zero_pad', 'num_format', 'step',
                    'start_number', 'end_number', 'random_length', 'charset']));
                $row['name'] = preg_replace('/ \(\d{4}\)$/', '', (string) $row['name']) . ' (' . date('Y') . ')';
                $row['next_number'] = $row['start_number'];
                $row['created_by'] = Auth::id();
                $serialId = (int) $db->insert('serial_numbering_series', $row);
                $db->update('stationery_numbering_series', ['serial_series_id' => $serialId, 'period' => date('Y')], 'id = :id', ['id' => $id]);
                self::log(null, 'numbering', $id, 'reset', 'Remise à zéro annuelle ' . date('Y'));
            }
            $a = SerialSeries::allocate($db, $serialId, $qty, $start, null, 'Papeterie' . ($note !== '' ? ' — ' . $note : ''));
            $first = SerialFormat::format($a['config'], $a['first']);
            $last = SerialFormat::format($a['config'], $a['last']);
            $rid = (int) $db->insert('stationery_numbering_reservations', ['numbering_id' => $id, 'serial_series_id' => $serialId, 'allocation_id' => $a['id'],
                'design_id' => $designId, 'first_number' => $a['first'], 'last_number' => $a['last'], 'quantity' => $qty, 'first_code' => $first, 'last_code' => $last,
                'note' => mb_substr($note, 0, 255) ?: null, 'created_by' => Auth::id()]);
            self::log($designId, 'numbering', $id, 'reserved', $first . ' → ' . $last . ' (' . $qty . ')');
            return self::reservation($rid);
        });
    }

    public static function reservation(int $rid): array
    {
        return self::db()->fetch('SELECT r.*, n.name AS series_name, d.number AS design_number FROM stationery_numbering_reservations r
            JOIN stationery_numbering_series n ON n.id = r.numbering_id LEFT JOIN stationery_designs d ON d.id = r.design_id WHERE r.id = ?', [$rid])
            ?? throw new \DomainException(t('st.err.not_found'));
    }

    public static function activeForDesign(int $designId): ?array
    {
        $id = self::db()->fetchColumn("SELECT id FROM stationery_numbering_reservations WHERE design_id = ? AND status IN ('reserved','printed') ORDER BY id DESC LIMIT 1", [$designId]);
        return $id ? self::reservation((int) $id) : null;
    }

    /** Numéros d'une réservation, formatés (dans l'ordre). */
    public static function codes(array $r, ?int $limit = null): array
    {
        $s = self::db()->fetch('SELECT * FROM serial_numbering_series WHERE id = ?', [$r['serial_series_id']]);
        $cfg = SerialSeries::config($s);
        $step = max(1, $cfg['step']);
        $date = new \DateTimeImmutable((string) $r['created_at']);
        $out = [];
        for ($n = (int) $r['first_number']; $n <= (int) $r['last_number']; $n += $step) {
            $out[] = SerialFormat::format($cfg, $n, $date);
            if ($limit && count($out) >= $limit) {
                break;
            }
        }
        return $out;
    }

    /** Annule une plage : les numéros sont neutralisés, jamais réattribués. */
    public static function cancel(int $rid, string $reason): void
    {
        $reason = trim($reason);
        if (mb_strlen($reason) < 3) {
            throw new \DomainException(t('st.err.reason_required'));
        }
        self::db()->transaction(static function (Database $db) use ($rid, $reason): void {
            $r = $db->fetch('SELECT * FROM stationery_numbering_reservations WHERE id = ? FOR UPDATE', [$rid]) ?? throw new \DomainException(t('st.err.not_found'));
            if ($r['status'] !== 'reserved') {
                throw new \DomainException(t('st.err.reservation_locked'));
            }
            $db->update('stationery_numbering_reservations', ['status' => 'cancelled', 'cancel_reason' => mb_substr($reason, 0, 255)], 'id = :id', ['id' => $rid]);
            $db->update('serial_number_allocations', ['status' => 'void', 'void_count' => (int) $r['quantity']], 'id = :id', ['id' => $r['allocation_id']]);
            self::log($r['design_id'] ? (int) $r['design_id'] : null, 'numbering', (int) $r['numbering_id'], 'cancelled', $r['first_code'] . ' → ' . $r['last_code'] . ' : ' . $reason);
        });
    }

    public static function markPrinted(int $rid): void
    {
        $r = self::reservation($rid);
        if ($r['status'] === 'reserved') {
            self::db()->update('stationery_numbering_reservations', ['status' => 'printed'], 'id = :id', ['id' => $rid]);
            self::db()->update('serial_number_allocations', ['status' => 'used', 'used_count' => (int) $r['quantity']], 'id = :id', ['id' => $r['allocation_id']]);
            self::log($r['design_id'] ? (int) $r['design_id'] : null, 'numbering', (int) $r['numbering_id'], 'printed', $r['first_code'] . ' → ' . $r['last_code']);
        }
    }

    /**
     * Contrôle d'intégrité d'une série : plages, numéros manquants (sauts), chevauchements (aucun attendu),
     * numéros émis / réservés / annulés, numéros encore disponibles.
     */
    public static function report(int $id): array
    {
        $n = self::get($id);
        $rows = self::db()->fetchAll('SELECT r.*, d.number AS design_number, u.full_name FROM stationery_numbering_reservations r
            LEFT JOIN stationery_designs d ON d.id = r.design_id LEFT JOIN users u ON u.id = r.created_by
            WHERE r.numbering_id = ? ORDER BY r.serial_series_id, r.first_number', [$id]);
        $gaps = [];
        $overlaps = [];
        $prev = null;
        foreach ($rows as $r) {
            if ($prev && (int) $prev['serial_series_id'] === (int) $r['serial_series_id']) {
                if ((int) $r['first_number'] <= (int) $prev['last_number']) {
                    $overlaps[] = [$prev['first_code'] . ' → ' . $prev['last_code'], $r['first_code'] . ' → ' . $r['last_code']];
                } elseif ((int) $r['first_number'] > (int) $prev['last_number'] + 1) {
                    $gaps[] = ['from' => (int) $prev['last_number'] + 1, 'to' => (int) $r['first_number'] - 1, 'count' => (int) $r['first_number'] - (int) $prev['last_number'] - 1];
                }
            } else {
                $start = (int) self::db()->fetchColumn('SELECT start_number FROM serial_numbering_series WHERE id = ?', [$r['serial_series_id']]);
                if ((int) $r['first_number'] > $start) {
                    $gaps[] = ['from' => $start, 'to' => (int) $r['first_number'] - 1, 'count' => (int) $r['first_number'] - $start];
                }
            }
            $prev = $r;
        }
        // Contrôle direct dans le moteur : aucune paire d'allocations ne doit se chevaucher
        $dup = (int) self::db()->fetchColumn('SELECT COUNT(*) FROM serial_number_allocations a JOIN serial_number_allocations b
            ON a.series_id = b.series_id AND a.id < b.id AND a.first_number <= b.last_number AND b.first_number <= a.last_number
            WHERE a.series_id IN (SELECT DISTINCT serial_series_id FROM stationery_numbering_reservations WHERE numbering_id = ?)
               OR a.series_id = ?', [$id, $n['serial_series_id']]);
        $sum = static fn(string $st) => array_sum(array_map(static fn($r) => $r['status'] === $st ? (int) $r['quantity'] : 0, $rows));
        $remaining = $n['end_number'] !== null ? max(0, (int) $n['end_number'] - (int) $n['next_number'] + 1) : null;
        return ['series' => $n, 'rows' => $rows, 'gaps' => $gaps, 'overlaps' => $overlaps, 'duplicates' => $dup,
            'printed' => $sum('printed'), 'reserved' => $sum('reserved'), 'cancelled' => $sum('cancelled'), 'remaining' => $remaining,
            'next' => self::preview($id, 1)[0] ?? ''];
    }

    public static function log(?int $designId, string $entity, ?int $entityId, string $action, string $details): void
    {
        self::db()->insert('stationery_activity_logs', ['design_id' => $designId, 'entity' => $entity, 'entity_id' => $entityId, 'action' => $action,
            'details' => mb_substr($details, 0, 500), 'user_id' => Auth::id(), 'ip' => $_SERVER['REMOTE_ADDR'] ?? null]);
        if ($entity === 'numbering') {
            AuditLog::log($action, 'stationery', 'stationery_numbering', $entityId, $details);
        }
    }
}
