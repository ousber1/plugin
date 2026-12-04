<?php

declare(strict_types=1);

namespace App\Services\Sales;

use App\Core\Database;
use App\Services\ActivityLogger;
use App\Services\Notifications\StaffNotifier;

/**
 * v2.3 business customers.
 *
 *   - Pro account: a registered customer asks for it (company, ICE, sector); the owner approves it and sets the
 *     discount (% on the goods, applied automatically in the cart). Quantity price breaks of each product still apply.
 *   - Bulk order form (/business/order): several products and quantities added to the cart at once.
 *   - Quote request (/business/quote): saved, the staff is notified, then turned into a real quotation
 *     (Factures & devis → Devis) from the request.
 */
final class Business
{
    public const SECTORS = ['corporate', 'hotel', 'restaurant', 'school', 'agency', 'events', 'retail', 'association', 'other'];
    public const PRODUCT_TYPES = ['wall', 'gift', 'laser', 'mixed'];
    public const QUOTE_STATUSES = ['new', 'in_progress', 'quoted', 'won', 'lost'];

    public static function enabled(): bool
    {
        return (bool) setting('b2b_enabled', true);
    }

    /** Pro discount (%) of the logged-in customer, 0 when none. */
    public static function discountPercent(?array $customer): float
    {
        if ($customer === null || !self::enabled()) {
            return 0.0;
        }
        static $cache = [];
        $id = (int) $customer['id'];
        if (!array_key_exists($id, $cache)) {
            $row = Database::instance()->fetch('SELECT business_status, business_discount FROM customers WHERE id = ?', [$id]);
            $cache[$id] = $row !== null && $row['business_status'] === 'approved' ? max(0.0, min(50.0, (float) $row['business_discount'])) : 0.0;
        }
        return $cache[$id];
    }

    /** @return array<string,mixed>|null business fields of a customer */
    public static function account(int $customerId): ?array
    {
        return Database::instance()->fetch('SELECT id, company_name, ice, business_status, business_discount, business_sector, business_requested_at FROM customers WHERE id = ?', [$customerId]);
    }

    /** The customer asks for a pro account. */
    public static function apply(int $customerId, string $company, ?string $ice, string $sector): void
    {
        $db = Database::instance();
        $db->update('customers', [
            'company_name' => $company, 'ice' => $ice !== null && $ice !== '' ? $ice : null,
            'business_sector' => in_array($sector, self::SECTORS, true) ? $sector : 'other',
            'business_status' => 'pending', 'business_requested_at' => date('Y-m-d H:i:s'),
        ], ['id' => $customerId]);
        StaffNotifier::notify('b2b.request', 'customers.manage', __('b2b.notify_request', ['company' => $company]), route('admin.b2b.accounts'), 'customer', $customerId);
        ActivityLogger::log('b2b.requested', 'customer', $customerId, $company);
    }

    /** Owner decision on a pro account. */
    public static function decide(int $customerId, string $status, float $discount): void
    {
        if (!in_array($status, ['approved', 'rejected', 'none', 'pending'], true)) {
            throw new \InvalidArgumentException('status');
        }
        Database::instance()->update('customers', [
            'business_status' => $status,
            'business_discount' => number_format($status === 'approved' ? max(0, min(50, $discount)) : 0, 2, '.', ''),
        ], ['id' => $customerId]);
        ActivityLogger::log('b2b.' . $status, 'customer', $customerId, (string) $discount);
        $c = Database::instance()->fetch('SELECT first_name, email, locale FROM customers WHERE id = ?', [$customerId]);
        if ($c !== null && !empty($c['email']) && in_array($status, ['approved', 'rejected'], true)) {
            \App\Services\Mailer::sendTemplate((string) $c['email'], __('b2b.mail_subject_' . $status), 'marketing', [
                'paragraphs' => array_filter([__('emails.hello', ['name' => (string) $c['first_name']]),
                    $status === 'approved' ? __('b2b.mail_approved', ['pct' => rtrim(rtrim(number_format($discount, 2, '.', ''), '0'), '.')]) : __('b2b.mail_rejected')]),
                'buttonUrl' => absolute_url($status === 'approved' ? 'business/order' : 'business/quote'),
                'buttonLabel' => $status === 'approved' ? __('b2b.bulk_title') : __('b2b.quote_title'),
            ]);
        }
    }

    /**
     * Save a quote request and notify the staff.
     *
     * @param array<string,mixed> $d validated fields
     */
    public static function createQuoteRequest(array $d, ?int $customerId, ?string $ip): string
    {
        $db = Database::instance();
        $ref = '';
        for ($i = 0; $i < 5; $i++) {
            $ref = 'DQ-' . date('ym') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 5));
            if ($db->value('SELECT id FROM quote_requests WHERE reference = ?', [$ref]) === null) {
                break;
            }
        }
        $id = $db->insert('quote_requests', [
            'reference' => $ref, 'customer_id' => $customerId,
            'company_name' => $d['company_name'], 'ice' => ($d['ice'] ?? '') !== '' ? $d['ice'] : null,
            'contact_name' => $d['contact_name'], 'email' => $d['email'], 'phone' => $d['phone'],
            'city' => ($d['city'] ?? '') !== '' ? $d['city'] : null,
            'product_type' => in_array($d['product_type'] ?? '', self::PRODUCT_TYPES, true) ? $d['product_type'] : null,
            'quantity' => max(1, (int) $d['quantity']), 'budget' => ($d['budget'] ?? '') !== '' ? $d['budget'] : null,
            'needed_by' => ($d['needed_by'] ?? '') !== '' ? $d['needed_by'] : null,
            'message' => $d['message'], 'ip' => $ip,
        ]);
        StaffNotifier::notify('b2b.quote', 'quotations.manage', __('b2b.notify_quote', ['ref' => $ref, 'company' => $d['company_name']]), route('admin.b2b.quotes.show', ['id' => $id]), 'quote_request', $id);
        \App\Services\Mailer::sendTemplate((string) $d['email'], __('b2b.mail_quote_subject', ['ref' => $ref]), 'marketing', [
            'paragraphs' => [__('emails.hello', ['name' => (string) $d['contact_name']]), __('b2b.mail_quote_text', ['ref' => $ref, 'days' => (int) setting('b2b_quote_reply_days', 2)])],
        ]);
        return $ref;
    }

    /** Products that can be ordered in bulk (no photo / text needed), with their sizes and quantity price breaks. */
    public static function bulkCatalogue(int $limit = 200): array
    {
        $db = Database::instance();
        $rows = $db->fetchAll(
            'SELECT p.id, p.title, p.slug, p.main_image, p.min_qty FROM products p
             WHERE p.is_active = 1 AND p.deleted_at IS NULL AND p.is_customizable = 0
               AND NOT EXISTS (SELECT 1 FROM product_personalization_fields f WHERE f.product_id = p.id AND f.is_required = 1)
             ORDER BY p.title LIMIT ' . $limit
        );
        $rows = \App\Services\TranslationService::apply('product', $rows, ['title']);
        $out = [];
        foreach ($rows as $p) {
            $variants = $db->fetchAll('SELECT id, name FROM product_variants WHERE product_id = ? AND is_active = 1 ORDER BY sort_order, id', [(int) $p['id']]);
            $opts = [];
            foreach ($variants === [] ? [null] : $variants as $v) {
                $info = \App\Services\CatalogService::purchasable((int) $p['id'], $v !== null ? (int) $v['id'] : null);
                if ($info !== null && (!$info['track_stock'] || $info['stock'] > 0)) {
                    $opts[] = ['variant_id' => $info['variant_id'], 'name' => (string) ($v['name'] ?? ''), 'price' => $info['unit_price']];
                }
            }
            if ($opts !== []) {
                $out[] = ['id' => (int) $p['id'], 'title' => (string) $p['title'], 'min_qty' => max(1, (int) $p['min_qty']), 'options' => $opts,
                    'tiers' => \App\Services\Catalog\Personalization::tiers((int) $p['id'])];
            }
        }
        return $out;
    }

    /**
     * Add the lines of the bulk order form to the cart.
     *
     * @param list<array{product_id:int,variant_id:?int,quantity:int}> $rows
     * @return array{added:int,errors:list<string>}
     */
    public static function addBulk(array $rows): array
    {
        $added = 0;
        $errors = [];
        foreach (array_slice($rows, 0, 30) as $r) {
            $qty = (int) ($r['quantity'] ?? 0);
            if ((int) ($r['product_id'] ?? 0) <= 0 || $qty <= 0) {
                continue;
            }
            $res = CartService::addProduct((int) $r['product_id'], !empty($r['variant_id']) ? (int) $r['variant_id'] : null, min($qty, 999));
            if ($res['ok']) {
                $added++;
            } else {
                $errors[] = (string) ($res['error'] ?? __('cart.unavailable'));
            }
        }
        return ['added' => $added, 'errors' => $errors];
    }
}
