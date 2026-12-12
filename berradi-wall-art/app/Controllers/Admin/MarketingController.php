<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Controller;
use App\Core\Database;
use App\Core\HttpException;
use App\Core\Response;
use App\Core\ValidationException;
use App\Helpers\Money;
use App\Services\ActivityLogger;
use App\Services\Auth;
use App\Services\Marketing\GiftCards;
use App\Services\Marketing\Loyalty;
use App\Services\Marketing\MarketingMailer;
use App\Services\Marketing\Promotions;
use App\Services\SettingsService;

/** v2.0 marketing back office: automatic promotions, gift cards, abandoned carts, loyalty & referral settings. */
final class MarketingController extends Controller
{
    // ------------------------------------------------------------------ promotions

    public function promotions(): Response
    {
        $db = Database::instance();
        return $this->view('admin/marketing/promotions', [
            'rows' => $db->fetchAll('SELECT * FROM promotions ORDER BY is_active DESC, id DESC'),
            'products' => $db->fetchAll('SELECT id, title FROM products WHERE deleted_at IS NULL ORDER BY title'),
            'categories' => $db->fetchAll('SELECT id, name FROM categories ORDER BY name'),
        ]);
    }

    public function promotionSave(?string $id = null): Response
    {
        $this->request->normalizeDecimals(['value', 'min_amount']);
        $d = $this->validate([
            'name' => 'required|max:150', 'promo_type' => 'required|in:' . implode(',', Promotions::TYPES),
            'value' => 'nullable|decimal:2|min:0', 'buy_qty' => 'nullable|integer|between:1,100', 'get_qty' => 'nullable|integer|between:1,100',
            'min_amount' => 'nullable|decimal:2|min:0', 'min_qty' => 'nullable|integer|between:1,1000',
            'scope' => 'required|in:' . implode(',', Promotions::SCOPES), 'scope_category' => 'nullable|integer', 'scope_product' => 'nullable|integer',
            'scope_family' => 'nullable|in:wall,gift,laser', 'badge_text' => 'nullable|max:60', 'starts_at' => 'nullable|date', 'ends_at' => 'nullable|date',
        ], ['name' => __('promo.name')]);
        $errors = [];
        $value = Money::normalize((string) (($d['value'] ?? '') ?: '0'));
        if ($d['promo_type'] === 'percent' && (Money::toCents($value) < 100 || Money::compare($value, '90') > 0)) {
            $errors['value'] = __('promo.err_value');
        } elseif ($d['promo_type'] === 'fixed' && Money::toCents($value) <= 0) {
            $errors['value'] = __('promo.err_value');
        }
        if ($d['promo_type'] === 'buy_x_get_y' && (empty($d['buy_qty']) || empty($d['get_qty']))) {
            $errors['buy_qty'] = __('promo.err_bxgy');
        }
        $db = Database::instance();
        $scopeId = match ($d['scope']) {
            'category' => !empty($d['scope_category']) && $db->value('SELECT id FROM categories WHERE id = ?', [(int) $d['scope_category']]) !== null ? (int) $d['scope_category'] : null,
            'product' => !empty($d['scope_product']) && $db->value('SELECT id FROM products WHERE id = ?', [(int) $d['scope_product']]) !== null ? (int) $d['scope_product'] : null,
            default => null,
        };
        if ((in_array($d['scope'], ['category', 'product'], true) && $scopeId === null) || ($d['scope'] === 'family' && empty($d['scope_family']))) {
            $errors['scope'] = __('promo.err_scope');
        }
        if (!empty($d['starts_at']) && !empty($d['ends_at']) && strtotime((string) $d['ends_at']) <= strtotime((string) $d['starts_at'])) {
            $errors['ends_at'] = __('promo.err_dates');
        }
        if ($errors !== []) {
            throw new ValidationException($errors, $this->request->all());
        }
        $dt = fn ($v) => $v !== null && $v !== '' ? date('Y-m-d H:i:s', (int) strtotime((string) $v)) : null;
        $row = [
            'name' => trim((string) $d['name']), 'promo_type' => $d['promo_type'],
            'value' => in_array($d['promo_type'], ['percent', 'fixed'], true) ? $value : '0.00',
            'buy_qty' => $d['promo_type'] === 'buy_x_get_y' ? (int) $d['buy_qty'] : null, 'get_qty' => $d['promo_type'] === 'buy_x_get_y' ? (int) $d['get_qty'] : null,
            'min_amount' => ($d['min_amount'] ?? '') !== '' ? $d['min_amount'] : null, 'min_qty' => !empty($d['min_qty']) ? (int) $d['min_qty'] : null,
            'scope' => $d['scope'], 'scope_id' => $scopeId, 'scope_family' => $d['scope'] === 'family' ? $d['scope_family'] : null,
            'badge_text' => trim((string) ($d['badge_text'] ?? '')) ?: null,
            'starts_at' => $dt($d['starts_at'] ?? null), 'ends_at' => $dt($d['ends_at'] ?? null), 'is_active' => $this->request->bool('is_active') ? 1 : 0,
        ];
        if ($id === null) {
            $id = (string) $db->insert('promotions', $row);
        } else {
            if ($db->value('SELECT id FROM promotions WHERE id = ?', [(int) $id]) === null) {
                throw new HttpException(404);
            }
            $db->update('promotions', $row, ['id' => (int) $id]);
        }
        Promotions::forget();
        ActivityLogger::log('promotion.saved', 'promotion', (int) $id, $row['name']);
        $this->flash('success', __('promo.saved'));
        return $this->redirect(route('admin.marketing.promotions') . '#promo-' . (int) $id);
    }

    public function promotionDelete(string $id): Response
    {
        Database::instance()->delete('promotions', ['id' => (int) $id]);
        ActivityLogger::log('promotion.deleted', 'promotion', (int) $id);
        $this->flash('success', __('promo.deleted'));
        return $this->redirectRoute('admin.marketing.promotions');
    }

    // ------------------------------------------------------------------ gift cards

    public function giftCards(): Response
    {
        $q = mb_substr($this->request->str('q'), 0, 100);
        $db = Database::instance();
        $where = $q !== '' ? 'WHERE g.code LIKE ? OR g.recipient_name LIKE ? OR g.recipient_email LIKE ?' : '';
        $params = $q !== '' ? array_fill(0, 3, '%' . $q . '%') : [];
        return $this->view('admin/marketing/gift_cards', [
            'rows' => $db->fetchAll("SELECT g.* FROM gift_cards g {$where} ORDER BY g.id DESC LIMIT 300", $params),
            'q' => $q,
            'totals' => $db->fetch('SELECT COUNT(*) AS n, COALESCE(SUM(initial_amount), 0) AS issued, COALESCE(SUM(CASE WHEN is_active = 1 THEN balance ELSE 0 END), 0) AS outstanding FROM gift_cards'),
        ]);
    }

    public function giftCardStore(): Response
    {
        $this->request->normalizeDecimals(['amount']);
        $d = $this->validate([
            'amount' => 'required|decimal:2|min:1', 'recipient_name' => 'nullable|max:150', 'recipient_email' => 'nullable|email|max:191',
            'sender_name' => 'nullable|max:150', 'message' => 'nullable|max:500', 'expires_at' => 'nullable|date',
        ], ['amount' => __('giftcard.amount')]);
        try {
            $id = GiftCards::issue((string) $d['amount'], [
                'recipient_name' => $d['recipient_name'] ?: null, 'recipient_email' => $d['recipient_email'] ? mb_strtolower((string) $d['recipient_email']) : null,
                'sender_name' => $d['sender_name'] ?: null, 'message' => $d['message'] ?: null,
                'expires_at' => !empty($d['expires_at']) ? date('Y-m-d', (int) strtotime((string) $d['expires_at'])) : null,
            ], (isset(Auth::user()['id']) ? (int) Auth::user()['id'] : null));
        } catch (\InvalidArgumentException $e) {
            throw new ValidationException(['amount' => $e->getMessage()], $this->request->all());
        }
        $card = (array) Database::instance()->fetch('SELECT * FROM gift_cards WHERE id = ?', [$id]);
        $msg = __('giftcard.created', ['code' => $card['code']]);
        if ($this->request->bool('send_email') && !empty($card['recipient_email']) && MarketingMailer::giftCard($card)) {
            $msg .= ' ' . __('giftcard.emailed');
        }
        $this->flash('success', $msg);
        return $this->redirectRoute('admin.marketing.gift_cards.show', ['id' => $id]);
    }

    public function giftCard(string $id): Response
    {
        $db = Database::instance();
        $card = $db->fetch('SELECT * FROM gift_cards WHERE id = ?', [(int) $id]);
        if ($card === null) {
            throw new HttpException(404);
        }
        return $this->view('admin/marketing/gift_card', [
            'card' => $card,
            'moves' => $db->fetchAll('SELECT t.*, o.order_number, u.name AS user_name FROM gift_card_transactions t LEFT JOIN orders o ON o.id = t.order_id LEFT JOIN users u ON u.id = t.created_by WHERE t.gift_card_id = ? ORDER BY t.id DESC', [(int) $id]),
        ]);
    }

    public function giftCardAction(string $id): Response
    {
        $db = Database::instance();
        $card = $db->fetch('SELECT * FROM gift_cards WHERE id = ?', [(int) $id]);
        if ($card === null) {
            throw new HttpException(404);
        }
        $action = $this->request->str('action');
        if ($action === 'toggle') {
            $db->update('gift_cards', ['is_active' => (int) $card['is_active'] === 1 ? 0 : 1], ['id' => (int) $id]);
            ActivityLogger::log('giftcard.toggled', 'gift_card', (int) $id);
            $this->flash('success', __('common.saved'));
        } elseif ($action === 'email') {
            $ok = MarketingMailer::giftCard($card);
            $this->flash($ok ? 'success' : 'danger', $ok ? __('giftcard.emailed') : __('giftcard.not_emailed'));
        } elseif ($action === 'adjust') {
            $this->request->merge(['amount' => str_replace([' ', ','], ['', '.'], $this->request->str('amount'))]);
            $d = $this->validate(['amount' => ['required', 'regex:/^-?\d{1,6}(\.\d{1,2})?$/'], 'note' => 'required|max:255'], ['amount' => __('giftcard.adjust_amount'), 'note' => __('giftcard.adjust_note')]);
            try {
                GiftCards::adjust((int) $id, (string) $d['amount'], (string) $d['note'], (isset(Auth::user()['id']) ? (int) Auth::user()['id'] : null));
            } catch (\InvalidArgumentException $e) {
                throw new ValidationException(['amount' => $e->getMessage()], $this->request->all());
            }
            $this->flash('success', __('giftcard.adjusted'));
        } else {
            throw new HttpException(400);
        }
        return $this->redirectRoute('admin.marketing.gift_cards.show', ['id' => (int) $id]);
    }

    // ------------------------------------------------------------------ abandoned carts

    public function carts(): Response
    {
        $db = Database::instance();
        $rows = $db->fetchAll(
            "SELECT c.*, cu.first_name, cu.last_name, (SELECT COUNT(*) FROM cart_items i WHERE i.cart_id = c.id) AS items
             FROM carts c LEFT JOIN customers cu ON cu.id = c.customer_id
             WHERE c.status IN ('active','abandoned') AND c.last_activity_at < NOW() - INTERVAL 1 HOUR AND c.last_activity_at > NOW() - INTERVAL 30 DAY
               AND (c.email IS NOT NULL OR c.phone IS NOT NULL) AND EXISTS (SELECT 1 FROM cart_items i WHERE i.cart_id = c.id)
             ORDER BY c.last_activity_at DESC LIMIT 200"
        );
        foreach ($rows as &$r) {
            $lines = \App\Services\Sales\CartService::lines($r);
            $r['lines'] = $lines;
            $r['total'] = Money::add('0', ...array_map(fn ($l) => (string) $l['line_total'], $lines));
        }
        unset($r);
        return $this->view('admin/marketing/carts', [
            'rows' => $rows,
            'recovered' => (int) $db->value("SELECT COUNT(*) FROM carts WHERE status = 'converted' AND abandoned_notified_at IS NOT NULL AND updated_at > NOW() - INTERVAL 30 DAY"),
        ]);
    }

    public function cartRemind(string $id): Response
    {
        $ok = MarketingMailer::cartReminder((int) $id);
        ActivityLogger::log('cart.reminded', 'cart', (int) $id);
        $this->flash($ok ? 'success' : 'danger', $ok ? __('carts.sent') : __('carts.not_sent'));
        return $this->redirectRoute('admin.marketing.carts');
    }

    // ------------------------------------------------------------------ loyalty & referral

    public function loyalty(): Response
    {
        $db = Database::instance();
        return $this->view('admin/marketing/loyalty', [
            'top' => $db->fetchAll('SELECT c.id, c.first_name, c.last_name, c.email, SUM(l.points) AS points FROM loyalty_ledger l JOIN customers c ON c.id = l.customer_id GROUP BY c.id HAVING points > 0 ORDER BY points DESC LIMIT 15'),
            'circulating' => (int) $db->value('SELECT COALESCE(SUM(points), 0) FROM loyalty_ledger'),
            'referrals' => (int) $db->value("SELECT COUNT(*) FROM referrals WHERE status = 'rewarded'"),
        ]);
    }

    public function loyaltySave(): Response
    {
        $this->request->normalizeDecimals(['loyalty_point_value', 'gift_wrap_price']);
        $d = $this->validate([
            'loyalty_dh_per_point' => 'required|integer|between:1,1000', 'loyalty_point_value' => 'required|decimal:2|min:0',
            'loyalty_min_redeem' => 'required|integer|between:1,100000', 'loyalty_max_percent' => 'required|integer|between:1,100',
            'referral_discount_percent' => 'required|integer|between:1,50', 'referral_reward_points' => 'required|integer|between:0,100000',
            'birthday_discount_percent' => 'required|integer|between:1,90', 'birthday_valid_days' => 'required|integer|between:1,365',
            'cart_reminder_hours' => 'required|integer|between:1,168',
            'gift_wrap_price' => 'nullable|decimal:2|min:0',
        ]);
        $d['gift_wrap_price'] = \App\Helpers\Money::normalize((string) (($d['gift_wrap_price'] ?? '') ?: '0'));
        foreach ($d as $k => $v) {
            SettingsService::set($k, (string) $v, $k === 'gift_wrap_price' ? 'gifts' : 'marketing', in_array($k, ['loyalty_point_value', 'gift_wrap_price'], true) ? 'string' : 'int');
        }
        foreach (['gift_wrap_enabled', 'gift_message_enabled', 'gift_delivery_date_enabled', 'gallery_wall_enabled'] as $k) {
            SettingsService::set($k, $this->request->bool($k) ? '1' : '0', 'gifts', 'bool');
        }
        foreach (['loyalty_enabled', 'referral_enabled', 'birthday_enabled', 'cart_reminder_auto'] as $k) {
            SettingsService::set($k, $this->request->bool($k) ? '1' : '0', 'marketing', 'bool');
        }
        ActivityLogger::log('loyalty.settings', null, null);
        $this->flash('success', __('loyalty.saved'));
        return $this->redirectRoute('admin.marketing.loyalty');
    }

    public function customerPoints(string $id): Response
    {
        if (Database::instance()->value('SELECT id FROM customers WHERE id = ?', [(int) $id]) === null) {
            throw new HttpException(404);
        }
        $d = $this->validate(['points' => ['required', 'regex:/^-?\d{1,6}$/'], 'note' => 'required|max:255'], ['points' => __('loyalty.adjust_points'), 'note' => __('loyalty.adjust_note')]);
        try {
            Loyalty::adjust((int) $id, (int) $d['points'], (string) $d['note'], (isset(Auth::user()['id']) ? (int) Auth::user()['id'] : null));
        } catch (\InvalidArgumentException $e) {
            throw new ValidationException(['points' => $e->getMessage()], $this->request->all());
        }
        $this->flash('success', __('loyalty.adjusted'));
        return $this->redirect(route('admin.customers.show', ['id' => (int) $id]) . '#loyalty');
    }
}
