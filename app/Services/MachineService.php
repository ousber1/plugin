<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\AuditLog;
use App\Core\Auth;
use App\Core\Database;

/**
 * Machines : maintenance (historique + prochaine échéance), pannes et arrêts,
 * indicateurs (heures, coûts, amortissement estimé), rappels.
 */
final class MachineService
{
    public const TYPES = [
        'ecosolvent' => 'Traceur écosolvant', 'dtf' => 'Imprimante DTF', 'laser_printer' => 'Imprimante laser / copieur',
        'co2_laser' => 'Laser CO2 (découpe / gravure)', 'vinyl_cutter' => 'Plotter de découpe', 'sublimation' => 'Imprimante sublimation',
        'heat_press' => 'Presse à chaud', 'screen_printing' => 'Sérigraphie', 'finishing' => 'Finition (massicot, plastifieuse…)', 'other' => 'Autre',
    ];
    public const STATUSES = [
        'operational' => ['En service', 'success'], 'maintenance' => ['En maintenance', 'warning'],
        'down' => ['En panne', 'danger'], 'retired' => ['Hors service', 'secondary'],
    ];
    public const MAINTENANCE_TYPES = [
        'preventive' => 'Préventive', 'corrective' => 'Corrective (réparation)', 'cleaning' => 'Nettoyage',
        'calibration' => 'Calibrage', 'part_replacement' => 'Remplacement de pièce',
    ];

    /** Badge de statut machine. */
    public static function badge(string $status): string
    {
        [$l, $c] = self::STATUSES[$status] ?? [$status, 'secondary'];
        return '<span class="badge text-bg-' . e($c) . ($c === 'warning' ? ' text-dark' : '') . '">' . e($l) . '</span>';
    }

    /** Prix du kWh paramétré dans les calculateurs (0 si non renseigné). */
    public static function kwhPrice(): float
    {
        return (float) Database::instance()->fetchColumn("SELECT value FROM cost_parameters WHERE calculator = 'general' AND param_key = 'electricity_kwh_price'");
    }

    /** Amortissement linéaire estimé (par an, par jour, cumulé à date, valeur résiduelle à date). */
    public static function depreciation(array $m): array
    {
        $base = max(0, (float) $m['purchase_cost'] - (float) $m['salvage_value']);
        $years = (float) $m['useful_life_years'];
        if ($base <= 0 || $years <= 0) {
            return ['configured' => false, 'per_year' => 0.0, 'per_month' => 0.0, 'accumulated' => 0.0, 'book_value' => (float) $m['purchase_cost'], 'percent' => 0.0];
        }
        $perYear = $base / $years;
        $elapsed = 0.0;
        if ($m['purchase_date']) {
            $elapsed = max(0, (time() - strtotime($m['purchase_date'])) / (365.25 * 86400));
        }
        $acc = min($base, $perYear * $elapsed);
        return [
            'configured' => true, 'per_year' => round($perYear, 2), 'per_month' => round($perYear / 12, 2),
            'accumulated' => round($acc, 2), 'book_value' => round((float) $m['purchase_cost'] - $acc, 2),
            'percent' => round($acc / $base * 100, 1), 'dated' => (bool) $m['purchase_date'],
        ];
    }

    /** Indicateurs d'une machine sur une période (par défaut : 12 derniers mois). */
    public static function stats(int $id, ?string $from = null, ?string $to = null): array
    {
        $db = Database::instance();
        $from ??= date('Y-m-d', strtotime('-12 months'));
        $to ??= date('Y-m-d');
        $u = $db->fetch(
            'SELECT COALESCE(SUM(hours),0) AS hours, COALESCE(SUM(cost),0) AS cost, COUNT(DISTINCT production_order_id) AS jobs, COUNT(*) AS entries
               FROM machine_usage WHERE machine_id = ? AND usage_date BETWEEN ? AND ?',
            [$id, $from, $to]
        );
        $mt = $db->fetch(
            'SELECT COALESCE(SUM(cost),0) AS cost, COUNT(*) AS n, COALESCE(SUM(downtime_hours),0) AS downtime FROM machine_maintenance WHERE machine_id = ? AND maintenance_date BETWEEN ? AND ?',
            [$id, $from, $to]
        );
        // Arrêts enregistrés (les arrêts en cours sont comptés jusqu'à maintenant)
        $down = (float) $db->fetchColumn(
            'SELECT COALESCE(SUM(TIMESTAMPDIFF(MINUTE, GREATEST(started_at, ?), LEAST(COALESCE(ended_at, NOW()), ?))), 0) / 60
               FROM machine_downtimes WHERE machine_id = ? AND started_at <= ? AND COALESCE(ended_at, NOW()) >= ?',
            [$from . ' 00:00:00', $to . ' 23:59:59', $id, $to . ' 23:59:59', $from . ' 00:00:00']
        );
        $cons = $db->fetch(
            'SELECT COALESCE(SUM(total_cost),0) AS cost, COUNT(*) AS n FROM material_consumption WHERE machine_id = ? AND DATE(created_at) BETWEEN ? AND ?',
            [$id, $from, $to]
        );
        $jobs = (int) $db->fetchColumn(
            "SELECT COUNT(DISTINCT id) FROM production_orders WHERE deleted_at IS NULL AND (machine_id = ? OR id IN (SELECT production_order_id FROM production_order_items WHERE machine_id = ?))
               AND DATE(created_at) BETWEEN ? AND ?",
            [$id, $id, $from, $to]
        );
        $days = max(1, (strtotime($to) - strtotime($from)) / 86400 + 1);
        return [
            'from' => $from, 'to' => $to,
            'hours' => (float) $u['hours'], 'usage_cost' => (float) $u['cost'], 'usage_entries' => (int) $u['entries'],
            'jobs' => max($jobs, (int) $u['jobs']),
            'maintenance_cost' => (float) $mt['cost'], 'maintenance_count' => (int) $mt['n'],
            'downtime_hours' => round($down, 1),
            'availability' => round(max(0, 100 - $down / ($days * 24) * 100), 1),
            'consumables_cost' => (float) $cons['cost'], 'consumptions' => (int) $cons['n'],
            'hours_per_day' => round((float) $u['hours'] / $days, 2),
        ];
    }

    /** Enregistre une intervention ; met à jour dernière / prochaine maintenance. */
    public static function addMaintenance(int $machineId, array $d): int
    {
        $db = Database::instance();
        $m = $db->fetch('SELECT * FROM machines WHERE id = ? AND deleted_at IS NULL', [$machineId]);
        if (!$m) {
            throw new \DomainException('Machine introuvable.');
        }
        $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($d['maintenance_date'] ?? '')) ? $d['maintenance_date'] : date('Y-m-d');
        $desc = trim((string) ($d['description'] ?? ''));
        if ($desc === '') {
            throw new \DomainException('Décrivez l\'intervention réalisée.');
        }
        $type = isset(self::MAINTENANCE_TYPES[$d['type'] ?? '']) ? $d['type'] : 'preventive';
        $next = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($d['next_due_date'] ?? '')) ? $d['next_due_date'] : null;
        if ($next === null && (int) $m['maintenance_frequency_days'] > 0) {
            $next = date('Y-m-d', strtotime($date . ' +' . (int) $m['maintenance_frequency_days'] . ' days'));
        }
        return $db->transaction(function (Database $db) use ($m, $d, $date, $desc, $type, $next): int {
            $id = $db->insert('machine_maintenance', [
                'machine_id' => (int) $m['id'], 'type' => $type, 'maintenance_date' => $date, 'description' => mb_substr($desc, 0, 5000),
                'cost' => max(0, round((float) ($d['cost'] ?? 0), 2)), 'downtime_hours' => max(0, round((float) ($d['downtime_hours'] ?? 0), 2)),
                'performed_by' => mb_substr(trim((string) ($d['performed_by'] ?? '')), 0, 150) ?: null,
                'supplier_id' => (int) ($d['supplier_id'] ?? 0) ?: null, 'next_due_date' => $next, 'created_by' => Auth::id(),
            ]);
            $upd = [];
            if ($m['last_maintenance_at'] === null || $date >= $m['last_maintenance_at']) {
                $upd['last_maintenance_at'] = $date;
                $upd['next_maintenance_at'] = $next;
            }
            // Fin d'une maintenance en cours : la machine revient en service
            if (!empty($d['back_in_service']) && in_array($m['status'], ['maintenance', 'down'], true)) {
                $upd['status'] = 'operational';
                $db->query('UPDATE machine_downtimes SET ended_at = NOW(), maintenance_id = COALESCE(maintenance_id, ?) WHERE machine_id = ? AND ended_at IS NULL', [$id, $m['id']]);
            }
            if ($upd) {
                $db->update('machines', $upd, 'id = :id', ['id' => $m['id']]);
            }
            // La notification de rappel devient caduque
            $db->query("UPDATE notifications SET read_at = NOW() WHERE type = 'maintenance_due' AND entity_type = 'machine' AND entity_id = ? AND read_at IS NULL", [$m['id']]);
            AuditLog::log('maintenance', 'machines', 'machine', (int) $m['id'], 'Maintenance ' . self::MAINTENANCE_TYPES[$type] . ' sur ' . $m['name'] . ' (' . money((float) ($d['cost'] ?? 0)) . ')');
            return $id;
        });
    }

    /** Déclare une panne / un arrêt : la machine passe « en panne » ou « en maintenance ». */
    public static function startDowntime(int $machineId, string $reason, string $status = 'down', ?string $startedAt = null): int
    {
        $db = Database::instance();
        $m = $db->fetch('SELECT * FROM machines WHERE id = ? AND deleted_at IS NULL', [$machineId]);
        if (!$m) {
            throw new \DomainException('Machine introuvable.');
        }
        $reason = trim($reason);
        if ($reason === '') {
            throw new \DomainException('Indiquez la cause de l\'arrêt.');
        }
        if ($db->fetchColumn('SELECT id FROM machine_downtimes WHERE machine_id = ? AND ended_at IS NULL', [$machineId])) {
            throw new \DomainException('Un arrêt est déjà en cours pour cette machine : clôturez-le d\'abord.');
        }
        $status = in_array($status, ['down', 'maintenance'], true) ? $status : 'down';
        $start = $startedAt && strtotime(str_replace('T', ' ', $startedAt)) ? date('Y-m-d H:i:s', strtotime(str_replace('T', ' ', $startedAt))) : date('Y-m-d H:i:s');
        return $db->transaction(function (Database $db) use ($m, $reason, $status, $start): int {
            $id = $db->insert('machine_downtimes', ['machine_id' => (int) $m['id'], 'started_at' => $start, 'reason' => mb_substr($reason, 0, 255), 'created_by' => Auth::id()]);
            $db->update('machines', ['status' => $status], 'id = :id', ['id' => $m['id']]);
            AuditLog::log('downtime', 'machines', 'machine', (int) $m['id'], 'Arrêt de ' . $m['name'] . ' : ' . $reason);
            NotificationService::create('maintenance_due', ($status === 'down' ? 'Machine en panne : ' : 'Machine en maintenance : ') . $m['name'], $reason,
                'machines/' . $m['id'], $status === 'down' ? 'danger' : 'warning', null, null, null, 'machine', (int) $m['id']);
            return $id;
        });
    }

    public static function endDowntime(int $machineId): void
    {
        $db = Database::instance();
        $m = $db->fetch('SELECT * FROM machines WHERE id = ? AND deleted_at IS NULL', [$machineId]);
        if (!$m) {
            throw new \DomainException('Machine introuvable.');
        }
        $db->transaction(function (Database $db) use ($m): void {
            $n = $db->query('UPDATE machine_downtimes SET ended_at = NOW() WHERE machine_id = ? AND ended_at IS NULL', [$m['id']])->rowCount();
            if (in_array($m['status'], ['down', 'maintenance'], true)) {
                $db->update('machines', ['status' => 'operational'], 'id = :id', ['id' => $m['id']]);
            } elseif (!$n) {
                throw new \DomainException('Aucun arrêt en cours pour cette machine.');
            }
            AuditLog::log('downtime_end', 'machines', 'machine', (int) $m['id'], $m['name'] . ' remise en service');
        });
    }

    /** Rappels de maintenance (échéance dans N jours ou dépassée). Une notification par machine et par jour au plus. */
    public static function refreshReminders(): int
    {
        $db = Database::instance();
        $days = $db->fetchColumn("SELECT days_before FROM notification_settings WHERE type = 'maintenance_due'");
        $days = $days === false || $days === null ? 7 : (int) $days;
        $n = 0;
        foreach ($db->fetchAll(
            "SELECT id, name, next_maintenance_at FROM machines WHERE deleted_at IS NULL AND is_active = 1 AND status <> 'retired'
               AND next_maintenance_at IS NOT NULL AND next_maintenance_at <= (CURDATE() + INTERVAL ? DAY)",
            [$days]
        ) as $m) {
            $late = $m['next_maintenance_at'] < date('Y-m-d');
            $id = NotificationService::create('maintenance_due',
                ($late ? 'Maintenance en retard : ' : 'Maintenance à prévoir : ') . $m['name'],
                'Échéance ' . ($late ? 'dépassée depuis le ' : 'le ') . format_date($m['next_maintenance_at']),
                'machines/' . $m['id'], $late ? 'danger' : 'warning', null, null, 'maintenance_due:' . $m['id'] . ':' . $m['next_maintenance_at'], 'machine', (int) $m['id']);
            $n += $id ? 1 : 0;
        }
        return $n;
    }
}
