<?php

declare(strict_types=1);

namespace App\Services\Marketing;

use App\Core\Database;
use App\Core\Translator;
use App\Helpers\Money;
use App\Services\Mailer;

/**
 * Marketing e-mails: gift card to its recipient, abandoned-cart reminder (one per cart, with a private link that
 * brings the cart back), birthday coupon (customers who accepted e-mails only). Each is sent in the customer's
 * language.
 */
final class MarketingMailer
{
    private static function inLocale(string $locale, callable $fn): bool
    {
        $before = Translator::locale();
        Translator::setLocale(in_array($locale, ['fr', 'ar'], true) ? $locale : 'fr');
        try {
            return (bool) $fn();
        } finally {
            Translator::setLocale($before);
        }
    }

    public static function giftCard(array $card, string $locale = 'fr'): bool
    {
        if (empty($card['recipient_email'])) {
            return false;
        }
        return self::inLocale($locale, fn () => Mailer::sendTemplate((string) $card['recipient_email'], __('giftcard.email_subject'), 'marketing', [
            'paragraphs' => array_values(array_filter([
                __('emails.hello', ['name' => (string) ($card['recipient_name'] ?: '')]),
                __('giftcard.email_intro', ['sender' => (string) ($card['sender_name'] ?: setting('company_name', 'BERRADI WALL ART')), 'amount' => money((string) $card['initial_amount'])]),
                (string) ($card['message'] ?? ''),
                __('giftcard.email_use'),
            ])),
            'code' => (string) $card['code'],
            'buttonUrl' => absolute_url('shop'), 'buttonLabel' => __('cart.continue'),
            'footnote' => $card['expires_at'] ? __('giftcard.valid_until', ['date' => format_date((string) $card['expires_at'])]) : null,
        ]));
    }

    /** Reminder for a cart left without ordering; creates the private link that restores it. */
    public static function cartReminder(int $cartId): bool
    {
        $db = Database::instance();
        $cart = $db->fetch("SELECT c.*, cu.first_name, cu.locale AS customer_locale FROM carts c LEFT JOIN customers cu ON cu.id = c.customer_id WHERE c.id = ? AND c.status IN ('active','abandoned')", [$cartId]);
        if ($cart === null || empty($cart['email'])) {
            return false;
        }
        $lines = \App\Services\Sales\CartService::lines($cart);
        if ($lines === []) {
            return false;
        }
        $token = bin2hex(random_bytes(24));
        $db->update('carts', ['recovery_token' => hash('sha256', $token), 'abandoned_notified_at' => date('Y-m-d H:i:s'), 'status' => 'abandoned'], ['id' => $cartId]);
        $items = array_map(fn ($l) => [(string) $l['title'] . ' × ' . (int) $l['quantity'], money((string) $l['line_total'])], $lines);
        $url = absolute_url('cart/recover/' . $cartId . '/' . $token);
        return self::inLocale((string) ($cart['customer_locale'] ?? 'fr'), fn () => Mailer::sendTemplate((string) $cart['email'], __('carts.email_subject'), 'marketing', [
            'paragraphs' => [__('emails.hello', ['name' => (string) ($cart['first_name'] ?? '')]), __('carts.email_text')],
            'items' => $items,
            'buttonUrl' => $url, 'buttonLabel' => __('carts.email_button'),
            'footnote' => __('carts.email_footnote'),
        ]));
    }

    /** Birthday coupons of the day (cron). Returns how many were sent. */
    public static function birthdays(): int
    {
        if (!(bool) setting('birthday_enabled', false)) {
            return 0;
        }
        $db = Database::instance();
        $year = (int) date('Y');
        $rows = $db->fetchAll(
            "SELECT id, first_name, email, locale FROM customers
             WHERE birth_date IS NOT NULL AND DATE_FORMAT(birth_date, '%m-%d') = DATE_FORMAT(CURDATE(), '%m-%d')
               AND (birthday_coupon_year IS NULL OR birthday_coupon_year < ?) AND marketing_opt_in = 1 AND is_active = 1
               AND deleted_at IS NULL AND email IS NOT NULL",
            [$year]
        );
        $pct = max(1, min(90, (int) setting('birthday_discount_percent', 15)));
        $days = max(1, (int) setting('birthday_valid_days', 30));
        $sent = 0;
        foreach ($rows as $c) {
            $code = 'BDAY-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 6));
            $db->insert('coupons', [
                'code' => $code, 'description' => 'Anniversaire ' . $year, 'discount_type' => 'percent', 'discount_value' => (string) $pct,
                'customer_id' => (int) $c['id'], 'usage_limit' => 1, 'usage_limit_per_customer' => 1,
                'starts_at' => date('Y-m-d 00:00:00'), 'ends_at' => date('Y-m-d 23:59:59', strtotime('+' . $days . ' days')), 'is_active' => 1,
            ]);
            $db->update('customers', ['birthday_coupon_year' => $year], ['id' => (int) $c['id']]);
            $ok = self::inLocale((string) $c['locale'], fn () => Mailer::sendTemplate((string) $c['email'], __('carts.bday_subject'), 'marketing', [
                'paragraphs' => [__('emails.hello', ['name' => (string) $c['first_name']]), __('carts.bday_text', ['pct' => $pct, 'days' => $days])],
                'code' => $code, 'buttonUrl' => absolute_url('shop'), 'buttonLabel' => __('cart.continue'),
                'footnote' => __('carts.bday_footnote'),
            ]));
            $sent += $ok ? 1 : 0;
        }
        return $sent;
    }

    /** Automatic reminders (cron): carts with an e-mail, idle for N hours, never reminded. */
    public static function dueReminders(): int
    {
        if (!(bool) setting('cart_reminder_auto', false)) {
            return 0;
        }
        $hours = max(1, (int) setting('cart_reminder_hours', 3));
        $ids = Database::instance()->fetchAll(
            "SELECT c.id FROM carts c WHERE c.status IN ('active','abandoned') AND c.email IS NOT NULL AND c.abandoned_notified_at IS NULL
               AND c.last_activity_at < NOW() - INTERVAL ? HOUR AND c.last_activity_at > NOW() - INTERVAL 7 DAY
               AND EXISTS (SELECT 1 FROM cart_items i WHERE i.cart_id = c.id) LIMIT 50",
            [$hours]
        );
        $n = 0;
        foreach ($ids as $r) {
            $n += self::cartReminder((int) $r['id']) ? 1 : 0;
        }
        return $n;
    }

    public static function moneyOf(string $v): string
    {
        return Money::normalize($v);
    }
}
