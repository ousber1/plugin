<?php

declare(strict_types=1);

namespace App\Services\Payments;

use App\Core\Database;
use App\Helpers\Money;
use App\Services\Crypt;

/**
 * Payment methods offered at checkout.
 * Offline methods (cash on delivery, bank transfer, manual…) are available when active and within their
 * order-amount limits. Online methods are only offered when an implementation is registered AND configured —
 * so enabling a provider without working credentials can never show a fake card payment.
 */
final class PaymentRegistry
{
    /** @var array<string,class-string<PaymentGatewayInterface>> provider code => gateway class */
    private const GATEWAYS = [
        'cmi' => CmiGateway::class,
        'youcanpay' => YouCanPayGateway::class,
    ];

    /** Providers that exist as rows but have no integration (reason shown in the back office). */
    public const UNSUPPORTED = [
        'paypal' => 'payment_methods.paypal_unsupported',
    ];

    public static function hasIntegration(?string $provider): bool
    {
        return $provider !== null && isset(self::GATEWAYS[$provider]);
    }

    /** @return class-string<PaymentGatewayInterface>|null */
    public static function gatewayClass(?string $provider): ?string
    {
        return $provider !== null ? (self::GATEWAYS[$provider] ?? null) : null;
    }

    public static function gateway(string $provider): ?PaymentGatewayInterface
    {
        $class = self::GATEWAYS[$provider] ?? null;
        if ($class === null || !class_exists($class)) {
            return null;
        }
        $method = self::methodRow($provider);
        if ($method === null || !(int) $method['is_active']) {
            return null;
        }
        $gw = new $class();
        return $gw->isConfigured() ? $gw : null;
    }

    /** @return array<string,mixed>|null */
    public static function methodRow(string $provider): ?array
    {
        return Database::instance()->fetch('SELECT * FROM payment_methods WHERE provider = ? ORDER BY id LIMIT 1', [$provider]);
    }

    /** @return array<string,string> */
    public static function decryptConfig(?string $stored): array
    {
        if ($stored === null || $stored === '') {
            return [];
        }
        try {
            $data = json_decode(Crypt::decrypt($stored), true);
        } catch (\Throwable) {
            return []; // key changed or data damaged: the provider simply counts as not configured
        }
        return is_array($data) ? array_map('strval', array_filter($data, 'is_scalar')) : [];
    }

    /** @param array<string,string> $config */
    public static function encryptConfig(array $config): ?string
    {
        $config = array_filter($config, fn ($v) => $v !== '');
        return $config === [] ? null : Crypt::encrypt((string) json_encode($config));
    }

    /** True when the order total is inside the method's limits (null limit = no limit). @param array<string,mixed> $m */
    public static function withinLimits(array $m, ?string $total): bool
    {
        if ($total === null) {
            return true;
        }
        $t = Money::toCents($total);
        if (($m['min_order_amount'] ?? null) !== null && $m['min_order_amount'] !== '' && $t < Money::toCents((string) $m['min_order_amount'])) {
            return false;
        }
        if (($m['max_order_amount'] ?? null) !== null && $m['max_order_amount'] !== '' && $t > Money::toCents((string) $m['max_order_amount'])) {
            return false;
        }
        return true;
    }

    /**
     * @param string|null          $total   order total; methods outside their min/max are left out
     * @param array<string,mixed>  $context v2.5 rules, see context(): zone_id, business, has_custom (a missing key = not checked)
     * @return list<array<string,mixed>>
     */
    public static function available(?string $total = null, array $context = []): array
    {
        $rows = Database::instance()->fetchAll(
            'SELECT id, code, name, description, instructions, badge, is_online, provider, min_order_amount, max_order_amount,
                    fee_type, fee_value, fee_is_discount, logo, zone_ids, customer_scope, exclude_custom
             FROM payment_methods WHERE is_active = 1 AND code <> \'gift_card\' ORDER BY sort_order, id'
        );
        $rows = \App\Services\TranslationService::apply('payment_method', $rows, ['name', 'description', 'instructions', 'badge']);
        return array_values(array_filter($rows, fn ($m) => self::withinLimits($m, $total) && self::allowedFor($m, $context)
            && ((int) $m['is_online'] === 0 || ($m['provider'] !== null && self::gateway((string) $m['provider']) !== null))));
    }

    /**
     * v2.5 where and for whom a method is offered: shipping zones, retail / business customers, carts with personalised items.
     *
     * @param array<string,mixed> $m
     * @param array<string,mixed> $context
     */
    public static function allowedFor(array $m, array $context): bool
    {
        $zones = self::zoneIds($m['zone_ids'] ?? null);
        if ($zones !== [] && array_key_exists('zone_id', $context)) {
            // a city outside every zone (flat rate) only gets the methods offered everywhere
            if ($context['zone_id'] === null || !in_array((int) $context['zone_id'], $zones, true)) {
                return false;
            }
        }
        $scope = (string) ($m['customer_scope'] ?? 'all');
        if ($scope !== 'all' && array_key_exists('business', $context) && ($scope === 'business') !== (bool) $context['business']) {
            return false;
        }
        if ((int) ($m['exclude_custom'] ?? 0) === 1 && !empty($context['has_custom'])) {
            return false;
        }
        return true;
    }

    /** @return list<int> */
    public static function zoneIds(?string $csv): array
    {
        $ids = array_map('intval', explode(',', (string) $csv));
        return array_values(array_unique(array_filter($ids, fn ($i) => $i > 0)));
    }

    /**
     * Rules context of the current checkout.
     *
     * @param list<array<string,mixed>>  $lines    cart lines
     * @param array<string,mixed>|null   $shipping ShippingService::quote() (null = city not chosen yet: zones not checked)
     * @param array<string,mixed>|null   $customer
     * @return array<string,mixed>
     */
    public static function context(array $lines, ?array $shipping, ?array $customer): array
    {
        $custom = false;
        foreach ($lines as $l) {
            if (($l['kind'] ?? '') === 'design' || !empty($l['personalization'])) {
                $custom = true;
                break;
            }
        }
        $ctx = ['business' => self::isBusiness($customer), 'has_custom' => $custom];
        if ($shipping !== null) {
            $ctx['zone_id'] = isset($shipping['zone_id']) ? (int) $shipping['zone_id'] : null;
        }
        return $ctx;
    }

    /** @param array<string,mixed>|null $customer */
    public static function isBusiness(?array $customer): bool
    {
        if ($customer === null) {
            return false;
        }
        return Database::instance()->value('SELECT business_status FROM customers WHERE id = ?', [(int) $customer['id']]) === 'approved';
    }

    /**
     * v2.5 charge or discount of a method, in cents.
     * Discount: on the goods amount still to pay after the other discounts. Charge: on goods + gift wrap + shipping.
     *
     * @param array<string,mixed>|null $m
     * @return array{fee:int,discount:int}
     */
    public static function adjustment(?array $m, int $goodsCents, int $baseCents): array
    {
        $type = (string) ($m['fee_type'] ?? 'none');
        $value = Money::toCents((string) ($m['fee_value'] ?? '0'));
        if ($m === null || $type === 'none' || $value <= 0) {
            return ['fee' => 0, 'discount' => 0];
        }
        if ((int) ($m['fee_is_discount'] ?? 0) === 1) {
            $cents = $type === 'percent' ? (int) floor($goodsCents * min($value, 5000) / 10000) : $value;
            return ['fee' => 0, 'discount' => max(0, min($goodsCents, $cents))];
        }
        $cents = $type === 'percent' ? (int) round($baseCents * min($value, 2000) / 10000) : $value;
        return ['fee' => max(0, $cents), 'discount' => 0];
    }

    /** Short text of the charge / discount ("+15,00 DH", "−5 %"), '' when none. @param array<string,mixed> $m */
    public static function adjustmentLabel(array $m): string
    {
        $type = (string) ($m['fee_type'] ?? 'none');
        if ($type === 'none' || Money::toCents((string) ($m['fee_value'] ?? '0')) <= 0) {
            return '';
        }
        $amount = $type === 'percent' ? rtrim(rtrim(number_format((float) $m['fee_value'], 2, ',', ''), '0'), ',') . ' %' : money((string) $m['fee_value']);
        return (int) ($m['fee_is_discount'] ?? 0) === 1
            ? __('payment_methods.adj_discount', ['amount' => $amount])
            : __('payment_methods.adj_fee', ['amount' => $amount]);
    }

    /** @param array<string,mixed> $context @return array<string,mixed>|null */
    public static function find(string $code, ?string $total = null, array $context = []): ?array
    {
        foreach (self::available($total, $context) as $m) {
            if ($m['code'] === $code) {
                return $m;
            }
        }
        return null;
    }

    /** Translated row of any method (confirmation pages, e-mails). @return array<string,mixed>|null */
    public static function describe(int $id): ?array
    {
        $m = Database::instance()->fetch('SELECT id, code, name, description, instructions, is_online, provider FROM payment_methods WHERE id = ?', [$id]);
        return $m !== null ? \App\Services\TranslationService::applyOne('payment_method', $m, ['name', 'description', 'instructions']) : null;
    }
}
