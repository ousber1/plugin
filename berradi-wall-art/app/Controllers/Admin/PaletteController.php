<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Controller;
use App\Core\Database;
use App\Core\Response;

/**
 * v3.2 quick search of the back office (Ctrl+K / ⌘K): orders by number, name or phone, products by name or
 * reference, customers by name, e-mail or phone. Each group is returned only when the user may open it;
 * the admin pages themselves are taken from the sidebar the user already sees.
 */
final class PaletteController extends Controller
{
    public function search(): Response
    {
        $q = mb_substr(trim($this->request->str('q')), 0, 60);
        $out = ['q' => $q, 'orders' => [], 'products' => [], 'customers' => []];
        if (mb_strlen($q) < 2) {
            return $this->json($out);
        }
        $db = Database::instance();
        $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
        $digits = preg_replace('/\D+/', '', $q) ?? '';
        $phone = strlen($digits) >= 4 ? '%' . $digits . '%' : null;
        if (can('orders.view') || can('orders.manage')) {
            foreach ($db->fetchAll('SELECT id, order_number, customer_name, grand_total, status, created_at FROM orders
                    WHERE order_number LIKE ? OR customer_name LIKE ?' . ($phone ? ' OR customer_phone LIKE ?' : '') . '
                    ORDER BY (order_number = ?) DESC, id DESC LIMIT 6', array_merge([$like, $like], $phone ? [$phone] : [], [$q])) as $o) {
                $out['orders'][] = ['label' => $o['order_number'] . ' — ' . $o['customer_name'], 'meta' => money($o['grand_total']) . ' · ' . __('orders.status_' . $o['status']),
                    'url' => route('admin.orders.show', ['id' => $o['id']])];
            }
        }
        if (can('products.view') || can('products.manage')) {
            foreach ($db->fetchAll('SELECT p.id, p.title, p.sku, p.is_active FROM products p WHERE p.deleted_at IS NULL AND (p.title LIKE ? OR p.sku LIKE ? OR p.slug LIKE ?)
                    ORDER BY p.is_active DESC, p.title LIMIT 6', [$like, $like, $like]) as $p) {
                $out['products'][] = ['label' => (string) $p['title'], 'meta' => trim(($p['sku'] ?? '') . ((int) $p['is_active'] === 1 ? '' : ' · ' . __('admin.inactive'))),
                    'url' => can('products.manage') ? route('admin.products.edit', ['id' => $p['id']]) : route('admin.products.index', ['q' => $p['title']])];
            }
        }
        if (can('customers.view') || can('customers.manage')) {
            foreach ($db->fetchAll("SELECT id, first_name, last_name, email, phone FROM customers
                    WHERE CONCAT(first_name, ' ', last_name) LIKE ? OR email LIKE ?" . ($phone ? ' OR phone LIKE ?' : '') . ' ORDER BY id DESC LIMIT 6',
                    array_merge([$like, $like], $phone ? [$phone] : [])) as $c) {
                $out['customers'][] = ['label' => trim($c['first_name'] . ' ' . $c['last_name']), 'meta' => (string) ($c['email'] ?: $c['phone']),
                    'url' => route('admin.customers.show', ['id' => $c['id']])];
            }
        }
        return $this->json($out)->header('Cache-Control', 'private, no-store');
    }
}
