<?php

declare(strict_types=1);

namespace App\Controllers\Storefront;

use App\Core\Controller;
use App\Core\Database;
use App\Core\Response;
use App\Services\Auth;
use App\Services\Marketing\GiftCards;
use App\Services\Marketing\Loyalty;
use App\Services\RateLimiter;
use App\Services\Sales\CartService;
use App\Services\SeoService;

/** Customer side of v2.0 marketing: loyalty & referral page, birthday, gift card balance, cart recovery link. */
final class LoyaltyController extends Controller
{
    public function account(): Response
    {
        $c = (array) Auth::customer();
        $db = Database::instance();
        $id = (int) $c['id'];
        $balance = Loyalty::balance($id);
        return $this->view('customer/account/loyalty', [
            'customer' => $db->fetch('SELECT * FROM customers WHERE id = ?', [$id]),
            'balance' => $balance,
            'ledger' => $db->fetchAll('SELECT l.points, l.kind, l.created_at, o.order_number FROM loyalty_ledger l LEFT JOIN orders o ON o.id = l.order_id WHERE l.customer_id = ? ORDER BY l.id DESC LIMIT 50', [$id]),
            'code' => Loyalty::referralEnabled() ? Loyalty::codeFor($id) : null,
            'referred' => (int) $db->value("SELECT COUNT(*) FROM referrals WHERE referrer_id = ? AND status = 'rewarded'", [$id]),
        ]);
    }

    public function birthday(): Response
    {
        $d = $this->validate(['birth_date' => 'nullable|date'], ['birth_date' => __('loyalty.birth_date')]);
        $date = !empty($d['birth_date']) ? date('Y-m-d', (int) strtotime((string) $d['birth_date'])) : null;
        if ($date !== null && ($date > date('Y-m-d') || $date < '1900-01-01')) {
            throw new \App\Core\ValidationException(['birth_date' => __('validation.date', ['attribute' => __('loyalty.birth_date')])], $this->request->all());
        }
        Database::instance()->update('customers', ['birth_date' => $date], ['id' => (int) Auth::customer()['id']]);
        $this->flash('success', __('loyalty.birthday_saved'));
        return $this->redirectRoute('customer.loyalty');
    }

    public function giftCard(): Response
    {
        return $this->view('storefront/gift_card', [
            'card' => null,
            'seo' => SeoService::page(__('giftcard.page_title'), __('giftcard.page_intro'), ['canonical' => '/gift-card']),
        ]);
    }

    public function giftCardCheck(): Response
    {
        $key = RateLimiter::key('giftcard', $this->request->ip());
        if (RateLimiter::tooManyAttempts($key, $this->request->ip(), 10, 15)) {
            throw new \App\Core\HttpException(429, __('common.too_many_requests'));
        }
        $code = mb_substr($this->request->str('code'), 0, 30);
        $r = GiftCards::check($code);
        if (!$r['ok']) {
            RateLimiter::hit($key, $this->request->ip());
            throw new \App\Core\ValidationException(['code' => (string) $r['error']], $this->request->all());
        }
        return $this->view('storefront/gift_card', [
            'card' => $r['card'],
            'seo' => SeoService::page(__('giftcard.page_title'), null, ['noindex' => true]),
        ]);
    }

    /** Link from the abandoned-cart e-mail. */
    public function recoverCart(string $id, string $token): Response
    {
        $db = Database::instance();
        $cart = $db->fetch("SELECT id, recovery_token FROM carts WHERE id = ? AND status IN ('active','abandoned')", [(int) $id]);
        if ($cart === null || $cart['recovery_token'] === null || !preg_match('/^[a-f0-9]{48}$/', $token) || !hash_equals((string) $cart['recovery_token'], hash('sha256', $token))) {
            $this->flash('warning', __('carts.recover_invalid'));
            return $this->redirectRoute('cart.index');
        }
        CartService::adopt((int) $cart['id']);
        $this->flash('success', __('carts.recovered_flash'));
        return $this->redirectRoute('cart.index');
    }
}
