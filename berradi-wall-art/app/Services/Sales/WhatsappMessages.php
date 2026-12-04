<?php

declare(strict_types=1);

namespace App\Services\Sales;

use App\Core\Database;

/**
 * v2.3 WhatsApp messages for each step of an order (confirmation of a cash-on-delivery order, production, shipped,
 * delivered, review request). The texts are templates (Ventes → WhatsApp) in French and Arabic; the order's
 * language is used. One click opens WhatsApp (web or phone) with the message ready to send to the customer.
 * The "À envoyer" list shows, for each recent order, the message of its current step not sent yet.
 *
 * Sending happens in WhatsApp itself: no WhatsApp Business API account, no cost, no message sent without the staff.
 */
final class WhatsappMessages
{
    public const STEPS = ['confirm', 'production', 'shipped', 'delivered', 'review'];
    public const PLACEHOLDERS = ['{name}', '{order}', '{total}', '{city}', '{address}', '{carrier}', '{tracking}', '{link}', '{shop}'];

    /** Step that matches the order's status now (null when nothing is due). */
    public static function stepFor(array $order): ?string
    {
        $s = (string) $order['status'];
        return match (true) {
            in_array($s, [OrderStatus::NEW, OrderStatus::AWAITING_CONFIRMATION], true) => 'confirm',
            in_array($s, [OrderStatus::APPROVED_FOR_PRODUCTION, OrderStatus::PRINTING, OrderStatus::FRAMING, OrderStatus::QUALITY_CONTROL, OrderStatus::READY_FOR_SHIPPING], true) => 'production',
            $s === OrderStatus::SHIPPED => 'shipped',
            $s === OrderStatus::DELIVERED => !empty($order['delivered_at']) && strtotime((string) $order['delivered_at']) <= time() - 86400 * max(0, (int) setting('whatsapp_review_days', 3)) ? 'review' : 'delivered',
            default => null,
        };
    }

    public static function template(string $step, string $locale): string
    {
        $locale = $locale === 'ar' ? 'ar' : 'fr';
        $custom = trim((string) setting('wa_tpl_' . $step . '_' . $locale, ''));
        return $custom !== '' ? $custom : \App\Core\Translator::get('whatsapp.tpl_' . $step, [], $locale);
    }

    /** Message ready to send for this order and step. */
    public static function message(array $order, string $step): string
    {
        $db = Database::instance();
        $ship = $db->fetch('SELECT courier, tracking_number, tracking_url FROM shipments WHERE order_id = ? ORDER BY id DESC LIMIT 1', [(int) $order['id']]);
        $first = trim(explode(' ', trim((string) $order['customer_name']))[0] ?? '');
        $link = match ($step) {
            'shipped' => (string) ($ship['tracking_url'] ?? '') !== '' ? (string) $ship['tracking_url'] : absolute_url('track'),
            'review' => $order['customer_id'] ? absolute_url('account/orders/' . $order['order_number']) : absolute_url(''),
            default => absolute_url('track'),
        };
        return strtr(self::template($step, (string) ($order['locale'] ?? 'fr')), [
            '{name}' => $first !== '' ? $first : (string) $order['customer_name'],
            '{order}' => (string) $order['order_number'],
            '{total}' => money((string) $order['grand_total']),
            '{city}' => (string) $order['shipping_city'],
            '{address}' => (string) $order['shipping_address'],
            '{carrier}' => (string) ($ship['courier'] ?? ''),
            '{tracking}' => (string) ($ship['tracking_number'] ?? ''),
            '{link}' => $link,
            '{shop}' => brand(),
        ]);
    }

    /** wa.me link to the customer's phone (Moroccan 06/07 numbers get the 212 prefix). */
    public static function link(array $order, string $step): string
    {
        return whatsapp_link(self::phone((string) $order['customer_phone']), self::message($order, $step));
    }

    public static function phone(string $raw): string
    {
        $n = preg_replace('/\D+/', '', $raw) ?? '';
        if (str_starts_with($n, '00')) {
            $n = substr($n, 2);
        }
        if (preg_match('/^0[5-7]\d{8}$/', $n)) {
            $n = '212' . substr($n, 1);
        }
        return $n;
    }

    /** @return list<string> steps already sent for an order */
    public static function sent(int $orderId): array
    {
        return array_column(Database::instance()->fetchAll('SELECT step FROM whatsapp_log WHERE order_id = ?', [$orderId]), 'step');
    }

    public static function markSent(int $orderId, string $step, ?int $userId): void
    {
        Database::instance()->query('INSERT IGNORE INTO whatsapp_log (order_id, step, user_id) VALUES (?, ?, ?)', [$orderId, $step, $userId]);
    }

    /**
     * Orders of the last 45 days whose current step message has not been sent.
     *
     * @return list<array<string,mixed>>
     */
    public static function due(int $limit = 100): array
    {
        $rows = Database::instance()->fetchAll(
            "SELECT o.*, (SELECT GROUP_CONCAT(step) FROM whatsapp_log w WHERE w.order_id = o.id) AS sent_steps FROM orders o
             WHERE o.status NOT IN ('cancelled','returned','confirmed','awaiting_artwork_approval') AND o.placed_at >= DATE_SUB(NOW(), INTERVAL 45 DAY)
             ORDER BY o.placed_at DESC LIMIT 400"
        );
        $out = [];
        foreach ($rows as $o) {
            $step = self::stepFor($o);
            if ($step === null || self::phone((string) $o['customer_phone']) === '' || in_array($step, explode(',', (string) $o['sent_steps']), true)) {
                continue;
            }
            $o['step'] = $step;
            $out[] = $o;
            if (count($out) >= $limit) {
                break;
            }
        }
        return $out;
    }
}
