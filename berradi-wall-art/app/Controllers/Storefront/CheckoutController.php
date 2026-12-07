<?php

declare(strict_types=1);

namespace App\Controllers\Storefront;

use App\Core\Controller;
use App\Core\Database;
use App\Core\HttpException;
use App\Core\Response;
use App\Core\Session;
use App\Core\ValidationException;
use App\Services\Auth;
use App\Services\Payments\PaymentRegistry;
use App\Services\Sales\CartService;
use App\Services\Sales\CheckoutCalculator;
use App\Services\Sales\OrderService;
use App\Services\Sales\ShippingService;
use App\Services\SeoService;

final class CheckoutController extends Controller
{
    private function guard(): ?Response
    {
        $cart = CartService::current(false);
        if ($cart === null || CartService::count() === 0) {
            $this->flash('warning', __('cart.empty'));
            return $this->redirectRoute('cart.index');
        }
        $short = self::minimumShortfall(CartService::lines($cart));
        if ($short !== null) {
            $this->flash('warning', __('cart.min_order', ['min' => money((string) setting('min_order_amount', '0')), 'missing' => money($short)]));
            return $this->redirectRoute('cart.index');
        }
        if (Auth::customer() === null && !setting('guest_checkout_enabled', true)) {
            Session::put('url.intended_customer', '/checkout');
            $this->flash('info', __('checkout.login_required'));
            return $this->redirectRoute('customer.login');
        }
        return null;
    }

    /**
     * v3.2: amount still missing to reach the minimum order (Paramètres → Boutique & commande), or null.
     *
     * @param list<array<string,mixed>> $lines
     */
    public static function minimumShortfall(array $lines): ?string
    {
        $min = (string) setting('min_order_amount', '');
        if ($min === '' || \App\Helpers\Money::toCents($min) <= 0) {
            return null;
        }
        $sub = \App\Helpers\Money::add('0', ...array_map(fn ($l) => (string) $l['line_total'], array_values(array_filter($lines, fn ($l) => !empty($l['available'])))));
        $missing = \App\Helpers\Money::sub($min, $sub);
        return \App\Helpers\Money::toCents($missing) > 0 ? $missing : null;
    }

    public function show(): Response
    {
        if ($r = $this->guard()) {
            return $r;
        }
        $customer = Auth::customer();
        $addresses = $customer ? Database::instance()->fetchAll('SELECT * FROM customer_addresses WHERE customer_id = ? ORDER BY is_default DESC, id DESC', [(int) $customer['id']]) : [];
        $default = $addresses[0] ?? null;
        $cart = CartService::current(false);
        $lines = CartService::lines($cart);
        $city = (string) old('city', $default['city'] ?? Session::get('cart_city', ''));
        $totals = CheckoutCalculator::totals($cart, $lines, $city !== '' ? $city : null);
        $context = PaymentRegistry::context($lines, $totals['shipping'], $customer);
        $methods = PaymentRegistry::available((string) $totals['grand_total'], $context);
        // every method of other cities too (hidden), so a change of city only shows / hides them
        unset($context['zone_id']);
        $allMethods = PaymentRegistry::available((string) $totals['grand_total'], $context);
        $selected = self::pickMethod($methods, (string) old('payment_method', ''));
        if ($selected !== null) {
            $totals = CheckoutCalculator::totals($cart, $lines, $city !== '' ? $city : null, null, $selected);
        }
        \App\Services\Tracking\TrackingService::event('begin_checkout', ['value' => \App\Helpers\Money::toCents((string) $totals['grand_total']) / 100, 'items' => \App\Services\Tracking\TrackingService::cartItems($lines)]);
        return $this->view('storefront/checkout/index', [
            'lines' => $lines,
            'totals' => $totals,
            'methods' => $allMethods,
            'offered' => array_column($methods, 'code'),
            'selectedMethod' => $selected['code'] ?? '',
            'cities' => ShippingService::cities(),
            'customer' => $customer,
            'addresses' => $addresses,
            'prefill' => [
                'full_name' => $default['full_name'] ?? ($customer ? trim($customer['first_name'] . ' ' . $customer['last_name']) : ''),
                'phone' => $default['phone'] ?? ($customer['phone'] ?? ''),
                'email' => $customer['email'] ?? '',
                'city' => $city,
                'address' => trim(($default['address_line1'] ?? '') . ' ' . ($default['address_line2'] ?? '')),
                'postal_code' => $default['postal_code'] ?? '',
            ],
            'seo' => SeoService::page(__('checkout.title'), null, ['noindex' => true]),
        ]);
    }

    /**
     * v2.5 checkout totals for a city and a payment method (live update), with the methods offered there.
     */
    public function totals(): Response
    {
        $cart = CartService::current(false);
        if ($cart === null) {
            return $this->json(['ok' => false], 404);
        }
        $city = mb_substr($this->request->str('city'), 0, 100);
        if ($city !== '') {
            Session::put('cart_city', $city);
        }
        $lines = CartService::lines($cart);
        $t = CheckoutCalculator::totals($cart, $lines, $city !== '' ? $city : null);
        $methods = PaymentRegistry::available((string) $t['grand_total'], PaymentRegistry::context($lines, $t['shipping'], Auth::customer()));
        $selected = self::pickMethod($methods, mb_substr($this->request->str('payment_method'), 0, 40));
        if ($selected !== null) {
            $t = CheckoutCalculator::totals($cart, $lines, $city !== '' ? $city : null, null, $selected);
        }
        return $this->json([
            'ok' => true,
            'html' => \App\Core\View::make('storefront/partials/totals', ['totals' => $t]),
            'methods' => array_column($methods, 'code'),
            'selected' => $selected['code'] ?? '',
        ]);
    }

    /**
     * The method asked for when it is offered, else the default one of Paramètres de paiement, else the first.
     *
     * @param list<array<string,mixed>> $methods
     * @return array<string,mixed>|null
     */
    public static function pickMethod(array $methods, string $wanted): ?array
    {
        foreach ([$wanted, (string) setting('payment_default_method', '')] as $code) {
            foreach ($methods as $m) {
                if ($code !== '' && $m['code'] === $code) {
                    return $m;
                }
            }
        }
        return $methods[0] ?? null;
    }

    public function place(): Response
    {
        if ($r = $this->guard()) {
            return $r;
        }
        $guest = Auth::customer() === null;
        $rules = [
            'full_name' => 'required|min:3|max:150',
            'phone' => 'required|phone',
            'email' => ($guest && ($this->request->bool('create_account') || (bool) setting('checkout_require_email', false)) ? 'required' : 'nullable') . '|email',
            'country' => 'required|in:MA',
            'city' => 'required|min:2|max:100',
            'address' => 'required|min:5|max:255',
            'postal_code' => 'nullable|max:20|regex:/^[0-9A-Za-z -]+$/',
            'delivery_instructions' => 'nullable|max:500',
            'customer_notes' => 'nullable|max:1000',  // ignored below when notes are switched off
            'payment_method' => 'required|alpha_dash|max:40',
            'accept_terms' => 'required|in:1,on',
            // v2.2 gift options
            'gift_message' => 'nullable|max:400',
            'recipient_name' => 'nullable|max:150',
            'recipient_phone' => 'nullable|phone',
            'requested_delivery_date' => 'nullable|date',
        ];
        if ($guest && $this->request->bool('create_account')) {
            $rules['password'] = 'required|password|confirmed|max:128';
        }
        // remember contact details on the cart for abandoned-cart follow-up even if validation fails
        $cart = CartService::current(false);
        if ($cart !== null) {
            $email = $this->request->str('email');
            Database::instance()->update('carts', [
                'email' => filter_var($email, FILTER_VALIDATE_EMAIL) ? mb_strtolower($email) : $cart['email'],
                'phone' => mb_substr($this->request->str('phone'), 0, 30) ?: $cart['phone'],
            ], ['id' => (int) $cart['id']]);
        }
        $data = $this->validate($rules, [
            'full_name' => __('checkout.full_name'), 'city' => __('checkout.city'), 'address' => __('checkout.address'),
            'payment_method' => __('checkout.payment'), 'accept_terms' => __('checkout.terms_short'),
        ]);
        if (!$guest) {
            $data['email'] = Auth::customer()['email']; // never taken from the form for logged-in customers
        }
        $isGift = $this->request->bool('is_gift');
        if (!$isGift || !$this->request->bool('gift_wrap')) {
            $cartNow = \App\Services\Sales\CartService::current(false);
            if ($cartNow !== null && !empty($cartNow['gift_wrap'])) {
                \App\Core\Database::instance()->update('carts', ['gift_wrap' => 0], ['id' => (int) $cartNow['id']]);
            }
        } elseif ((bool) setting('gift_wrap_enabled', false)) {
            $cartNow = \App\Services\Sales\CartService::current(false);
            if ($cartNow !== null && empty($cartNow['gift_wrap'])) {
                \App\Core\Database::instance()->update('carts', ['gift_wrap' => 1], ['id' => (int) $cartNow['id']]); // works without JavaScript too
            }
        }
        $wanted = null;
        if (!empty($data['requested_delivery_date']) && (bool) setting('gift_delivery_date_enabled', false)) {
            $wanted = date('Y-m-d', (int) strtotime((string) $data['requested_delivery_date']));
            $earliest = date('Y-m-d', strtotime('+' . ((int) setting('production_days', 3) + (int) setting('shipping_min_days', 2)) . ' days'));
            if ($wanted < $earliest || $wanted > date('Y-m-d', strtotime('+120 days'))) {
                throw new ValidationException(['requested_delivery_date' => __('gift.err_date', ['date' => format_date($earliest)])], $this->request->all());
            }
        }
        // v3.3 numbers blocked after fake / refused orders: no cash on delivery (or no order at all, per settings)
        if (\App\Services\Sales\OrderRisk::isBlocked((string) $data['phone'])) {
            $mode = (string) setting('risk_block_mode', 'cod');
            if ($mode === 'all') {
                throw new ValidationException(['phone' => __('confirm.checkout_blocked_all')], $this->request->all());
            }
            if ((string) $data['payment_method'] === 'cod') {
                throw new ValidationException(['payment_method' => __('confirm.checkout_blocked_cod')], $this->request->all());
            }
        }
        try {
            $result = OrderService::place([
                'full_name' => (string) $data['full_name'],
                'phone' => (string) $data['phone'],
                'email' => $data['email'] ?? null,
                'country' => 'MA',
                'city' => (string) $data['city'],
                'address' => (string) $data['address'],
                'postal_code' => $data['postal_code'] ?? null,
                'delivery_instructions' => $data['delivery_instructions'] ?? null,
                'customer_notes' => (bool) setting('checkout_notes_enabled', true) ? ($data['customer_notes'] ?? null) : null,
                'payment_method' => (string) $data['payment_method'],
                'create_account' => $guest && $this->request->bool('create_account'),
                'password' => $data['password'] ?? null,
                'save_address' => $this->request->bool('save_address') || ($guest && $this->request->bool('create_account')),
                'is_gift' => $isGift,
                'gift_message' => $isGift && (bool) setting('gift_message_enabled', false) ? ($data['gift_message'] ?? null) : null,
                'gift_hide_prices' => $isGift && $this->request->bool('gift_hide_prices'),
                'recipient_name' => $isGift ? ($data['recipient_name'] ?? null) : null,
                'recipient_phone' => $isGift ? ($data['recipient_phone'] ?? null) : null,
                'requested_delivery_date' => $wanted,
            ], $this->request->ip());
        } catch (ValidationException $e) {
            throw new ValidationException($e->errors, $this->request->all());
        }
        $order = $result['order'];
        // Meta Conversions API (server side, only with marketing consent); same event id as the browser pixel
        \App\Services\Tracking\TrackingService::queuePurchase($order, \App\Services\Tracking\TrackingService::orderItems(OrderService::items((int) $order['id'])), $this->request);
        // this browser may view the confirmation page without the token in the URL
        $recent = (array) Session::get('recent_orders', []);
        $recent[$order['order_number']] = $result['token'];
        Session::put('recent_orders', array_slice($recent, -5, null, true));
        // card payment: straight to the bank's secure page (the order exists already, unpaid until the bank confirms)
        $method = PaymentRegistry::describe((int) $order['payment_method_id']);
        if ($method !== null && (int) $method['is_online'] === 1) {
            return $this->redirectRoute('payment.pay', ['number' => $order['order_number'], 'token' => $result['token']]);
        }
        return $this->redirectRoute('checkout.confirmation', ['number' => $order['order_number']]);
    }

    public function confirmation(string $number): Response
    {
        $token = ((array) Session::get('recent_orders', []))[$number] ?? null;
        $order = $token ? OrderService::findForTracking($number, null, (string) $token) : null;
        if ($order === null) {
            throw new HttpException(404);
        }
        $method = PaymentRegistry::describe((int) $order['payment_method_id']);
        $items = OrderService::items((int) $order['id']);
        self::trackPurchase($order, $items);
        return $this->view('storefront/checkout/confirmation', [
            'order' => $order,
            'payUrl' => self::payUrl($order, $method, (string) $token),
            'items' => $items,
            'method' => $method,
            'trackUrl' => route('order.track.token', ['number' => $order['order_number'], 'token' => (string) $token]),
            'seo' => SeoService::page(__('checkout.thanks_title'), null, ['noindex' => true]),
        ]);
    }

    /**
     * "Pay by card" link while an online-payment order still has a balance and its gateway works.
     *
     * @param array<string,mixed>      $order
     * @param array<string,mixed>|null $method
     */
    public static function payUrl(array $order, ?array $method, string $token): ?string
    {
        if ($method === null || (int) $method['is_online'] !== 1 || $method['provider'] === null
            || \App\Helpers\Money::toCents((string) $order['balance_due']) <= 0
            || in_array((string) $order['status'], ['cancelled', 'returned'], true)
            || PaymentRegistry::gateway((string) $method['provider']) === null) {
            return null;
        }
        return route('payment.pay', ['number' => $order['order_number'], 'token' => $token]);
    }

    /**
     * "purchase" analytics event, once per order and browser (reloading the page does not count twice).
     *
     * @param array<string,mixed>       $order
     * @param list<array<string,mixed>> $items order_items rows
     */
    public static function trackPurchase(array $order, array $items): void
    {
        $tracked = (array) Session::get('tracked_orders', []);
        if (in_array($order['order_number'], $tracked, true)) {
            return;
        }
        \App\Services\Tracking\TrackingService::event('purchase', [
            'order_id' => (string) $order['order_number'],
            'value' => \App\Helpers\Money::toCents((string) $order['grand_total']) / 100,
            'shipping' => \App\Helpers\Money::toCents((string) $order['shipping_total']) / 100,
            'items' => \App\Services\Tracking\TrackingService::orderItems($items),
        ], 'order-' . $order['order_number']);
        $tracked[] = (string) $order['order_number'];
        Session::put('tracked_orders', array_slice($tracked, -20));
    }
}
