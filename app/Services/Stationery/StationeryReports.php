<?php
declare(strict_types=1);

namespace App\Services\Stationery;

use App\Core\Database;

/**
 * Tableau de bord et rapports du module papeterie.
 * Ventes = prix HT convenu des créations passées en commande (statut « ready » ou au-delà) ;
 * coûts = coût de revient chiffré (stationery_costings) ; chute = feuilles de gâche du dernier chiffrage.
 */
final class StationeryReports
{
    public const REPORTS = ['types', 'customers', 'carnets', 'numbering', 'waste', 'approvals', 'design_time', 'turnaround', 'templates', 'repeat'];
    public const ORDERED = "('ready','printing','finishing','quality_control','ready_delivery','delivered')";

    private static function db(): Database
    {
        return Database::instance();
    }

    /** Bornes de dates validées (défaut : 90 derniers jours). */
    public static function period(?string $from, ?string $to): array
    {
        $ok = static fn(?string $d) => $d && preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d) !== false;
        $f = $ok($from) ? $from : date('Y-m-d', strtotime('-90 days'));
        $t = $ok($to) ? $to : date('Y-m-d');
        if ($f > $t) {
            [$f, $t] = [$t, $f];
        }
        return [$f, $t];
    }

    public static function kpis(): array
    {
        $db = self::db();
        $k = $db->fetch("SELECT COUNT(*) AS total,
                SUM(status = 'waiting_approval') AS waiting, SUM(status = 'approved') AS approved,
                SUM(status IN ('ready','printing','finishing','quality_control','ready_delivery')) AS in_production,
                SUM(status = 'delivered') AS completed,
                SUM(status IN ('draft','design','waiting_info')) AS in_design,
                COALESCE(SUM(CASE WHEN status IN " . self::ORDERED . " THEN price_ht END), 0) AS sales,
                COALESCE(SUM(CASE WHEN status IN " . self::ORDERED . " THEN total_cost END), 0) AS costs,
                SUM(deadline IS NOT NULL AND deadline < CURDATE() AND status NOT IN ('delivered','cancelled')) AS late
            FROM stationery_designs WHERE deleted_at IS NULL AND status <> 'cancelled'") ?: [];
        $k = array_map(static fn($v) => $v ?? 0, $k);
        $k['profit'] = round((float) $k['sales'] - (float) $k['costs'], 2);
        $k['requests'] = (int) $db->fetchColumn("SELECT COUNT(*) FROM stationery_portal_requests WHERE status = 'submitted'");
        $k['top_types'] = $db->fetchAll('SELECT t.name, t.name_ar, COUNT(*) AS n FROM stationery_designs d JOIN stationery_document_types t ON t.id = d.document_type_id
            WHERE d.deleted_at IS NULL AND d.status <> \'cancelled\' GROUP BY t.id ORDER BY n DESC LIMIT 6');
        $k['top_customers'] = $db->fetchAll("SELECT c.id, COALESCE(NULLIF(c.company_name, ''), c.full_name) AS name, COUNT(*) AS n,
                COALESCE(SUM(CASE WHEN d.status IN " . self::ORDERED . " THEN d.price_ht END), 0) AS sales
            FROM stationery_designs d JOIN customers c ON c.id = d.customer_id WHERE d.deleted_at IS NULL AND d.status <> 'cancelled'
            GROUP BY c.id ORDER BY sales DESC, n DESC LIMIT 6");
        return $k;
    }

    /** Rapport : ['columns' => [clé => libellé], 'rows' => [...], 'totals' => [...]] */
    public static function report(string $kind, string $from, string $to): array
    {
        $db = self::db();
        $range = [$from . ' 00:00:00', $to . ' 23:59:59'];
        switch ($kind) {
            case 'customers':
                $rows = $db->fetchAll("SELECT COALESCE(NULLIF(c.company_name, ''), c.full_name) AS label, COUNT(*) AS designs, SUM(d.quantity) AS quantity,
                        COALESCE(SUM(d.price_ht), 0) AS sales, COALESCE(SUM(d.total_cost), 0) AS costs
                    FROM stationery_designs d JOIN customers c ON c.id = d.customer_id
                    WHERE d.deleted_at IS NULL AND d.status IN " . self::ORDERED . " AND d.created_at BETWEEN ? AND ? GROUP BY c.id ORDER BY sales DESC", $range);
                return self::money($rows, ['label' => t('st.r.customer'), 'designs' => t('st.r.designs'), 'quantity' => t('st.r.quantity')]);
            case 'carnets':
                $rows = $db->fetchAll("SELECT t.name AS label, COUNT(*) AS designs, COALESCE(SUM(s.books), 0) AS books, COALESCE(SUM(s.books * s.sets_per_book), 0) AS sets,
                        COALESCE(SUM(s.books * s.sets_per_book * s.copies_per_set), 0) AS leaves
                    FROM stationery_designs d JOIN stationery_document_types t ON t.id = d.document_type_id JOIN stationery_carnet_specs s ON s.design_id = d.id
                    WHERE d.deleted_at IS NULL AND d.status IN " . self::ORDERED . " AND d.created_at BETWEEN ? AND ? GROUP BY t.id ORDER BY books DESC", $range);
                return ['columns' => ['label' => t('st.r.type'), 'designs' => t('st.r.designs'), 'books' => t('st.r.books'), 'sets' => t('st.r.sets'), 'leaves' => t('st.r.leaves')],
                    'rows' => $rows, 'totals' => self::sum($rows, ['designs', 'books', 'sets', 'leaves'])];
            case 'numbering':
                $rows = $db->fetchAll("SELECT n.name AS label, r.first_code, r.last_code, r.quantity, r.status, d.number AS design, r.created_at
                    FROM stationery_numbering_reservations r JOIN stationery_numbering_series n ON n.id = r.numbering_id LEFT JOIN stationery_designs d ON d.id = r.design_id
                    WHERE r.created_at BETWEEN ? AND ? ORDER BY r.id DESC", $range);
                return ['columns' => ['label' => t('st.r.series'), 'first_code' => t('st.r.first'), 'last_code' => t('st.r.last'), 'quantity' => t('st.r.quantity'),
                    'status' => t('st.r.status'), 'design' => t('st.r.design'), 'created_at' => t('st.r.date')],
                    'rows' => $rows, 'totals' => ['label' => t('st.r.total'), 'quantity' => array_sum(array_map(static fn($r) => $r['status'] === 'cancelled' ? 0 : (int) $r['quantity'], $rows))]];
            case 'waste':
                $rows = [];
                foreach ($db->fetchAll("SELECT d.number, d.title, c.result FROM stationery_designs d
                        JOIN stationery_costings c ON c.id = (SELECT MAX(id) FROM stationery_costings WHERE design_id = d.id)
                        WHERE d.deleted_at IS NULL AND d.status IN " . self::ORDERED . " AND d.created_at BETWEEN ? AND ? ORDER BY d.id DESC", $range) as $r) {
                    $res = json_decode((string) $r['result'], true) ?: [];
                    $wasteCost = array_sum(array_map(static fn($l) => $l['key'] === 'waste' ? (float) $l['total'] : 0.0, $res['lines'] ?? []));
                    $rows[] = ['label' => $r['number'] . ' — ' . $r['title'], 'sheets' => (int) ($res['calc']['sheets'] ?? 0), 'waste_sheets' => (int) ($res['calc']['waste_sheets'] ?? 0),
                        'utilization' => (float) ($res['calc']['utilization'] ?? 0), 'waste_cost' => round($wasteCost, 2)];
                }
                return ['columns' => ['label' => t('st.r.design'), 'sheets' => t('st.r.sheets'), 'waste_sheets' => t('st.r.waste_sheets'), 'utilization' => t('st.r.utilization'),
                    'waste_cost' => t('st.r.waste_cost')], 'rows' => $rows, 'totals' => self::sum($rows, ['sheets', 'waste_sheets', 'waste_cost'])];
            case 'approvals':
                return self::delays('proof_sent_at', 'approved_at', $range, t('st.r.approval_delay'));
            case 'design_time':
                return self::delays('created_at', 'proof_sent_at', $range, t('st.r.design_delay'));
            case 'turnaround':
                return self::delays('approved_at', 'delivered_at', $range, t('st.r.turnaround'));
            case 'templates':
                $rows = $db->fetchAll("SELECT s.name AS label, t.name AS type, s.usage_count AS uses,
                        (SELECT COUNT(*) FROM stationery_designs d WHERE d.template_id = s.id AND d.deleted_at IS NULL AND d.created_at BETWEEN ? AND ?) AS designs, s.last_used_at
                    FROM stationery_templates s JOIN stationery_document_types t ON t.id = s.document_type_id WHERE s.archived_at IS NULL AND s.usage_count > 0
                    ORDER BY designs DESC, uses DESC LIMIT 100", $range);
                return ['columns' => ['label' => t('st.r.template'), 'type' => t('st.r.type'), 'designs' => t('st.r.designs'), 'uses' => t('st.r.uses'), 'last_used_at' => t('st.r.last_used')],
                    'rows' => $rows, 'totals' => self::sum($rows, ['designs', 'uses'])];
            case 'repeat':
                $r = $db->fetch("SELECT COUNT(*) AS customers, SUM(n > 1) AS repeaters, SUM(n) AS designs, SUM(reorders) AS reorders FROM (
                        SELECT customer_id, COUNT(*) AS n, SUM(reorder_of_id IS NOT NULL) AS reorders FROM stationery_designs
                        WHERE deleted_at IS NULL AND status <> 'cancelled' AND created_at BETWEEN ? AND ? GROUP BY customer_id) x", $range) ?: [];
                $c = (int) ($r['customers'] ?? 0);
                $rows = [['label' => t('st.r.customers'), 'value' => $c], ['label' => t('st.r.repeaters'), 'value' => (int) ($r['repeaters'] ?? 0)],
                    ['label' => t('st.r.repeat_rate'), 'value' => $c ? round((int) $r['repeaters'] / $c * 100, 1) . ' %' : '0 %'],
                    ['label' => t('st.r.designs'), 'value' => (int) ($r['designs'] ?? 0)], ['label' => t('st.r.reorders'), 'value' => (int) ($r['reorders'] ?? 0)]];
                return ['columns' => ['label' => t('st.r.indicator'), 'value' => t('st.r.value')], 'rows' => $rows, 'totals' => null];
            case 'types':
            default:
                $rows = $db->fetchAll("SELECT t.name AS label, COUNT(*) AS designs, SUM(d.quantity) AS quantity, COALESCE(SUM(d.price_ht), 0) AS sales, COALESCE(SUM(d.total_cost), 0) AS costs
                    FROM stationery_designs d JOIN stationery_document_types t ON t.id = d.document_type_id
                    WHERE d.deleted_at IS NULL AND d.status IN " . self::ORDERED . " AND d.created_at BETWEEN ? AND ? GROUP BY t.id ORDER BY sales DESC", $range);
                return self::money($rows, ['label' => t('st.r.type'), 'designs' => t('st.r.designs'), 'quantity' => t('st.r.quantity')]);
        }
    }

    private static function money(array $rows, array $cols): array
    {
        foreach ($rows as &$r) {
            $r['profit'] = round((float) $r['sales'] - (float) $r['costs'], 2);
            $r['margin'] = (float) $r['sales'] > 0 ? round($r['profit'] / (float) $r['sales'] * 100, 1) : 0.0;
        }
        unset($r);
        $tot = self::sum($rows, array_merge(array_slice(array_keys($cols), 1), ['sales', 'costs', 'profit']));
        $tot['margin'] = (float) ($tot['sales'] ?? 0) > 0 ? round($tot['profit'] / $tot['sales'] * 100, 1) : 0.0;
        return ['columns' => $cols + ['sales' => t('st.r.sales'), 'costs' => t('st.r.costs'), 'profit' => t('st.r.profit'), 'margin' => t('st.r.margin')], 'rows' => $rows, 'totals' => $tot];
    }

    private static function sum(array $rows, array $keys): array
    {
        $t = ['label' => t('st.r.total')];
        foreach ($keys as $k) {
            $t[$k] = round(array_sum(array_map(static fn($r) => (float) ($r[$k] ?? 0), $rows)), 2);
        }
        return $t;
    }

    /** Délais moyens (en heures) entre deux étapes, par type de document. */
    private static function delays(string $start, string $end, array $range, string $label): array
    {
        $rows = self::db()->fetchAll("SELECT t.name AS label, COUNT(*) AS designs,
                ROUND(AVG(TIMESTAMPDIFF(MINUTE, d.{$start}, d.{$end})) / 60, 1) AS avg_hours,
                ROUND(MIN(TIMESTAMPDIFF(MINUTE, d.{$start}, d.{$end})) / 60, 1) AS min_hours,
                ROUND(MAX(TIMESTAMPDIFF(MINUTE, d.{$start}, d.{$end})) / 60, 1) AS max_hours
            FROM stationery_designs d JOIN stationery_document_types t ON t.id = d.document_type_id
            WHERE d.deleted_at IS NULL AND d.{$start} IS NOT NULL AND d.{$end} IS NOT NULL AND d.{$end} BETWEEN ? AND ? GROUP BY t.id ORDER BY avg_hours DESC", $range);
        $all = self::db()->fetch("SELECT COUNT(*) AS designs, ROUND(AVG(TIMESTAMPDIFF(MINUTE, {$start}, {$end})) / 60, 1) AS avg_hours FROM stationery_designs
            WHERE deleted_at IS NULL AND {$start} IS NOT NULL AND {$end} IS NOT NULL AND {$end} BETWEEN ? AND ?", $range) ?: [];
        return ['columns' => ['label' => t('st.r.type'), 'designs' => t('st.r.designs'), 'avg_hours' => $label, 'min_hours' => t('st.r.min_hours'), 'max_hours' => t('st.r.max_hours')],
            'rows' => $rows, 'totals' => ['label' => t('st.r.total'), 'designs' => (int) ($all['designs'] ?? 0), 'avg_hours' => (float) ($all['avg_hours'] ?? 0)]];
    }

    /** Export CSV (séparateur « ; », UTF-8 avec BOM pour Excel). */
    public static function csv(array $report): string
    {
        $h = fopen('php://temp', 'w+');
        fwrite($h, "\xEF\xBB\xBF");
        fputcsv($h, array_values($report['columns']), ';', '"', '');
        foreach ($report['rows'] as $r) {
            fputcsv($h, array_map(static fn($k) => self::cell($r[$k] ?? ''), array_keys($report['columns'])), ';', '"', '');
        }
        if ($report['totals']) {
            fputcsv($h, array_map(static fn($k) => self::cell($report['totals'][$k] ?? ''), array_keys($report['columns'])), ';', '"', '');
        }
        rewind($h);
        $s = (string) stream_get_contents($h);
        fclose($h);
        return $s;
    }

    /** Neutralise les formules (=, +, -, @) à l'ouverture dans un tableur. */
    private static function cell(mixed $v): string
    {
        $s = (string) $v;
        return $s !== '' && !is_numeric($s) && in_array($s[0], ['=', '+', '-', '@'], true) ? "'" . $s : $s;
    }
}
