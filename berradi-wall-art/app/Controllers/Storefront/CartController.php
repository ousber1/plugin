<?php

declare(strict_types=1);

namespace App\Controllers\Storefront;

use App\Core\Controller;
use App\Core\Response;
use App\Services\Sales\CartService;
use App\Services\Sales\CheckoutCalculator;
use App\Services\Sales\ShippingService;
use App\Services\SeoService;

final class CartController extends Controller
{
    public function index(): Response
    {
        $cart = CartService::current(false);
        $lines = $cart ? CartService::lines($cart) : [];
        $city = (string) ($this->request->query('city') ?? \App\Core\Session::get('cart_city', ''));
        $totals = $cart ? CheckoutCalculator::totals($cart, $lines, $city !== '' ? $city : null) : null;
        if ($totals !== null && $totals['coupon_error'] !== null) {
            CartService::removeCoupon();
            $this->flash('warning', $totals['coupon_error']);
            $totals = CheckoutCalculator::totals(CartService::current(false), $lines, $city !== '' ? $city : null);
        }
        return $this->view('storefront/cart/index', [
            'cart' => $cart,
            'lines' => $lines,
            'totals' => $totals,
            'city' => $city,
            'cities' => ShippingService::cities(),
            'upsell' => \App\Services\Marketing\Bundles::cartSuggestions(array_values(array_filter($lines, fn ($l) => $l['available']))),
            'seo' => SeoService::page(__('cart.title'), null, ['noindex' => true]),
        ]);
    }

    private function done(array $result, string $successMessage): Response
    {
        if ($this->request->isAjax()) {
            return $this->json($result + ['count' => CartService::count(), 'message' => $result['ok'] ? $successMessage : ($result['error'] ?? '')], $result['ok'] ? 200 : 422);
        }
        $this->flash($result['ok'] ? 'success' : 'danger', $result['ok'] ? $successMessage : (string) ($result['error'] ?? ''));
        return $result['ok'] ? $this->redirectRoute('cart.index') : $this->back();
    }

    public function add(): Response
    {
        $qty = max(1, $this->request->int('quantity', 1));
        $design = $this->request->str('design');
        $productId = $this->request->int('product_id');
        $variantId = $this->request->int('variant_id');
        // personalisation of gifts / laser products (invalid or missing fields: back to the product with the errors)
        $perso = $this->request->input('perso', []);
        try {
            $result = $design !== '' ? CartService::addDesign($design, $qty) : CartService::addProduct($productId, $variantId > 0 ? $variantId : null, $qty, is_array($perso) ? $perso : []);
        } catch (\App\Core\ValidationException $e) {
            throw new \App\Core\ValidationException($e->errors, $this->request->all());
        }
        if ($result['ok']) {
            // analytics: the line just added (fired on the next page)
            $cart = CartService::current(false);
            foreach ($cart !== null ? CartService::lines($cart) : [] as $l) {
                if (($design !== '' && $l['kind'] === 'design' && ($l['design_uuid'] ?? '') === $design)
                    || ($design === '' && $l['kind'] === 'product' && $l['product_id'] === $productId && ($variantId <= 0 || $l['variant_id'] === $variantId))) {
                    $item = \App\Services\Tracking\TrackingService::cartItems([$l])[0] ?? null;
                    if ($item !== null) {
                        $item['quantity'] = $qty;
                        \App\Services\Tracking\TrackingService::queue('add_to_cart', ['items' => [$item]]);
                    }
                    break;
                }
            }
        }
        // "Buy now": straight to checkout with this product in the cart
        if ($result['ok'] && $this->request->bool('buy_now') && !$this->request->isAjax() && app()->router()->has('checkout.index')) {
            return $this->redirectRoute('checkout.index');
        }
        return $this->done($result, __('cart.added'));
    }

    /**
     * v2.3 several products in one click: a pack, the "bought together" selection or a cart add-on.
     * items[] = "productId:variantId" (variant optional); pack = id adds every product of the pack.
     */
    public function addMany(): Response
    {
        $items = [];
        $packId = $this->request->int('pack');
        if ($packId > 0) {
            foreach (\App\Services\Marketing\Bundles::active() as $b) {
                if ((int) $b['id'] === $packId) {
                    foreach ($b['items'] as $it) {
                        $items[] = ['product_id' => (int) $it['product_id'], 'variant_id' => $it['product_variant_id'] !== null ? (int) $it['product_variant_id'] : null, 'quantity' => (int) $it['quantity']];
                    }
                }
            }
        } else {
            $raw = $this->request->input('items', []);
            foreach (is_array($raw) ? array_slice($raw, 0, \App\Services\Marketing\Bundles::MAX_ITEMS) : [] as $v) {
                if (is_string($v) && preg_match('/^(\d{1,10})(?::(\d{1,10}))?$/', $v, $m)) {
                    $items[] = ['product_id' => (int) $m[1], 'variant_id' => isset($m[2]) ? (int) $m[2] : null, 'quantity' => 1];
                }
            }
        }
        if ($items === []) {
            return $this->done(['ok' => false, 'error' => __('packs.err_none')], '');
        }
        $r = \App\Services\Marketing\Bundles::addMany($items);
        if ($r['added'] > 0 && $r['errors'] !== []) {
            $this->flash('warning', implode(' ', array_unique($r['errors'])));
        }
        return $this->done($r['added'] > 0 ? ['ok' => true] : ['ok' => false, 'error' => implode(' ', array_unique($r['errors'])) ?: __('cart.unavailable')], __('packs.added', ['n' => $r['added']]));
    }

    public function update(string $id): Response
    {
        return $this->done(CartService::updateQuantity((int) $id, $this->request->int('quantity', 1)), __('cart.updated'));
    }

    public function remove(string $id): Response
    {
        return $this->done(CartService::remove((int) $id), __('cart.removed'));
    }

    public function coupon(): Response
    {
        $remove = $this->request->str('remove');
        if ($remove !== '') {
            CartService::removeCode(in_array($remove, ['gift', 'referral'], true) ? $remove : 'coupon');
            return $this->done(['ok' => true], __('cart.coupon_removed'));
        }
        $r = CartService::applyCoupon($this->request->str('code'));
        return $this->done($r, (string) ($r['message'] ?? __('cart.coupon_applied')));
    }

    /** Spend (or not) the customer's loyalty points on this cart. */
    public function points(): Response
    {
        CartService::usePoints($this->request->bool('use'));
        return $this->done(['ok' => true], __($this->request->bool('use') ? 'loyalty.points_on' : 'loyalty.points_off'));
    }

    /** Referral link /r/CODE: remembered for this visit, applied to the cart. */
    public function referral(string $code): Response
    {
        $code = strtoupper($code);
        if (\App\Services\Marketing\Loyalty::referralEnabled() && \App\Services\Marketing\Loyalty::referrerOf($code) !== null) {
            \App\Core\Session::put('referral_code', $code);
            if (CartService::current(false) !== null) {
                CartService::applyReferral($code);
            }
            $this->flash('success', __('loyalty.referral_welcome', ['pct' => (int) setting('referral_discount_percent', 10)]));
        }
        return $this->redirect(route('home'));
    }

    /** Shipping estimate for a city (cart page selector, checkout live update). */
    public function shipping(): Response
    {
        $city = mb_substr($this->request->str('city'), 0, 100);
        \App\Core\Session::put('cart_city', $city);
        $cart = CartService::current(false);
        if ($cart === null) {
            return $this->json(['ok' => false], 404);
        }
        $t = CheckoutCalculator::totals($cart, CartService::lines($cart), $city);
        return $this->json([
            'ok' => true,
            'shipping' => $t['shipping'] ? ($t['shipping']['free'] ? __('cart.free') : money($t['shipping_total'])) : '—',
            'estimate' => $t['shipping'] ? __('cart.delivery_between', ['min' => format_date($t['shipping']['date_min']), 'max' => format_date($t['shipping']['date_max'])]) : '',
            'tax' => money($t['tax_total']),
            'total' => money($t['grand_total']),
            'to_pay' => money($t['to_pay']),
            'free_hint' => $t['shipping'] && !$t['shipping']['free'] && $t['shipping']['threshold'] !== null
                ? __('cart.free_from', ['amount' => money($t['shipping']['threshold'])]) : '',
        ]);
    }

    /** Gift wrap on / off (checkout); returns the updated totals. */
    public function giftWrap(): Response
    {
        $cart = CartService::current(false);
        if ($cart === null) {
            return $this->json(['ok' => false], 404);
        }
        \App\Core\Database::instance()->update('carts', ['gift_wrap' => $this->request->bool('on') && (bool) setting('gift_wrap_enabled', false) ? 1 : 0], ['id' => (int) $cart['id']]);
        $cart = CartService::current(false);
        $city = mb_substr($this->request->str('city'), 0, 100);
        $t = CheckoutCalculator::totals($cart, CartService::lines($cart), $city !== '' ? $city : null);
        if ($this->request->isAjax()) {
            return $this->json(['ok' => true, 'html' => \App\Core\View::make('storefront/partials/totals', ['totals' => $t])]);
        }
        return $this->back();
    }
}
