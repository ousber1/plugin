<?php

declare(strict_types=1);

namespace App\Services\Sales;

use App\Core\Config;
use App\Core\Database;
use App\Services\ActivityLogger;
use App\Services\ImageUploadService;
use App\Services\Notifications\StaffNotifier;
use App\Services\UploadException;

/**
 * v2.3 returns, exchanges, reprints and questions (Mon compte → Mes demandes; admin Ventes → Service client).
 *
 * Rules (set in Service client → Réglages):
 *   - return / exchange / reprint requests only for a delivered order, within "returns_window_days" after delivery
 *     (questions can be asked at any time, with or without an order);
 *   - personalised items (photo, text, custom size) are made for one person: they cannot be returned because the
 *     customer changed their mind, only reprinted or refunded when damaged, badly printed or not as ordered;
 *   - up to 3 photos per message (damage, print defect), re-encoded (GPS / EXIF removed) and kept privately in
 *     storage/support: only the customer and the staff can see them.
 * Refunds and credit notes stay in Factures & avoirs, reprints in Production: the ticket records the decision.
 */
final class Support
{
    public const TYPES = ['return', 'exchange', 'reprint', 'question'];
    public const REASONS = ['damaged', 'print_quality', 'wrong_item', 'not_as_described', 'late', 'changed_mind', 'other'];
    public const STATUSES = ['open', 'in_progress', 'waiting_customer', 'resolved', 'closed'];
    public const RESOLUTIONS = ['refund', 'reprint', 'exchange', 'credit', 'none'];
    public const MAX_PHOTOS = 3;

    /** Delivered orders of the customer still inside the return window, with their items. @return list<array<string,mixed>> */
    public static function returnableOrders(int $customerId): array
    {
        $db = Database::instance();
        $days = max(0, (int) setting('returns_window_days', 14));
        $orders = $db->fetchAll(
            "SELECT id, order_number, delivered_at FROM orders WHERE customer_id = ? AND status = 'delivered' AND delivered_at IS NOT NULL
               AND delivered_at >= DATE_SUB(NOW(), INTERVAL ? DAY) ORDER BY delivered_at DESC LIMIT 20",
            [$customerId, $days]
        );
        foreach ($orders as &$o) {
            $o['items'] = $db->fetchAll(
                "SELECT oi.id, oi.title, oi.quantity, oi.product_type, oi.custom_design_id,
                        (SELECT COUNT(*) FROM order_customizations oc WHERE oc.order_item_id = oi.id) AS perso
                 FROM order_items oi WHERE oi.order_id = ? AND (oi.product_type IS NULL OR oi.product_type <> 'service') ORDER BY oi.id",
                [(int) $o['id']]
            );
            foreach ($o['items'] as &$it) {
                $it['personalised'] = $it['custom_design_id'] !== null || (int) $it['perso'] > 0;
            }
            unset($it);
        }
        unset($o);
        return $orders;
    }

    /** @return list<array<string,mixed>> all orders of the customer (questions) */
    public static function customerOrders(int $customerId): array
    {
        return Database::instance()->fetchAll('SELECT id, order_number, status FROM orders WHERE customer_id = ? ORDER BY id DESC LIMIT 30', [$customerId]);
    }

    /**
     * Check and open a request.
     *
     * @param array<string,mixed> $d type, order_id, order_item_id, reason, subject, message
     * @param list<array> $files uploaded photos
     * @return array{ok:bool,errors?:array<string,string>,reference?:string}
     */
    public static function open(int $customerId, array $d, array $files = []): array
    {
        $db = Database::instance();
        $type = (string) ($d['type'] ?? 'question');
        $errors = [];
        $orderId = (int) ($d['order_id'] ?? 0) ?: null;
        $itemId = (int) ($d['order_item_id'] ?? 0) ?: null;
        $reason = in_array($d['reason'] ?? '', self::REASONS, true) ? (string) $d['reason'] : null;
        if (!in_array($type, self::TYPES, true)) {
            $errors['type'] = __('support.err_type');
        } elseif ($type === 'question') {
            if ($orderId !== null && $db->value('SELECT id FROM orders WHERE id = ? AND customer_id = ?', [$orderId, $customerId]) === null) {
                $errors['order_id'] = __('support.err_order');
            }
            $itemId = null;
            $reason = null;
        } else {
            $ok = null;
            foreach (self::returnableOrders($customerId) as $o) {
                if ((int) $o['id'] === $orderId) {
                    foreach ($o['items'] as $it) {
                        if ((int) $it['id'] === $itemId) {
                            $ok = $it;
                        }
                    }
                }
            }
            if ($ok === null) {
                $errors['order_item_id'] = __('support.err_item', ['days' => (int) setting('returns_window_days', 14)]);
            } elseif ($reason === null) {
                $errors['reason'] = __('support.err_reason');
            } elseif ($ok['personalised'] && ($reason === 'changed_mind' || $type === 'exchange')) {
                $errors['reason'] = __('support.err_personalised');
            }
        }
        $subject = trim((string) ($d['subject'] ?? ''));
        $message = trim((string) ($d['message'] ?? ''));
        if ($subject === '' && $type !== 'question') {
            $subject = __('support.type_' . $type) . ($reason ? ' — ' . __('support.reason_' . $reason) : '');
        }
        if ($subject === '' || mb_strlen($subject) > 200) {
            $errors['subject'] = __('support.err_subject');
        }
        if (mb_strlen($message) < 10 || mb_strlen($message) > 4000) {
            $errors['message'] = __('support.err_message');
        }
        if (in_array($reason, ['damaged', 'print_quality'], true) && $files === [] && (bool) setting('returns_photo_required', true)) {
            $errors['photo_1'] = __('support.err_photo');
        }
        if ($errors !== []) {
            return ['ok' => false, 'errors' => $errors];
        }
        $photos = self::storePhotos($files); // throws UploadException
        $ref = '';
        for ($i = 0; $i < 5; $i++) {
            $ref = 'SAV-' . date('ym') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 5));
            if ($db->value('SELECT id FROM support_tickets WHERE reference = ?', [$ref]) === null) {
                break;
            }
        }
        $id = $db->transaction(function (Database $db) use ($ref, $customerId, $orderId, $itemId, $type, $reason, $subject, $message, $photos): int {
            $id = $db->insert('support_tickets', [
                'reference' => $ref, 'customer_id' => $customerId, 'order_id' => $orderId, 'order_item_id' => $itemId,
                'ticket_type' => $type, 'reason' => $reason, 'subject' => mb_substr($subject, 0, 200), 'last_message_at' => date('Y-m-d H:i:s'),
            ]);
            $db->insert('support_messages', ['ticket_id' => $id, 'author' => 'customer', 'body' => $message, 'photos' => $photos !== [] ? json_encode($photos) : null]);
            return $id;
        });
        StaffNotifier::notify('support.new', 'support.manage', __('support.notify_new', ['ref' => $ref, 'type' => __('support.type_' . $type)]), route('admin.support.show', ['id' => $id]), 'support_ticket', $id);
        ActivityLogger::log('support.opened', 'support_ticket', $id, $ref);
        return ['ok' => true, 'reference' => $ref];
    }

    /** Customer answer on their request (re-opens it). */
    public static function customerReply(array $ticket, string $message, array $files = []): void
    {
        $photos = self::storePhotos($files);
        $db = Database::instance();
        $db->insert('support_messages', ['ticket_id' => (int) $ticket['id'], 'author' => 'customer', 'body' => $message, 'photos' => $photos !== [] ? json_encode($photos) : null]);
        $db->update('support_tickets', [
            'last_message_at' => date('Y-m-d H:i:s'), 'staff_unread' => 1, 'customer_unread' => 0,
            'status' => in_array($ticket['status'], ['resolved', 'closed', 'waiting_customer'], true) ? 'open' : $ticket['status'], 'closed_at' => null,
        ], ['id' => (int) $ticket['id']]);
        StaffNotifier::notify('support.reply', 'support.manage', __('support.notify_reply', ['ref' => $ticket['reference']]), route('admin.support.show', ['id' => $ticket['id']]), 'support_ticket', (int) $ticket['id']);
    }

    /**
     * Staff answer / internal note / decision. The customer gets an e-mail for a visible answer.
     */
    public static function staffReply(array $ticket, int $userId, string $message, bool $internal, string $status, ?string $resolution): void
    {
        $db = Database::instance();
        if (!in_array($status, self::STATUSES, true)) {
            $status = (string) $ticket['status'];
        }
        $resolution = in_array($resolution, self::RESOLUTIONS, true) ? $resolution : null;
        if ($message !== '') {
            $db->insert('support_messages', ['ticket_id' => (int) $ticket['id'], 'author' => 'staff', 'user_id' => $userId, 'body' => $message, 'is_internal' => $internal ? 1 : 0]);
        }
        $visible = $message !== '' && !$internal;
        $db->update('support_tickets', [
            'status' => $status, 'resolution' => $resolution ?? $ticket['resolution'], 'assigned_to' => $ticket['assigned_to'] ?? $userId,
            'staff_unread' => 0, 'customer_unread' => $visible ? 1 : (int) $ticket['customer_unread'],
            'last_message_at' => $visible ? date('Y-m-d H:i:s') : $ticket['last_message_at'],
            'closed_at' => in_array($status, ['resolved', 'closed'], true) ? ($ticket['closed_at'] ?? date('Y-m-d H:i:s')) : null,
        ], ['id' => (int) $ticket['id']]);
        ActivityLogger::log('support.reply', 'support_ticket', (int) $ticket['id'], $status . ($resolution ? '/' . $resolution : ''));
        if ($visible) {
            $c = $db->fetch('SELECT first_name, email FROM customers WHERE id = ?', [(int) $ticket['customer_id']]);
            if ($c !== null && !empty($c['email'])) {
                \App\Services\Mailer::sendTemplate((string) $c['email'], __('support.mail_subject', ['ref' => $ticket['reference']]), 'marketing', [
                    'paragraphs' => [__('emails.hello', ['name' => (string) $c['first_name']]), __('support.mail_text', ['ref' => $ticket['reference']]), $message],
                    'buttonUrl' => absolute_url('account/support/' . $ticket['reference']), 'buttonLabel' => __('support.mail_button'),
                ]);
            }
        }
    }

    /**
     * @param list<array> $files
     * @return list<string> relative paths in storage/support
     */
    public static function storePhotos(array $files): array
    {
        $out = [];
        foreach (array_slice($files, 0, self::MAX_PHOTOS) as $file) {
            if (!extension_loaded('gd')) {
                throw new UploadException(__('validation.upload_failed'));
            }
            $v = ImageUploadService::validate($file, (array) Config::get('uploads.public_mimes'), 8);
            $rel = date('Y/m') . '/' . bin2hex(random_bytes(16)) . '.' . $v['ext'];
            $abs = storage_path('support/' . $rel);
            if (!is_dir(dirname($abs)) && !mkdir(dirname($abs), 0750, true) && !is_dir(dirname($abs))) {
                throw new UploadException(__('validation.upload_failed'));
            }
            if (!ImageUploadService::reencode($v['tmp'], $abs, $v['mime'], 1600)) {
                @unlink($abs);
                throw new UploadException(__('validation.upload_failed'));
            }
            $out[] = $rel;
        }
        return $out;
    }

    /** Absolute file of a support photo, or null. */
    public static function photoFile(?string $rel): ?string
    {
        if ($rel === null || !preg_match('#^\d{4}/\d{2}/[a-f0-9]{32}\.(jpg|png|webp)$#', $rel)) {
            return null;
        }
        $abs = storage_path('support/' . $rel);
        return is_file($abs) ? $abs : null;
    }

    /** @return list<array<string,mixed>> messages of a ticket (internal notes only for the staff) */
    public static function messages(int $ticketId, bool $staff): array
    {
        $rows = Database::instance()->fetchAll(
            'SELECT m.*, u.name AS user_name FROM support_messages m LEFT JOIN users u ON u.id = m.user_id WHERE m.ticket_id = ?' . ($staff ? '' : ' AND m.is_internal = 0') . ' ORDER BY m.id',
            [$ticketId]
        );
        foreach ($rows as &$r) {
            $r['photos'] = json_decode((string) ($r['photos'] ?? ''), true) ?: [];
        }
        unset($r);
        return $rows;
    }
}
