<?php
declare(strict_types=1);

namespace App\Services\WhatsApp;

use App\Core\Database;

/** Tableau de bord de la messagerie WhatsApp sur une période [from, to] (dates incluses). */
final class WaAnalytics
{
    public static function summary(string $from, string $to): array
    {
        $db = Database::instance();
        $p = [$from . ' 00:00:00', $to . ' 23:59:59'];
        $k = $db->fetch(
            "SELECT (SELECT COUNT(*) FROM wa_conversations) AS conversations,
                    (SELECT COUNT(*) FROM wa_conversations WHERE status <> 'closed') AS open_conv,
                    (SELECT COALESCE(SUM(unread_count), 0) FROM wa_conversations WHERE status <> 'closed') AS unread,
                    (SELECT COUNT(*) FROM wa_conversations WHERE status <> 'closed' AND awaiting_reply_since IS NOT NULL) AS awaiting,
                    (SELECT COUNT(*) FROM wa_conversations WHERE created_at BETWEEN ? AND ?) AS new_conv,
                    (SELECT COUNT(*) FROM wa_messages WHERE direction = 'in' AND created_at BETWEEN ? AND ?) AS msg_in,
                    (SELECT COUNT(*) FROM wa_messages WHERE direction = 'out' AND created_at BETWEEN ? AND ?) AS msg_out,
                    (SELECT COUNT(*) FROM wa_messages WHERE direction = 'out' AND status = 'failed' AND created_at BETWEEN ? AND ?) AS msg_failed,
                    (SELECT COUNT(*) FROM wa_messages WHERE direction = 'out' AND automation_code IS NOT NULL AND created_at BETWEEN ? AND ?) AS msg_auto",
            [...$p, ...$p, ...$p, ...$p, ...$p]);
        $k = array_map('intval', $k);
        $k['avg_response_min'] = self::avgResponse($from, $to);

        // Devis liés à une conversation, commandes et factures qui en découlent
        $quotes = $db->fetch(
            "SELECT COUNT(*) AS total, SUM(q.status IN ('draft','sent','pending')) AS pending, SUM(q.status IN ('accepted','converted')) AS converted,
                    COALESCE(SUM(CASE WHEN q.status IN ('accepted','converted') THEN q.total END), 0) AS converted_amount
               FROM quotations q WHERE q.deleted_at IS NULL AND q.created_at BETWEEN ? AND ?
                AND EXISTS (SELECT 1 FROM wa_conversation_documents d WHERE d.entity_type = 'quotation' AND d.entity_id = q.id)", $p);
        $orders = $db->fetch(
            "SELECT COUNT(*) AS n, COALESCE(SUM(so.total), 0) AS amount FROM sales_orders so WHERE so.status <> 'cancelled' AND so.order_date BETWEEN ? AND ?
                AND (EXISTS (SELECT 1 FROM wa_conversation_documents d WHERE d.entity_type = 'sales_order' AND d.entity_id = so.id)
                  OR EXISTS (SELECT 1 FROM wa_conversation_documents d WHERE d.entity_type = 'quotation' AND d.entity_id = so.quotation_id))", [$from, $to]);
        $sales = $db->fetch(
            "SELECT COUNT(*) AS n, COALESCE(SUM(i.total), 0) AS amount, COALESCE(SUM(i.paid_amount), 0) AS paid FROM invoices i
              WHERE i.status NOT IN ('draft','cancelled') AND i.issue_date BETWEEN ? AND ?
                AND (EXISTS (SELECT 1 FROM wa_conversation_documents d WHERE d.entity_type = 'invoice' AND d.entity_id = i.id)
                  OR EXISTS (SELECT 1 FROM wa_conversation_documents d JOIN sales_orders so ON so.quotation_id = d.entity_id AND d.entity_type = 'quotation' WHERE so.id = i.sales_order_id)
                  OR EXISTS (SELECT 1 FROM wa_conversation_documents d WHERE d.entity_type = 'sales_order' AND d.entity_id = i.sales_order_id))", [$from, $to]);
        $k['quotations'] = (int) $quotes['total'];
        $k['quotations_pending'] = (int) $quotes['pending'];
        $k['quotations_converted'] = (int) $quotes['converted'];
        $k['conversion_rate'] = $quotes['total'] > 0 ? round(100 * $quotes['converted'] / $quotes['total'], 1) : 0.0;
        $k['orders'] = (int) $orders['n'];
        $k['orders_amount'] = (float) $orders['amount'];
        $k['sales'] = (int) $sales['n'];
        $k['sales_amount'] = (float) $sales['amount'];
        $k['sales_paid'] = (float) $sales['paid'];

        return ['kpi' => $k, 'agents' => self::agents($from, $to), 'daily' => self::daily($from, $to)];
    }

    /**
     * Délai moyen de première réponse (minutes) : pour chaque message client, délai jusqu'au premier
     * message suivant envoyé par un agent (hors automatisations), sur les échanges débutant dans la période.
     */
    public static function avgResponse(string $from, string $to, ?int $userId = null): ?float
    {
        $sql = "SELECT AVG(TIMESTAMPDIFF(SECOND, i.created_at, r.first_reply)) / 60 FROM (
                  SELECT m.id, m.created_at,
                         (SELECT MIN(o.created_at) FROM wa_messages o WHERE o.conversation_id = m.conversation_id AND o.direction = 'out'
                             AND o.automation_code IS NULL AND o.id > m.id" . ($userId ? ' AND o.sent_by = ' . (int) $userId : '') . ") AS first_reply
                    FROM wa_messages m
                   WHERE m.direction = 'in' AND m.type <> 'reaction' AND m.created_at BETWEEN ? AND ?
                     AND NOT EXISTS (SELECT 1 FROM wa_messages p WHERE p.conversation_id = m.conversation_id AND p.direction = 'in' AND p.id < m.id
                                     AND p.id > COALESCE((SELECT MAX(x.id) FROM wa_messages x WHERE x.conversation_id = m.conversation_id AND x.direction = 'out' AND x.automation_code IS NULL AND x.id < m.id), 0))
                ) r JOIN wa_messages i ON i.id = r.id WHERE r.first_reply IS NOT NULL";
        $v = Database::instance()->fetchColumn($sql, [$from . ' 00:00:00', $to . ' 23:59:59']);
        return $v === null || $v === false ? null : round((float) $v, 1);
    }

    public static function agents(string $from, string $to): array
    {
        $db = Database::instance();
        $p = [$from . ' 00:00:00', $to . ' 23:59:59'];
        $rows = $db->fetchAll(
            "SELECT u.id, u.full_name,
                    (SELECT COUNT(*) FROM wa_messages m WHERE m.sent_by = u.id AND m.created_at BETWEEN ? AND ?) AS messages,
                    (SELECT COUNT(DISTINCT m.conversation_id) FROM wa_messages m WHERE m.sent_by = u.id AND m.created_at BETWEEN ? AND ?) AS conversations,
                    (SELECT COUNT(*) FROM wa_conversations v WHERE v.assigned_to = u.id AND v.status <> 'closed') AS open_assigned,
                    (SELECT COUNT(*) FROM wa_conversation_events e WHERE e.user_id = u.id AND e.action = 'close' AND e.created_at BETWEEN ? AND ?) AS closed,
                    (SELECT COUNT(*) FROM wa_conversation_documents d WHERE d.created_by = u.id AND d.entity_type = 'quotation' AND d.created_at BETWEEN ? AND ?) AS quotations
               FROM users u
              WHERE u.deleted_at IS NULL AND (EXISTS (SELECT 1 FROM wa_messages m WHERE m.sent_by = u.id) OR EXISTS (SELECT 1 FROM wa_conversations v WHERE v.assigned_to = u.id)
                    OR EXISTS (SELECT 1 FROM wa_agents a WHERE a.user_id = u.id))
              ORDER BY messages DESC, u.full_name", [...$p, ...$p, ...$p, ...$p]);
        foreach ($rows as &$r) {
            $r['avg_response_min'] = self::avgResponse($from, $to, (int) $r['id']);
        }
        return $rows;
    }

    public static function daily(string $from, string $to): array
    {
        $rows = Database::instance()->fetchAll(
            "SELECT DATE(created_at) AS d, SUM(direction = 'in') AS inbound, SUM(direction = 'out') AS outbound FROM wa_messages
              WHERE created_at BETWEEN ? AND ? GROUP BY DATE(created_at) ORDER BY d", [$from . ' 00:00:00', $to . ' 23:59:59']);
        $map = array_column($rows, null, 'd');
        $out = [];
        for ($t = strtotime($from); $t <= strtotime($to) && count($out) < 370; $t += 86400) {
            $d = date('Y-m-d', $t);
            $out[] = ['d' => $d, 'in' => (int) ($map[$d]['inbound'] ?? 0), 'out' => (int) ($map[$d]['outbound'] ?? 0)];
        }
        return $out;
    }
}
