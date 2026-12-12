<?php

declare(strict_types=1);

namespace App\Services\Shipping;

use App\Core\Database;
use App\Core\Logger;
use App\Helpers\Money;
use App\Services\ActivityLogger;
use App\Services\Crypt;
use App\Services\Http\HttpClient;
use App\Services\Http\HttpException;
use App\Services\Sales\ShipmentService;
use App\Services\SettingsService;

/**
 * YouCan Ship (ship.youcan.shop) — create the parcel of an order with the carrier and follow its status.
 *
 * API used (public reference https://ship.youcan.shop/docs):
 *   POST auth/login {email, password} → {token}          (JWT, about 1 hour; renewed automatically)
 *   GET  addresses | shipping-companies | cities          (choices shown in the settings)
 *   POST packages {pickup_address_id, money_collect_type, payment_method (1 COD / 2 prepaid), shipping_company_id,
 *                  customer_first_name, customer_last_name, customer_phone, customer_city, customer_address,
 *                  package_value, collect_money, ref, seller_note} → {data:{id, delivery_status, …}}
 *   GET  packages/{id} → delivery_status 1 pending, 2 assigned, 3 picked up, 4 delivered, 5 cash return, -1 canceled
 * The reference shows both "packages" and "package" in its examples: the other spelling is tried on a 404.
 * Labels are printed from the YouCan Ship dashboard (no label endpoint in the API).
 */
final class YouCanShip
{
    public const BASE = 'https://ship.youcan.shop/api/';
    public const PROVIDER = 'youcan_ship';
    public const COURIER = 'YouCan Ship';
    /** delivery_status → our shipment status */
    public const STATUS_MAP = [1 => 'pending', 2 => 'pending', 3 => 'picked_up', 4 => 'delivered', 5 => 'returned', -1 => 'failed'];
    public const STATUS_KEYS = [1 => 'pending', 2 => 'assigned', 3 => 'picked_up', 4 => 'delivered', 5 => 'cash_return', -1 => 'canceled'];

    /** Label of the carrier's status (unknown codes shown as they are). */
    public static function statusLabel(?string $key): string
    {
        $key = (string) $key;
        return in_array($key, self::STATUS_KEYS, true) ? __('ycship.st_' . $key) : ($key !== '' ? '#' . $key : '—');
    }

    public static function base(): string
    {
        $env = getenv('YOUCAN_SHIP_URL');
        return is_string($env) && $env !== '' ? rtrim($env, '/') . '/' : self::BASE;
    }

    public static function enabled(): bool
    {
        return (bool) setting('ycship_enabled', false) && self::configured();
    }

    public static function configured(): bool
    {
        return (string) setting('ycship_email', '') !== '' && self::password() !== '';
    }

    public static function password(): string
    {
        $enc = (string) setting('ycship_password', '');
        if ($enc === '') {
            return '';
        }
        try {
            return Crypt::decrypt($enc);
        } catch (\Throwable) {
            return '';
        }
    }

    /** @return list<array<string,mixed>> cached choice lists: addresses | companies | cities */
    public static function cached(string $what): array
    {
        $v = json_decode((string) setting('ycship_cache_' . $what, '[]'), true);
        return is_array($v) ? array_values(array_filter($v, 'is_array')) : [];
    }

    /** JWT, logging in again when missing or older than 50 minutes. */
    private static function token(bool $fresh = false): string
    {
        if (!$fresh) {
            $enc = (string) setting('ycship_token', '');
            $at = (int) setting('ycship_token_at', 0);
            if ($enc !== '' && $at > time() - 3000) {
                try {
                    return Crypt::decrypt($enc);
                } catch (\Throwable) {
                }
            }
        }
        $res = self::send('POST', 'auth/login', ['email' => (string) setting('ycship_email', ''), 'password' => self::password()], null);
        $token = is_array($res['json']) ? (string) ($res['json']['token'] ?? '') : '';
        if ($res['status'] !== 200 || $token === '') {
            throw new HttpException(__('ycship.err_login'));
        }
        SettingsService::set('ycship_token', Crypt::encrypt($token), 'youcan_ship', 'string');
        SettingsService::set('ycship_token_at', (string) time(), 'youcan_ship', 'string');
        return $token;
    }

    /** @param array<string,mixed>|null $body @return array{status:int,json:mixed,body:string} */
    private static function send(string $method, string $path, ?array $body, ?string $token): array
    {
        $headers = $token !== null ? ['Authorization' => 'Bearer ' . $token] : [];
        return HttpClient::request($method, self::base() . $path, $headers, $body);
    }

    /**
     * Authenticated call; logs in again once on 401, tries the other documented spelling on 404.
     *
     * @param array<string,mixed>|null $body
     * @return array{status:int,json:mixed,body:string}
     */
    public static function call(string $method, string $path, ?array $body = null): array
    {
        if (!self::configured()) {
            throw new HttpException(__('ycship.err_not_configured'));
        }
        $res = self::send($method, $path, $body, self::token());
        if ($res['status'] === 401) {
            $res = self::send($method, $path, $body, self::token(true));
        }
        if ($res['status'] === 404 || $res['status'] === 405) {
            $alt = preg_match('#^packages(/|$)#', $path) ? preg_replace('#^packages#', 'package', $path) : null;
            if ($alt !== null) {
                $other = self::send($method, (string) $alt, $body, self::token());
                if ($other['status'] !== 404 && $other['status'] !== 405) {
                    return $other;
                }
            }
        }
        return $res;
    }

    /** @return list<array<string,mixed>> the "data" list of a response */
    private static function dataList(array $res): array
    {
        $d = is_array($res['json']) ? ($res['json']['data'] ?? $res['json']) : [];
        return is_array($d) ? array_values(array_filter($d, 'is_array')) : [];
    }

    /** Explain an API error to the team (validation messages included, never the token). */
    public static function error(array $res): string
    {
        $j = is_array($res['json']) ? $res['json'] : [];
        $msg = (string) ($j['message'] ?? $j['error'] ?? '');
        $details = [];
        foreach ((array) ($j['errors'] ?? $j['fields'] ?? []) as $field => $list) {
            $details[] = $field . ' : ' . implode(', ', array_map('strval', (array) $list));
        }
        $text = trim($msg . ($details ? ' (' . implode(' ; ', $details) . ')' : ''));
        return __('ycship.err_api', ['status' => $res['status'], 'message' => $text !== '' ? mb_substr($text, 0, 300) : '—']);
    }

    /**
     * Test the connection and refresh the choice lists.
     *
     * @return array{addresses:int,companies:int,cities:int}
     */
    public static function connect(): array
    {
        self::token(true);
        $out = [];
        foreach (['addresses' => 'addresses', 'companies' => 'shipping-companies', 'cities' => 'cities'] as $key => $path) {
            $res = self::call('GET', $path);
            if ($res['status'] !== 200) {
                throw new HttpException(self::error($res));
            }
            $list = self::dataList($res);
            $keep = match ($key) {
                'addresses' => fn ($a) => ['id' => (string) ($a['id'] ?? ''), 'name' => trim((string) ($a['full_name'] ?? '') . ' — ' . (string) ($a['address'] ?? $a['first_line'] ?? '') . ', ' . (string) (is_array($a['city'] ?? null) ? ($a['city']['name'] ?? '') : ($a['city'] ?? '')), ' —,')],
                'companies' => fn ($c) => ['id' => (string) ($c['id'] ?? ''), 'name' => (string) ($c['name'] ?? ''), 'price' => (string) ($c['shipping_price'] ?? ''), 'return_price' => (string) ($c['return_price'] ?? ''), 'enabled' => !array_key_exists('is_enabled', $c) || (bool) $c['is_enabled']],
                default => fn ($c) => ['id' => (string) ($c['id'] ?? ''), 'name' => (string) ($c['name'] ?? '')],
            };
            $rows = array_values(array_filter(array_map($keep, $list), fn ($r) => $r['id'] !== ''));
            SettingsService::set('ycship_cache_' . $key, (string) json_encode($rows, JSON_UNESCAPED_UNICODE), 'youcan_ship', 'string');
            $out[$key] = count($rows);
        }
        SettingsService::set('ycship_connected_at', date('Y-m-d H:i:s'), 'youcan_ship', 'string');
        return $out;
    }

    /** City of the order as YouCan Ship knows it (same name, accents and case ignored), or null. */
    public static function matchCity(string $city): ?string
    {
        $norm = fn (string $s) => strtolower(trim((string) preg_replace('/[^a-z0-9]+/i', ' ', \App\Helpers\Str::slug($s))));
        $want = $norm($city);
        foreach (self::cached('cities') as $c) {
            if ($want !== '' && $norm((string) $c['name']) === $want) {
                return (string) $c['name'];
            }
        }
        return null;
    }

    /** @return array{first:string,last:string} */
    public static function splitName(string $name): array
    {
        $parts = preg_split('/\s+/', trim($name), 2) ?: [''];
        return ['first' => $parts[0], 'last' => ($parts[1] ?? '') !== '' ? $parts[1] : $parts[0]];
    }

    /**
     * Package body for an order. Unpaid balance = cash on delivery; nothing left to pay = prepaid.
     *
     * @param array<string,mixed> $order
     * @return array<string,mixed>
     */
    public static function packageBody(array $order, string $city, string $note = ''): array
    {
        $due = (string) $order['balance_due'];
        $cod = Money::toCents($due) > 0;
        $name = self::splitName((string) $order['customer_name']);
        $items = (int) Database::instance()->value('SELECT COALESCE(SUM(quantity), 0) FROM order_items WHERE order_id = ?', [(int) $order['id']]);
        $note = trim($note !== '' ? $note : (string) setting('ycship_note', ''));
        return [
            'pickup_address_id' => (string) setting('ycship_pickup_address_id', ''),
            'money_collect_type' => (int) setting('ycship_collect_type', 1) === 2 ? 2 : 1,
            'payment_method' => $cod ? 1 : 2,
            'shipping_company_id' => (string) setting('ycship_company_id', ''),
            'customer_first_name' => mb_substr($name['first'], 0, 60),
            'customer_last_name' => mb_substr($name['last'], 0, 60),
            'customer_phone' => (string) $order['customer_phone'],
            'customer_city' => $city,
            'customer_address' => mb_substr(trim((string) ($order['shipping_address'] ?? '')), 0, 250),
            'package_value' => Money::normalize((string) $order['grand_total']),
            'collect_money' => $cod ? Money::normalize($due) : '0.00',
            'ref' => (string) $order['order_number'],
            'seller_note' => mb_substr(trim(__('ycship.items_note', ['n' => $items]) . ($note !== '' ? ' — ' . $note : '')), 0, 250),
        ];
    }

    /**
     * Create the parcel at YouCan Ship and the matching shipment here (status "pending" until picked up).
     *
     * @return int shipment id
     * @throws HttpException|\App\Services\Sales\WorkflowException
     */
    public static function createForOrder(int $orderId, string $city, string $note, ?int $userId): int
    {
        $db = Database::instance();
        $order = $db->fetch('SELECT * FROM orders WHERE id = ?', [$orderId]);
        if ($order === null) {
            throw new HttpException(__('orders.err_not_found'));
        }
        if (!in_array($order['status'], ShipmentService::SHIPPABLE, true)) {
            throw new \App\Services\Sales\WorkflowException(__('orders.err_not_shippable', ['status' => \App\Services\Sales\OrderStatus::label((string) $order['status'])]));
        }
        if ($db->value("SELECT id FROM shipments WHERE order_id = ? AND provider = ? AND status NOT IN ('failed', 'returned')", [$orderId, self::PROVIDER]) !== null) {
            throw new HttpException(__('ycship.err_exists'));
        }
        if ((string) setting('ycship_pickup_address_id', '') === '' || (string) setting('ycship_company_id', '') === '') {
            throw new HttpException(__('ycship.err_choices'));
        }
        $city = trim($city);
        if ($city === '' || trim((string) $order['customer_phone']) === '' || trim((string) ($order['shipping_address'] ?? '')) === '') {
            throw new HttpException(__('ycship.err_address'));
        }
        $body = self::packageBody($order, $city, $note);
        $res = self::call('POST', 'packages', $body);
        $data = is_array($res['json']) ? ($res['json']['data'] ?? null) : null;
        if (!in_array($res['status'], [200, 201], true) || !is_array($data) || (string) ($data['id'] ?? '') === '') {
            Logger::warning('YouCan Ship package refused', ['order' => $order['order_number'], 'status' => $res['status']]);
            throw new HttpException(self::error($res));
        }
        $ref = (string) $data['id'];
        $tracking = (string) ($data['tracking_number'] ?? $data['tracking_code'] ?? $data['code'] ?? $ref);
        $shipmentId = ShipmentService::create($orderId, [
            'courier' => self::COURIER,
            'tracking_number' => $tracking,
            'shipping_cost' => isset($data['delivery_price']) && is_numeric($data['delivery_price']) ? (string) $data['delivery_price'] : null,
            'cod_amount' => (string) $body['collect_money'],
            'notes' => (string) $body['seller_note'],
        ], $userId, false, false);
        $status = isset($data['delivery_status']) ? (int) $data['delivery_status'] : 1;
        $db->update('shipments', [
            'provider' => self::PROVIDER, 'provider_ref' => mb_substr($ref, 0, 100),
            'provider_status' => self::STATUS_KEYS[$status] ?? (string) $status, 'provider_synced_at' => date('Y-m-d H:i:s'),
        ], ['id' => $shipmentId]);
        ActivityLogger::log('shipment.youcan_ship', 'order', $orderId, (string) $order['order_number'] . ' → ' . $ref);
        return $shipmentId;
    }

    /**
     * Read the parcel's status at YouCan Ship and move the shipment (and the order) forward.
     *
     * @return string|null new status when it changed
     */
    public static function sync(int $shipmentId, ?int $userId = null): ?string
    {
        $db = Database::instance();
        $s = $db->fetch('SELECT * FROM shipments WHERE id = ? AND provider = ?', [$shipmentId, self::PROVIDER]);
        if ($s === null || (string) $s['provider_ref'] === '') {
            return null;
        }
        $res = self::call('GET', 'packages/' . rawurlencode((string) $s['provider_ref']));
        $data = is_array($res['json']) ? ($res['json']['data'] ?? null) : null;
        if ($res['status'] !== 200 || !is_array($data) || !isset($data['delivery_status'])) {
            throw new HttpException(self::error($res));
        }
        $code = (int) $data['delivery_status'];
        $db->update('shipments', ['provider_status' => self::STATUS_KEYS[$code] ?? (string) $code, 'provider_synced_at' => date('Y-m-d H:i:s')], ['id' => $shipmentId]);
        $new = self::STATUS_MAP[$code] ?? null;
        if ($new === null || $new === $s['status'] || in_array($s['status'], ['delivered', 'returned'], true)) {
            return null;
        }
        // never move backwards (e.g. a late "pending" after a manual "in transit")
        $order = array_flip(ShipmentService::STATUSES);
        if ($new === 'pending' || (!in_array($new, ['returned', 'failed'], true) && ($order[$new] ?? 0) <= ($order[$s['status']] ?? 0))) {
            return null;
        }
        ShipmentService::updateStatus($shipmentId, $new, $userId, true);
        return $new;
    }

    /** Cron: follow the open YouCan Ship parcels (checked at most every 30 minutes each). */
    public static function syncOpen(int $limit = 40): int
    {
        if (!self::enabled()) {
            return 0;
        }
        $ids = Database::instance()->fetchAll(
            "SELECT id FROM shipments WHERE provider = ? AND status NOT IN ('delivered', 'returned', 'failed')
             AND (provider_synced_at IS NULL OR provider_synced_at < NOW() - INTERVAL 30 MINUTE) ORDER BY provider_synced_at LIMIT " . max(1, $limit),
            [self::PROVIDER]
        );
        $changed = 0;
        foreach ($ids as $r) {
            try {
                $changed += self::sync((int) $r['id']) !== null ? 1 : 0;
            } catch (\Throwable $e) {
                Logger::warning('YouCan Ship sync failed', ['shipment' => $r['id'], 'error' => $e->getMessage()]);
                break; // service down or login refused: try again at the next run
            }
        }
        return $changed;
    }
}
