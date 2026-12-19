<?php
declare(strict_types=1);

namespace App\Controllers;

use App\{Auth, Audit, Crypt, DB, Gifts, Mailer, Notify, Portal, RateLimit, Seo, View};

/** Customer dashboard. Every query is scoped to the signed-in user. */
final class Account
{
    private static function ctx(string $active): array
    {
        $u = Auth::requireLogin();
        Seo::noindex('My Account');
        DB::q("UPDATE subscriptions SET status = 'expired', updated_at = ? WHERE user_id = ? AND status = 'active' AND expires_at < ?", [now(), $u['id'], now()]);
        return [
            'user'   => $u,
            'active' => $active,
            'notes'  => DB::all('SELECT * FROM notifications WHERE user_id = ? ORDER BY id DESC LIMIT 8', [$u['id']]),
            'unread' => (int) DB::val('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND read_at IS NULL', [$u['id']]),
        ];
    }

    public static function dashboard(): void
    {
        $c    = self::ctx('dashboard');
        $uid  = $c['user']['id'];
        $subs = DB::all('SELECT * FROM subscriptions WHERE user_id = ? AND status <> "cancelled" ORDER BY (status = "active") DESC, expires_at DESC', [$uid]);
        View::render('account/dashboard', $c + [
            'subs'     => $subs,
            'orders'   => DB::all('SELECT * FROM orders WHERE user_id = ? ORDER BY id DESC LIMIT 4', [$uid]),
            'orderCnt' => (int) DB::val('SELECT COUNT(*) FROM orders WHERE user_id = ?', [$uid]),
            'refCnt'   => (int) DB::val('SELECT COUNT(*) FROM users WHERE referred_by = ?', [$uid]),
            'tickets'  => DB::all('SELECT * FROM messages WHERE user_id = ? ORDER BY COALESCE(updated_at, created_at) DESC LIMIT 4', [$uid]),
            'pendingOrder' => DB::one("SELECT * FROM orders WHERE user_id = ? AND purpose <> 'gift' AND status IN ('pending','awaiting_review','partially_paid') AND created_at > ? ORDER BY id DESC", [$uid, gmdate('Y-m-d H:i:s', time() - 3 * 86400)]),
        ], 'account');
    }

    public static function subscriptions(): void
    {
        $c = self::ctx('subscriptions');
        View::render('account/subscriptions', $c + [
            'subs'    => DB::all('SELECT * FROM subscriptions WHERE user_id = ? AND status <> "cancelled" ORDER BY id', [$c['user']['id']]),
            'pending' => DB::all("SELECT * FROM orders WHERE user_id = ? AND purpose = 'new' AND gateway <> 'gift' AND status IN ('pending','awaiting_review','partially_paid') AND created_at > ? ORDER BY id DESC", [$c['user']['id'], gmdate('Y-m-d H:i:s', time() - 3 * 86400)]),
        ], 'account');
    }

    /** Owner-only credential reveal (JSON, no-store, rate limited, audited). */
    public static function reveal(string $id): void
    {
        $u = Auth::requireLogin();
        header('Content-Type: application/json');
        header('Cache-Control: no-store, private');
        if (!RateLimit::hit('reveal', 20, 600, 'u' . $u['id'])) {
            http_response_code(429);
            echo json_encode(['error' => 'Too many requests. Please wait a few minutes.']);
            return;
        }
        $s = DB::one('SELECT * FROM subscriptions WHERE id = ? AND user_id = ?', [(int) $id, $u['id']]);
        if (!$s || !in_array($s['status'], ['active', 'expired'], true)) {
            http_response_code(404);
            echo json_encode(['error' => 'Not available.']);
            return;
        }
        Audit::log('credentials_revealed', 'sub#' . $s['id']);
        $c = json_decode(Crypt::decrypt((string) $s['credentials']), true) ?: [];
        echo json_encode(['server' => $c['server'] ?? '', 'username' => $c['username'] ?? '', 'password' => $c['password'] ?? '', 'm3u' => $c['m3u'] ?? '']);
    }

    public static function rename(string $id): void
    {
        $u = Auth::requireLogin();
        $n = mb_substr(post('nickname'), 0, 80);
        if ($n !== '') {
            DB::update('subscriptions', ['nickname' => $n], 'id = ? AND user_id = ?', [(int) $id, $u['id']]);
        }
        redirect('account/subscriptions');
    }

    public static function orders(): void
    {
        $c      = self::ctx('orders');
        $uid    = $c['user']['id'];
        $filter = query('status');
        $map    = ['paid' => "status = 'paid'", 'pending' => "status IN ('pending','awaiting_review','partially_paid')", 'closed' => "status IN ('cancelled','expired','refunded')"];
        $where  = 'user_id = ?' . (isset($map[$filter]) ? ' AND ' . $map[$filter] : '');
        if (query('hide_expired') === '1') {
            $where .= " AND status <> 'expired'";
        }
        $total = (int) DB::val("SELECT COUNT(*) FROM orders WHERE $where", [$uid]);
        $per   = 15;
        $page  = max(1, min((int) query('page', '1'), max(1, (int) ceil($total / $per))));
        View::render('account/orders', $c + [
            'orders' => DB::all("SELECT o.*, j.state job_state FROM orders o LEFT JOIN jobs j ON j.order_id = o.id WHERE o.$where ORDER BY o.id DESC LIMIT $per OFFSET " . (($page - 1) * $per), [$uid]),
            'total' => $total, 'page' => $page, 'pages' => max(1, (int) ceil($total / $per)), 'filter' => $filter,
            'counts' => DB::one("SELECT COUNT(*) a, SUM(status = 'paid') p, SUM(status IN ('pending','awaiting_review','partially_paid')) w, SUM(status IN ('cancelled','expired','refunded')) c FROM orders WHERE user_id = ?", [$uid]),
        ], 'account');
    }

    public static function plans(): void
    {
        $c = self::ctx('pricing');
        View::render('account/plans', $c + [
            'plans'     => Pages::plans(),
            'renewable' => DB::all("SELECT * FROM subscriptions WHERE user_id = ? AND status IN ('active','expired') AND provider_id IS NOT NULL ORDER BY expires_at", [$c['user']['id']]),
            'canRefer'  => !$c['user']['referred_by'] && !DB::val("SELECT id FROM orders WHERE user_id = ? AND status = 'paid' AND gateway <> 'gift'", [$c['user']['id']]),
        ], 'account');
    }

    public static function devices(): void
    {
        View::render('account/devices', self::ctx('devices'), 'account');
    }

    public static function referrals(): void
    {
        $c   = self::ctx('referrals');
        $uid = $c['user']['id'];
        View::render('account/referrals', $c + [
            'invited'   => (int) DB::val('SELECT COUNT(*) FROM users WHERE referred_by = ?', [$uid]),
            'converted' => (int) DB::val('SELECT COUNT(*) FROM users WHERE referred_by = ? AND ref_rewarded = 1', [$uid]),
            'history'   => DB::all('SELECT name, created_at, ref_rewarded FROM users WHERE referred_by = ? ORDER BY id DESC LIMIT 50', [$uid]),
            'gifts'     => DB::all('SELECT g.*, o.number FROM gift_codes g JOIN orders o ON o.id = g.order_id WHERE g.buyer_id = ? ORDER BY g.id DESC LIMIT 50', [$uid]),
            'giftOrders'=> DB::all("SELECT * FROM orders WHERE user_id = ? AND purpose = 'gift' AND status IN ('pending','awaiting_review','partially_paid') ORDER BY id DESC LIMIT 5", [$uid]),
            'renewable' => DB::all("SELECT * FROM subscriptions WHERE user_id = ? AND status IN ('active','expired') AND provider_id IS NOT NULL ORDER BY expires_at", [$uid]),
            'plans'     => Pages::plans(),
        ], 'account');
    }

    /** Redeem a gift code for a new account or to renew one of the user's accounts. */
    public static function redeem(): void
    {
        $u = Auth::requireLogin();
        if (!RateLimit::hit('gift_redeem', 10, 900, 'u' . $u['id'])) {
            flash('error', 'Too many attempts. Please wait a few minutes.');
            redirect('account/referrals#redeem');
        }
        $r = Gifts::redeem(post('code'), $u, post('target', 'new'));
        if (is_string($r)) {
            flash('error', $r);
            redirect('account/referrals#redeem');
        }
        flash('success', 'Gift redeemed! Your account is being activated.');
        redirect('order/' . $r['number']);
    }

    /** "Were you referred by someone?" — only before the first paid order, never yourself. */
    public static function applyReferral(): void
    {
        $u    = Auth::requireLogin();
        $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', post('ref')));
        $back = 'account/plans';
        if (!RateLimit::hit('ref_apply', 10, 900, 'u' . $u['id'])) {
            flash('error', 'Too many attempts. Please wait a few minutes.');
            redirect($back);
        }
        if ($u['referred_by'] || DB::val("SELECT id FROM orders WHERE user_id = ? AND status = 'paid' AND gateway <> 'gift'", [$u['id']])) {
            flash('error', 'A referral code can only be added before your first purchase.');
            redirect($back);
        }
        $ref = $code !== '' ? DB::one('SELECT id FROM users WHERE ref_code = ?', [$code]) : null;
        if (!$ref || (int) $ref['id'] === (int) $u['id']) {
            flash('error', 'That referral code is not valid.');
            redirect($back);
        }
        DB::update('users', ['referred_by' => $ref['id']], 'id = ? AND referred_by IS NULL', [$u['id']]);
        Audit::log('referral_code_added', 'user#' . $u['id'], ['referrer' => $ref['id']], (int) $u['id']);
        flash('success', 'Referral code added. Your friend gets their reward after your first purchase.');
        redirect($back);
    }

    public static function categories(): array
    {
        $c = array_values(array_filter(array_map('trim', preg_split('/\r?\n/', (string) setting('ticket_categories', "Activation\nBilling & payments\nSetup help\nPlayback issue\nOther")))));
        return $c ?: ['Other'];
    }

    public static function support(): void
    {
        $c   = self::ctx('support');
        $uid = $c['user']['id'];
        View::render('account/support', $c + [
            'tickets'    => DB::all('SELECT m.*, (SELECT COUNT(*) FROM message_replies r WHERE r.message_id = m.id AND r.is_staff < 2) replies FROM messages m WHERE m.user_id = ? ORDER BY COALESCE(m.updated_at, m.created_at) DESC LIMIT 50', [$uid]),
            'categories' => self::categories(),
            'subs'       => DB::all('SELECT id, nickname FROM subscriptions WHERE user_id = ? AND status <> "cancelled" ORDER BY id', [$uid]),
            'orderNums'  => DB::all('SELECT number FROM orders WHERE user_id = ? ORDER BY id DESC LIMIT 20', [$uid]),
            'open'       => query('new') === '1',
        ], 'account');
    }

    public static function supportSend(): void
    {
        $u = Auth::requireLogin();
        if (!RateLimit::hit('support', 10, 3600, 'u' . $u['id'])) {
            flash('error', 'Too many messages. Please try again later.');
            redirect('account/support');
        }
        $subject = mb_substr(trim(post('subject')), 0, 190);
        $body    = mb_substr(trim(post('message')), 0, 5000);
        $cat     = in_array(post('category'), self::categories(), true) ? post('category') : 'Other';
        if ($subject === '' || mb_strlen($body) < 5) {
            flash('error', 'Please add a subject and a message.');
            redirect('account/support?new=1');
        }
        $sub = (int) post('subscription_id') ? DB::val('SELECT id FROM subscriptions WHERE id = ? AND user_id = ?', [(int) post('subscription_id'), $u['id']]) : null;
        $ord = post('order_number') !== '' ? DB::val('SELECT number FROM orders WHERE number = ? AND user_id = ?', [post('order_number'), $u['id']]) : null;
        $id  = DB::insert('messages', ['user_id' => $u['id'], 'name' => $u['name'], 'email' => $u['email'], 'subject' => $subject, 'body' => $body, 'status' => 'open', 'category' => $cat, 'order_number' => $ord ?: null, 'subscription_id' => $sub ?: null, 'created_at' => now(), 'updated_at' => now()]);
        if ($to = (string) setting('support_email')) {
            Mailer::send($to, 'New ticket #' . $id . ': ' . $subject, "From: {$u['name']} <{$u['email']}>\nCategory: $cat\n\n$body\n\n" . abs_url('admin/messages/' . $id));
        }
        flash('success', 'Ticket created. We will reply here and by email.');
        redirect('account/support/' . $id);
    }

    private static function ownTicket(string $id, array $u): array
    {
        $t = DB::one('SELECT * FROM messages WHERE id = ? AND user_id = ?', [(int) $id, $u['id']]);
        if (!$t) {
            http_response_code(404);
            exit('Ticket not found');
        }
        return $t;
    }

    public static function ticket(string $id): void
    {
        $c = self::ctx('support');
        $t = self::ownTicket($id, $c['user']);
        DB::update('messages', ['user_unread' => 0], 'id = ?', [$t['id']]);
        View::render('account/ticket', $c + ['t' => $t, 'replies' => DB::all('SELECT * FROM message_replies WHERE message_id = ? AND is_staff < 2 ORDER BY id', [$t['id']])], 'account');
    }

    public static function ticketReply(string $id): void
    {
        $u = Auth::requireLogin();
        $t = self::ownTicket($id, $u);
        $body = mb_substr(trim(post('message')), 0, 5000);
        if (!RateLimit::hit('support', 20, 3600, 'u' . $u['id']) || mb_strlen($body) < 2) {
            flash('error', mb_strlen($body) < 2 ? 'Write a message first.' : 'Too many messages. Please try again later.');
            redirect('account/support/' . $t['id']);
        }
        DB::insert('message_replies', ['message_id' => $t['id'], 'user_id' => $u['id'], 'is_staff' => 0, 'body' => $body, 'created_at' => now()]);
        DB::update('messages', ['status' => 'open', 'is_read' => 0, 'updated_at' => now()], 'id = ?', [$t['id']]);
        if ($to = (string) setting('support_email')) {
            Mailer::send($to, 'Reply on ticket #' . $t['id'] . ': ' . $t['subject'], "{$u['name']} wrote:\n\n$body\n\n" . abs_url('admin/messages/' . $t['id']));
        }
        redirect('account/support/' . $t['id']);
    }

    public static function ticketClose(string $id): void
    {
        $u = Auth::requireLogin();
        $t = self::ownTicket($id, $u);
        DB::update('messages', ['status' => 'closed', 'updated_at' => now()], 'id = ?', [$t['id']]);
        flash('success', 'Ticket closed.');
        redirect('account/support/' . $t['id']);
    }

    public static function profile(): void
    {
        View::render('account/profile', self::ctx('profile'), 'account');
    }

    public static function profileSave(): void
    {
        $u    = Auth::requireLogin();
        $name = mb_substr(post('name'), 0, 80);
        $upd  = ['name' => $name ?: $u['name']];
        $new  = (string) ($_POST['new_password'] ?? '');
        if ($new !== '') {
            if (!password_verify((string) ($_POST['current_password'] ?? ''), $u['password_hash'])) {
                flash('error', 'Your current password is incorrect.');
                redirect('account/profile');
            }
            if (strlen($new) < 8) {
                flash('error', 'Use at least 8 characters for your new password.');
                redirect('account/profile');
            }
            $upd['password_hash'] = password_hash($new, PASSWORD_DEFAULT);
        }
        DB::update('users', $upd, 'id = ?', [$u['id']]);
        flash('success', 'Profile saved.');
        redirect('account/profile');
    }

    public static function readAll(): void
    {
        $u = Auth::requireLogin();
        DB::q('UPDATE notifications SET read_at = ? WHERE user_id = ? AND read_at IS NULL', [now(), $u['id']]);
        redirect($_SERVER['HTTP_REFERER'] ?? 'account');
    }
}
