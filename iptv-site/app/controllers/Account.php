<?php
declare(strict_types=1);

namespace App\Controllers;

use App\{Auth, Audit, Crypt, DB, Mailer, RateLimit, Seo, View};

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
        $subs = DB::all('SELECT * FROM subscriptions WHERE user_id = ? AND status <> "cancelled" ORDER BY (status = "active") DESC, expires_at ASC', [$uid]);
        View::render('account/dashboard', $c + [
            'subs'     => $subs,
            'orders'   => DB::all('SELECT * FROM orders WHERE user_id = ? ORDER BY id DESC LIMIT 5', [$uid]),
            'orderCnt' => (int) DB::val('SELECT COUNT(*) FROM orders WHERE user_id = ?', [$uid]),
            'refCnt'   => (int) DB::val('SELECT COUNT(*) FROM users WHERE referred_by = ?', [$uid]),
            'messages' => DB::all('SELECT * FROM messages WHERE user_id = ? ORDER BY id DESC LIMIT 4', [$uid]),
        ], 'account');
    }

    public static function subscriptions(): void
    {
        $c = self::ctx('subscriptions');
        View::render('account/subscriptions', $c + [
            'subs'    => DB::all('SELECT * FROM subscriptions WHERE user_id = ? AND status <> "cancelled" ORDER BY id', [$c['user']['id']]),
            'pending' => DB::all("SELECT * FROM orders WHERE user_id = ? AND purpose = 'new' AND status IN ('pending','awaiting_review','partially_paid') AND created_at > ? ORDER BY id DESC", [$c['user']['id'], gmdate('Y-m-d H:i:s', time() - 3 * 86400)]),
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
        $c = self::ctx('orders');
        View::render('account/orders', $c + ['orders' => DB::all('SELECT * FROM orders WHERE user_id = ? ORDER BY id DESC LIMIT 100', [$c['user']['id']])], 'account');
    }

    public static function plans(): void
    {
        View::render('account/plans', self::ctx('pricing') + ['plans' => Pages::plans()], 'account');
    }

    public static function devices(): void
    {
        View::render('account/devices', self::ctx('devices'), 'account');
    }

    public static function referrals(): void
    {
        $c = self::ctx('referrals');
        View::render('account/referrals', $c + [
            'invited'   => (int) DB::val('SELECT COUNT(*) FROM users WHERE referred_by = ?', [$c['user']['id']]),
            'converted' => (int) DB::val("SELECT COUNT(DISTINCT o.user_id) FROM orders o JOIN users u ON u.id = o.user_id WHERE u.referred_by = ? AND o.status = 'paid'", [$c['user']['id']]),
        ], 'account');
    }

    public static function support(): void
    {
        $c = self::ctx('support');
        View::render('account/support', $c + ['messages' => DB::all('SELECT * FROM messages WHERE user_id = ? ORDER BY id DESC LIMIT 20', [$c['user']['id']])], 'account');
    }

    public static function supportSend(): void
    {
        $u = Auth::requireLogin();
        if (!RateLimit::hit('support', 10, 3600, 'u' . $u['id'])) {
            flash('error', 'Too many messages. Please try again later.');
            redirect('account/support');
        }
        $subject = mb_substr(post('subject'), 0, 190);
        $body    = mb_substr(post('message'), 0, 5000);
        if ($subject === '' || mb_strlen($body) < 5) {
            flash('error', 'Please add a subject and a message.');
            redirect('account/support');
        }
        DB::insert('messages', ['user_id' => $u['id'], 'name' => $u['name'], 'email' => $u['email'], 'subject' => $subject, 'body' => $body, 'created_at' => now()]);
        if ($to = (string) setting('support_email')) {
            Mailer::send($to, 'Support request: ' . $subject, "From: {$u['name']} <{$u['email']}>\n\n$body\n\n" . abs_url('admin/messages'));
        }
        flash('success', 'Message sent. We will reply by email.');
        redirect('account/support');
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
