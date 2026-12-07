<?php

declare(strict_types=1);

namespace App\Services\Sales;

use App\Core\Database;

/**
 * v3.3 confirmation desk: new orders to confirm by phone / WhatsApp before production (the main cost of cash on
 * delivery is the parcel refused at the door). Every attempt is logged; the result moves the order through the
 * normal workflow (confirmed / cancelled) so stock, notifications and history behave as usual.
 */
final class ConfirmationDesk
{
    public const OUTCOMES = ['confirmed', 'no_answer', 'callback', 'refused', 'wrong_number'];
    public const OPEN = [OrderStatus::NEW, OrderStatus::AWAITING_CONFIRMATION];

    /** @return list<array<string,mixed>> orders waiting for confirmation, call-backs due first */
    public static function queue(string $filter = 'all', int $limit = 100): array
    {
        $db = Database::instance();
        $rows = $db->fetchAll("SELECT o.id, o.order_number, o.status, o.customer_name, o.customer_phone, o.customer_email, o.shipping_city, o.shipping_country,
                o.shipping_address, o.grand_total, o.locale, o.customer_id, o.created_at, o.delivered_at, pm.code AS payment_code, pm.name AS payment_name,
                (SELECT COUNT(*) FROM order_calls c WHERE c.order_id = o.id) AS attempts,
                (SELECT c.outcome FROM order_calls c WHERE c.order_id = o.id ORDER BY c.id DESC LIMIT 1) AS last_outcome,
                (SELECT c.callback_at FROM order_calls c WHERE c.order_id = o.id ORDER BY c.id DESC LIMIT 1) AS callback_at
            FROM orders o LEFT JOIN payment_methods pm ON pm.id = o.payment_method_id
            WHERE o.status IN ('new', 'awaiting_confirmation')
            ORDER BY o.created_at ASC LIMIT " . max(1, min(300, $limit)));
        $now = date('Y-m-d H:i:s');
        $out = [];
        foreach ($rows as $r) {
            $r['risk'] = OrderRisk::assess($r);
            $r['due'] = $r['last_outcome'] !== 'callback' || ($r['callback_at'] !== null && $r['callback_at'] <= $now);
            if ($filter === 'risky' && $r['risk']['level'] === 'low') {
                continue;
            }
            if ($filter === 'todo' && !$r['due']) {
                continue;
            }
            $out[] = $r;
        }
        // call-backs that are due first, then never-called orders, then the others; oldest first inside each group
        usort($out, fn ($a, $b) => [self::rank($a), $a['created_at']] <=> [self::rank($b), $b['created_at']]);
        return $out;
    }

    private static function rank(array $r): int
    {
        if ($r['last_outcome'] === 'callback') {
            return $r['due'] ? 0 : 3;
        }
        return (int) $r['attempts'] === 0 ? 1 : 2;
    }

    /** @return array<string,int> */
    public static function counts(): array
    {
        $q = self::queue('all', 300);
        return ['all' => count($q), 'todo' => count(array_filter($q, fn ($r) => $r['due'])), 'risky' => count(array_filter($q, fn ($r) => $r['risk']['level'] !== 'low'))];
    }

    /**
     * Log a call and apply its result.
     *
     * @return string the order status after the call
     * @throws WorkflowException|\InvalidArgumentException
     */
    public static function log(int $orderId, string $outcome, ?string $note, ?string $callbackAt, ?int $userId, bool $block = false): string
    {
        if (!in_array($outcome, self::OUTCOMES, true)) {
            throw new \InvalidArgumentException('outcome');
        }
        $db = Database::instance();
        $order = $db->fetch('SELECT id, status, customer_phone FROM orders WHERE id = ?', [$orderId]);
        if ($order === null || !in_array($order['status'], self::OPEN, true)) {
            throw new WorkflowException(__('confirm.err_not_open'));
        }
        if ($outcome === 'callback' && ($callbackAt === null || strtotime($callbackAt) === false || strtotime($callbackAt) <= time())) {
            throw new \InvalidArgumentException('callback_at');
        }
        $note = $note !== null && trim($note) !== '' ? mb_substr(trim($note), 0, 255) : null;
        $db->insert('order_calls', ['order_id' => $orderId, 'user_id' => $userId, 'outcome' => $outcome, 'note' => $note,
            'callback_at' => $outcome === 'callback' ? date('Y-m-d H:i:s', (int) strtotime((string) $callbackAt)) : null]);
        $comment = __('confirm.history_' . $outcome) . ($note !== null ? ' — ' . $note : '');
        $status = (string) $order['status'];
        if ($outcome === 'confirmed') {
            OrderWorkflow::change($orderId, OrderStatus::CONFIRMED, ['comment' => $comment, 'user_id' => $userId, 'notify' => true]);
            $status = OrderStatus::CONFIRMED;
        } elseif ($outcome === 'refused' || $outcome === 'wrong_number') {
            OrderWorkflow::change($orderId, OrderStatus::CANCELLED, ['comment' => $comment, 'user_id' => $userId]);
            $status = OrderStatus::CANCELLED;
            if ($block) {
                OrderRisk::block((string) $order['customer_phone'], $comment, $orderId, $userId);
            }
        } else {
            if ($status === OrderStatus::NEW) {
                OrderWorkflow::change($orderId, OrderStatus::AWAITING_CONFIRMATION, ['comment' => $comment, 'user_id' => $userId]);
                $status = OrderStatus::AWAITING_CONFIRMATION;
            }
            $max = (int) setting('confirm_max_attempts', 0);
            if ($outcome === 'no_answer' && $max > 0
                && (int) $db->value("SELECT COUNT(*) FROM order_calls WHERE order_id = ? AND outcome = 'no_answer'", [$orderId]) >= $max) {
                OrderWorkflow::change($orderId, OrderStatus::CANCELLED, ['comment' => __('confirm.history_auto_cancel', ['n' => $max]), 'user_id' => $userId]);
                $status = OrderStatus::CANCELLED;
            }
        }
        return $status;
    }

    /** @return list<array<string,mixed>> */
    public static function calls(int $orderId): array
    {
        try {
            return Database::instance()->fetchAll('SELECT c.*, u.name AS user_name FROM order_calls c LEFT JOIN users u ON u.id = c.user_id WHERE c.order_id = ? ORDER BY c.id DESC', [$orderId]);
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * Confirmation and delivery performance on orders placed in the period (real statuses only).
     *
     * @return array<string,mixed>
     */
    public static function performance(string $from, string $to): array
    {
        $db = Database::instance();
        $args = [$from, $to];
        $t = $db->fetch("SELECT COUNT(*) AS orders,
                SUM(status NOT IN ('new', 'awaiting_confirmation', 'cancelled')) AS confirmed,
                SUM(status = 'cancelled') AS cancelled,
                SUM(status IN ('new', 'awaiting_confirmation')) AS pending,
                SUM(status = 'delivered') AS delivered,
                SUM(status = 'returned') AS returned,
                AVG(CASE WHEN status = 'delivered' AND delivered_at IS NOT NULL THEN TIMESTAMPDIFF(HOUR, created_at, delivered_at) END) AS hours_to_deliver
            FROM orders WHERE DATE(created_at) BETWEEN ? AND ?", $args) ?? [];
        $calls = $db->fetch('SELECT COUNT(*) AS calls, COUNT(DISTINCT c.order_id) AS called FROM order_calls c JOIN orders o ON o.id = c.order_id
            WHERE DATE(o.created_at) BETWEEN ? AND ?', $args) ?? [];
        $cities = $db->fetchAll("SELECT shipping_city AS city, COUNT(*) AS orders,
                SUM(status = 'cancelled') AS cancelled, SUM(status = 'delivered') AS delivered, SUM(status = 'returned') AS returned,
                AVG(CASE WHEN status = 'delivered' AND delivered_at IS NOT NULL THEN TIMESTAMPDIFF(HOUR, created_at, delivered_at) END) AS hours_to_deliver
            FROM orders WHERE DATE(created_at) BETWEEN ? AND ? GROUP BY shipping_city ORDER BY orders DESC, city LIMIT 30", $args);
        $rate = fn (int $a, int $b) => $b > 0 ? round($a * 100 / $b, 1) : null;
        $decided = (int) ($t['confirmed'] ?? 0) + (int) ($t['cancelled'] ?? 0);
        $finished = (int) ($t['delivered'] ?? 0) + (int) ($t['returned'] ?? 0);
        $cities = array_map(function (array $c) use ($rate): array {
            $fin = (int) $c['delivered'] + (int) $c['returned'];
            return ['city' => (string) $c['city'], 'orders' => (int) $c['orders'], 'cancelled' => (int) $c['cancelled'], 'delivered' => (int) $c['delivered'],
                'returned' => (int) $c['returned'], 'delivery_rate' => $rate((int) $c['delivered'], $fin),
                'days' => $c['hours_to_deliver'] !== null ? round((float) $c['hours_to_deliver'] / 24, 1) : null];
        }, $cities);
        return [
            'orders' => (int) ($t['orders'] ?? 0), 'confirmed' => (int) ($t['confirmed'] ?? 0), 'cancelled' => (int) ($t['cancelled'] ?? 0),
            'pending' => (int) ($t['pending'] ?? 0), 'delivered' => (int) ($t['delivered'] ?? 0), 'returned' => (int) ($t['returned'] ?? 0),
            'confirmation_rate' => $rate((int) ($t['confirmed'] ?? 0), $decided),
            'delivery_rate' => $rate((int) ($t['delivered'] ?? 0), $finished),
            'days_to_deliver' => isset($t['hours_to_deliver']) && $t['hours_to_deliver'] !== null ? round((float) $t['hours_to_deliver'] / 24, 1) : null,
            'calls_per_order' => (int) ($calls['called'] ?? 0) > 0 ? round((int) $calls['calls'] / (int) $calls['called'], 1) : null,
            'cities' => $cities,
        ];
    }
}
