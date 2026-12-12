<?php

declare(strict_types=1);

namespace App\Services\Sales;

use App\Core\Database;
use App\Core\Translator;
use App\Services\Mailer;

/**
 * v3.3 "Prévenez-moi quand il revient": a visitor leaves an e-mail on an out-of-stock product; when the product
 * can be bought again (saved in the back office, or checked by the daily cron) one e-mail is sent and the request
 * is deleted. Only the address and the product are kept, nothing else.
 */
final class StockAlerts
{
    public static function enabled(): bool
    {
        return (bool) setting('stock_alerts_enabled', true);
    }

    /** @return 'ok'|'exists'|'not_out'|'invalid' */
    public static function subscribe(int $productId, string $email, string $locale): string
    {
        $email = mb_strtolower(trim($email));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 191) {
            return 'invalid';
        }
        $db = Database::instance();
        $p = $db->fetch('SELECT id, track_stock, stock_quantity FROM products WHERE id = ? AND is_active = 1 AND deleted_at IS NULL', [$productId]);
        if ($p === null || !((int) $p['track_stock'] === 1 && (int) $p['stock_quantity'] <= 0)) {
            return 'not_out';
        }
        if ($db->value('SELECT COUNT(*) FROM stock_alerts WHERE product_id = ?', [$productId]) >= 2000) {
            return 'exists';
        }
        $n = $db->query('INSERT IGNORE INTO stock_alerts (product_id, email, locale) VALUES (?, ?, ?)', [$productId, $email, $locale === 'ar' ? 'ar' : 'fr'])->rowCount();
        return $n > 0 ? 'ok' : 'exists';
    }

    public static function waiting(int $productId): int
    {
        try {
            return (int) Database::instance()->value('SELECT COUNT(*) FROM stock_alerts WHERE product_id = ?', [$productId]);
        } catch (\Throwable) {
            return 0;
        }
    }

    /** Sends the e-mails of products that can be bought again; returns the number of e-mails sent. */
    public static function notifyAvailable(?int $productId = null, int $limit = 200): int
    {
        try {
            $db = Database::instance();
            $rows = $db->fetchAll('SELECT a.id, a.email, a.locale, p.id AS product_id, p.title, p.slug FROM stock_alerts a
                JOIN products p ON p.id = a.product_id
                WHERE p.is_active = 1 AND p.deleted_at IS NULL AND (p.track_stock = 0 OR p.stock_quantity > 0)'
                . ($productId !== null ? ' AND p.id = ' . (int) $productId : '') . ' ORDER BY a.id LIMIT ' . max(1, min(1000, $limit)));
        } catch (\Throwable) {
            return 0; // before the v3.3 migration
        }
        $sent = 0;
        $ar = [];
        foreach ($rows as $r) {
            $locale = $r['locale'] === 'ar' ? 'ar' : 'fr';
            $title = (string) $r['title'];
            if ($locale === 'ar') {
                $ar[$r['product_id']] ??= (string) ($db->value("SELECT value FROM translations WHERE entity_type = 'product' AND entity_id = ? AND locale = 'ar' AND field = 'title'", [(int) $r['product_id']]) ?? '');
                $title = $ar[$r['product_id']] !== '' ? $ar[$r['product_id']] : $title;
            }
            $before = Translator::locale();
            Translator::setLocale($locale);
            try {
                $ok = Mailer::sendTemplate((string) $r['email'], __('stock.email_subject', ['product' => $title]), 'marketing', [
                    'paragraphs' => [__('stock.email_text', ['product' => $title]), __('stock.email_note')],
                    'buttonUrl' => absolute_url('product/' . $r['slug']),
                    'buttonLabel' => __('stock.email_button'),
                ]);
            } finally {
                Translator::setLocale($before);
            }
            if ($ok) {
                $db->query('DELETE FROM stock_alerts WHERE id = ?', [(int) $r['id']]);
                $sent++;
            }
        }
        return $sent;
    }
}
