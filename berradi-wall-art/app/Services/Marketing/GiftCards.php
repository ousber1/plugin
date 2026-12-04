<?php

declare(strict_types=1);

namespace App\Services\Marketing;

use App\Core\Database;
use App\Helpers\Money;
use App\Services\ActivityLogger;
use App\Services\Payments\PaymentService;

/**
 * Gift cards (cartes cadeaux): a prepaid balance identified by a code. Using one at checkout is a PAYMENT, not a
 * discount — the order total and its VAT are unchanged; the part paid by the card is recorded as a confirmed payment
 * ("Carte cadeau") and the card balance goes down. Cancelling the order gives the amount back to the card.
 * Every movement is kept in gift_card_transactions.
 */
final class GiftCards
{
    public const MAX_AMOUNT = 20000;

    public static function generateCode(): string
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'; // no 0/O, 1/I
        do {
            $parts = [];
            for ($p = 0; $p < 3; $p++) {
                $s = '';
                for ($i = 0; $i < 4; $i++) {
                    $s .= $alphabet[random_int(0, strlen($alphabet) - 1)];
                }
                $parts[] = $s;
            }
            $code = 'BWA-' . implode('-', $parts);
        } while (Database::instance()->value('SELECT id FROM gift_cards WHERE code = ?', [$code]) !== null);
        return $code;
    }

    public static function normalize(string $code): string
    {
        return strtoupper(preg_replace('/\s+/', '', trim($code)) ?? '');
    }

    /** @param array{recipient_name?:?string,recipient_email?:?string,sender_name?:?string,message?:?string,expires_at?:?string,customer_id?:?int,code?:?string} $d */
    public static function issue(string $amount, array $d, ?int $userId): int
    {
        $amount = Money::normalize($amount);
        if (Money::toCents($amount) <= 0 || Money::toCents($amount) > self::MAX_AMOUNT * 100) {
            throw new \InvalidArgumentException(__('giftcard.err_amount', ['max' => money((string) self::MAX_AMOUNT)]));
        }
        $db = Database::instance();
        return $db->transaction(function (Database $db) use ($amount, $d, $userId): int {
            $id = $db->insert('gift_cards', [
                'code' => $d['code'] ?? self::generateCode(), 'initial_amount' => $amount, 'balance' => $amount,
                'recipient_name' => $d['recipient_name'] ?? null, 'recipient_email' => $d['recipient_email'] ?? null,
                'sender_name' => $d['sender_name'] ?? null, 'message' => $d['message'] ?? null,
                'customer_id' => $d['customer_id'] ?? null, 'expires_at' => $d['expires_at'] ?? null, 'created_by' => $userId,
            ]);
            $db->insert('gift_card_transactions', ['gift_card_id' => $id, 'kind' => 'issue', 'amount' => $amount, 'created_by' => $userId]);
            ActivityLogger::log('giftcard.issued', 'gift_card', $id, null, ['amount' => $amount]);
            return $id;
        });
    }

    /**
     * A usable card, or the reason it cannot be used.
     *
     * @return array{ok:bool,card?:array<string,mixed>,error?:string}
     */
    public static function check(string $code): array
    {
        $code = self::normalize($code);
        if (!preg_match('/^BWA(-[A-Z0-9]{4}){3}$/', $code)) {
            return ['ok' => false, 'error' => __('giftcard.invalid')];
        }
        $c = Database::instance()->fetch('SELECT * FROM gift_cards WHERE code = ?', [$code]);
        if ($c === null || (int) $c['is_active'] !== 1) {
            return ['ok' => false, 'error' => __('giftcard.invalid')];
        }
        if ($c['expires_at'] !== null && (string) $c['expires_at'] < date('Y-m-d')) {
            return ['ok' => false, 'error' => __('giftcard.expired')];
        }
        if (Money::toCents((string) $c['balance']) <= 0) {
            return ['ok' => false, 'error' => __('giftcard.empty')];
        }
        return ['ok' => true, 'card' => $c];
    }

    /** Usable card by id (cart), or null. */
    public static function usable(?int $id): ?array
    {
        if ($id === null) {
            return null;
        }
        $code = Database::instance()->value('SELECT code FROM gift_cards WHERE id = ?', [$id]);
        $r = is_string($code) ? self::check($code) : ['ok' => false];
        return $r['ok'] ? $r['card'] : null;
    }

    /**
     * Inside the order transaction: take $amount from the card (locked, never below zero), record the payment.
     */
    public static function redeem(Database $db, int $cardId, int $orderId, string $amount): void
    {
        $ok = $db->query(
            'UPDATE gift_cards SET balance = balance - ? WHERE id = ? AND is_active = 1 AND balance >= ? AND (expires_at IS NULL OR expires_at >= CURDATE())',
            [$amount, $cardId, $amount]
        )->rowCount() === 1;
        if (!$ok) {
            throw new \App\Core\ValidationException(['gift_card' => __('giftcard.changed')]);
        }
        $db->insert('gift_card_transactions', ['gift_card_id' => $cardId, 'order_id' => $orderId, 'kind' => 'redeem', 'amount' => Money::sub('0', $amount)]);
        $db->update('orders', ['gift_card_amount' => $amount], ['id' => $orderId]);
        PaymentService::recordConfirmed($orderId, $amount, self::methodId(), null, (string) $db->value('SELECT code FROM gift_cards WHERE id = ?', [$cardId]));
    }

    /** Order cancelled: the amount taken goes back on the card and the payment is reversed. Inside the caller's transaction. */
    public static function refundForOrder(Database $db, int $orderId): void
    {
        foreach ($db->fetchAll("SELECT gift_card_id, SUM(amount) AS net FROM gift_card_transactions WHERE order_id = ? AND kind IN ('redeem','refund') GROUP BY gift_card_id", [$orderId]) as $r) {
            $back = Money::sub('0', (string) $r['net']); // net is negative while something is still taken
            if (Money::toCents($back) <= 0) {
                continue;
            }
            $db->query('UPDATE gift_cards SET balance = balance + ? WHERE id = ?', [$back, (int) $r['gift_card_id']]);
            $db->insert('gift_card_transactions', ['gift_card_id' => (int) $r['gift_card_id'], 'order_id' => $orderId, 'kind' => 'refund', 'amount' => $back, 'note' => 'Commande annulée']);
            $paid = (string) $db->value('SELECT amount_paid FROM orders WHERE id = ?', [$orderId]);
            if (Money::compare($paid, $back) >= 0) {
                PaymentService::refund($orderId, $back, self::methodId(), __('giftcard.refund_reason'));
            }
        }
    }

    /** Manual correction by the staff (positive or negative), never below zero. */
    public static function adjust(int $cardId, string $amount, string $note, ?int $userId): void
    {
        $amount = Money::normalize($amount);
        Database::instance()->transaction(function (Database $db) use ($cardId, $amount, $note, $userId): void {
            $c = $db->fetch('SELECT balance FROM gift_cards WHERE id = ? FOR UPDATE', [$cardId]);
            if ($c === null) {
                throw new \App\Core\HttpException(404);
            }
            $new = Money::add((string) $c['balance'], $amount);
            if (Money::toCents($new) < 0) {
                throw new \InvalidArgumentException(__('giftcard.err_negative'));
            }
            $db->update('gift_cards', ['balance' => $new], ['id' => $cardId]);
            $db->insert('gift_card_transactions', ['gift_card_id' => $cardId, 'kind' => 'adjust', 'amount' => $amount, 'note' => mb_substr($note, 0, 255), 'created_by' => $userId]);
        });
        ActivityLogger::log('giftcard.adjusted', 'gift_card', $cardId, null, ['amount' => $amount]);
    }

    public static function methodId(): int
    {
        $id = Database::instance()->value("SELECT id FROM payment_methods WHERE code = 'gift_card'");
        if ($id === null) {
            throw new \RuntimeException('gift_card payment method missing (run the update)');
        }
        return (int) $id;
    }
}
