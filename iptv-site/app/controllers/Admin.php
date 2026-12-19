<?php
declare(strict_types=1);

namespace App\Controllers;

use App\SearchEngines;

use App\{Auth, Audit, Crypt, DB, Fulfillment, MegaOtt, Notify, Orders, Seo, Settings, View};

/** Admin panel. Every action requires an admin session; POSTs are CSRF-checked by the router. */
final class Admin
{
    public static function render(string $tpl, string $active, array $vars = []): void
    {
        $u = Auth::requireAdmin();
        Seo::noindex('Admin');
        View::render('admin/' . $tpl, $vars + [
            'user'    => $u,
            'active'  => $active,
            'counts'  => [
                'orders'  => (int) DB::val("SELECT COUNT(*) FROM orders WHERE status IN ('awaiting_review','partially_paid')"),
                'jobs'    => (int) DB::val("SELECT COUNT(*) FROM jobs WHERE state IN ('needs_review','failed')"),
                'messages'=> (int) DB::val('SELECT COUNT(*) FROM messages WHERE is_read = 0'),
                'notfound'=> (int) DB::val('SELECT COUNT(*) FROM not_found WHERE is_bot = 0 AND hits >= 3'),
            ],
        ], 'admin');
    }

    public static function dashboard(): void
    {
        $_GET['range'] = in_array(query('range'), ['today', '7d', '30d', '90d', '12m'], true) ? query('range') : '30d';
        [$since, $to, $label, $key, $prev] = AdminInsights::range();
        $sum   = static fn(string $from, string $to) => (float) DB::val("SELECT COALESCE(SUM(amount),0) FROM orders WHERE status = 'paid' AND paid_at BETWEEN ? AND ?", [$from, $to]);
        $cnt   = static fn(string $from, string $to) => (int) DB::val("SELECT COUNT(*) FROM orders WHERE status = 'paid' AND paid_at BETWEEN ? AND ?", [$from, $to]);
        $vis   = static fn(string $from, string $to) => (int) DB::val('SELECT COUNT(DISTINCT vid) FROM visits WHERE ts BETWEEN ? AND ?', [$from, $to]);
        $daily = [];
        $days  = max(1, (int) round((strtotime($to . ' UTC') - strtotime($since . ' UTC')) / 86400));
        for ($i = $days - 1; $i >= 0; $i--) {
            $d         = gmdate('Y-m-d', time() - $i * 86400);
            $daily[$d] = ['rev' => 0.0, 'n' => 0, 'v' => 0];
        }
        foreach (DB::all("SELECT DATE(paid_at) d, SUM(amount) rev, COUNT(*) n FROM orders WHERE status = 'paid' AND paid_at >= ? GROUP BY DATE(paid_at)", [$since]) as $r) {
            if (isset($daily[$r['d']])) {
                $daily[$r['d']]['rev'] = (float) $r['rev'];
                $daily[$r['d']]['n']   = (int) $r['n'];
            }
        }
        foreach (DB::all('SELECT DATE(ts) d, COUNT(DISTINCT vid) v FROM visits WHERE ts >= ? GROUP BY DATE(ts)', [$since]) as $r) {
            if (isset($daily[$r['d']])) {
                $daily[$r['d']]['v'] = (int) $r['v'];
            }
        }
        $visitors = $vis($since, $to);
        $ord      = $cnt($since, $to);
        self::render('dashboard', 'dashboard', [
            'key'      => $key, 'label' => $label,
            'rev'      => $sum($since, $to),
            'revPrev'  => $sum($prev, $since),
            'ord'      => $ord,
            'ordPrev'  => $cnt($prev, $since),
            'visitors' => $visitors,
            'visPrev'  => $vis($prev, $since),
            'conv'     => $visitors ? $ord / $visitors * 100 : 0.0,
            'live'     => (int) DB::val('SELECT COUNT(DISTINCT vid) FROM visits WHERE ts >= ?', [gmdate('Y-m-d H:i:s', time() - 300)]),
            'customers'=> (int) DB::val("SELECT COUNT(*) FROM users WHERE role = 'customer'"),
            'newCust'  => (int) DB::val("SELECT COUNT(*) FROM users WHERE role = 'customer' AND created_at >= ?", [$since]),
            'activeSubs' => (int) DB::val("SELECT COUNT(*) FROM subscriptions WHERE status = 'active'"),
            'expiring' => (int) DB::val("SELECT COUNT(*) FROM subscriptions WHERE status = 'active' AND expires_at BETWEEN ? AND ?", [now(), gmdate('Y-m-d H:i:s', time() + 7 * 86400)]),
            'pendingPay' => (int) DB::val("SELECT COUNT(*) FROM orders WHERE status IN ('awaiting_review','partially_paid')"),
            'daily'    => $daily,
            'byPlan'   => DB::all("SELECT JSON_UNQUOTE(JSON_EXTRACT(plan_snapshot, '$.name')) name, COUNT(*) n, SUM(amount) rev FROM orders WHERE status = 'paid' AND paid_at >= ? GROUP BY name ORDER BY rev DESC LIMIT 6", [$since]),
            'byGateway'=> DB::all("SELECT gateway, COUNT(*) n FROM orders WHERE status = 'paid' AND paid_at >= ? GROUP BY gateway", [$since]),
            'sources'  => DB::all('SELECT source label, COUNT(*) n FROM visits WHERE ts >= ? AND is_entry = 1 GROUP BY source ORDER BY n DESC LIMIT 5', [$since]),
            'topPages' => DB::all('SELECT path label, COUNT(*) n FROM visits WHERE ts >= ? GROUP BY path ORDER BY n DESC LIMIT 5', [$since]),
            'recent'   => DB::all('SELECT o.*, u.name uname, u.email FROM orders o JOIN users u ON u.id = o.user_id ORDER BY o.id DESC LIMIT 7'),
            'activity' => DB::all('SELECT * FROM audit ORDER BY id DESC LIMIT 8'),
            'review'   => DB::all("SELECT * FROM jobs WHERE state IN ('needs_review','failed') ORDER BY id DESC LIMIT 5"),
            'newUsers' => DB::all("SELECT id, name, email, created_at FROM users WHERE role = 'customer' ORDER BY id DESC LIMIT 5"),
        ]);
    }

    public static function orders(): void
    {
        $status = query('status');
        $q      = query('q');
        $where  = '1=1';
        $p      = [];
        if ($status !== '' && in_array($status, ['pending', 'awaiting_review', 'paid', 'partially_paid', 'cancelled', 'expired', 'refunded'], true)) {
            $where .= ' AND o.status = ?';
            $p[]    = $status;
        }
        if ($q !== '') {
            $where .= ' AND (o.number LIKE ? OR u.email LIKE ? OR o.txid LIKE ?)';
            array_push($p, "%$q%", "%$q%", "%$q%");
        }
        $page = max(1, (int) query('page', '1'));
        self::render('orders', 'orders', [
            'orders' => DB::all("SELECT o.*, u.email, u.name uname FROM orders o JOIN users u ON u.id = o.user_id WHERE $where ORDER BY o.id DESC LIMIT 30 OFFSET " . (($page - 1) * 30), $p),
            'total'  => (int) DB::val("SELECT COUNT(*) FROM orders o JOIN users u ON u.id = o.user_id WHERE $where", $p),
            'page'   => $page,
        ]);
    }

    public static function order(string $number): void
    {
        $o = Orders::byNumber($number) ?? redirect('admin/orders');
        self::render('order', 'orders', [
            'order'  => $o,
            'cust'   => DB::one('SELECT * FROM users WHERE id = ?', [$o['user_id']]),
            'events' => DB::all('SELECT gateway, event_key, status, verified, created_at FROM payment_events WHERE order_id = ? ORDER BY id', [$o['id']]),
            'job'    => DB::one('SELECT * FROM jobs WHERE order_id = ?', [$o['id']]),
        ]);
    }

    public static function orderAction(string $number): void
    {
        Auth::requireAdmin();
        $o      = Orders::byNumber($number) ?? redirect('admin/orders');
        $reason = post('reason');
        if ($reason === '') {
            flash('error', 'A reason is required (saved in the audit log).');
            redirect('admin/orders/' . $number);
        }
        switch (post('do')) {
            case 'mark_paid':
                Orders::markPaid($o, 'admin');
                Audit::log('order_mark_paid', $number, ['reason' => $reason]);
                flash('success', 'Order marked as paid and provisioning started.');
                break;
            case 'cancel':
                DB::update('orders', ['status' => 'cancelled', 'updated_at' => now()], "id = ? AND status IN ('pending','awaiting_review','partially_paid')", [$o['id']]);
                Audit::log('order_cancelled', $number, ['reason' => $reason]);
                flash('success', 'Order cancelled.');
                break;
            case 'refunded':
                DB::update('orders', ['status' => 'refunded', 'updated_at' => now()], 'id = ?', [$o['id']]);
                Audit::log('order_refunded', $number, ['reason' => $reason]);
                \App\Gifts::onRefund((int) $o['id']);
                flash('success', 'Order marked as refunded. Suspend the line in MegaOTT if needed.');
                break;
        }
        redirect('admin/orders/' . $number);
    }

    public static function customers(): void
    {
        $q = query('q');
        $p = [];
        $w = "role = 'customer'";
        if ($q !== '') {
            $w .= ' AND (email LIKE ? OR name LIKE ?)';
            array_push($p, "%$q%", "%$q%");
        }
        self::render('customers', 'customers', ['rows' => DB::all("SELECT u.*, (SELECT COUNT(*) FROM subscriptions s WHERE s.user_id = u.id AND s.status = 'active') active_subs, (SELECT COALESCE(SUM(amount),0) FROM orders o WHERE o.user_id = u.id AND o.status = 'paid') spent FROM users u WHERE $w ORDER BY id DESC LIMIT 100", $p)]);
    }

    public static function customer(string $id): void
    {
        $c = DB::one('SELECT * FROM users WHERE id = ?', [(int) $id]) ?? redirect('admin/customers');
        self::render('customer', 'customers', [
            'cust'   => $c,
            'subs'   => DB::all('SELECT * FROM subscriptions WHERE user_id = ? ORDER BY id DESC', [$c['id']]),
            'orders' => DB::all('SELECT * FROM orders WHERE user_id = ? ORDER BY id DESC', [$c['id']]),
        ]);
    }

    public static function customerAction(string $id): void
    {
        Auth::requireAdmin();
        $c = DB::one('SELECT * FROM users WHERE id = ?', [(int) $id]) ?? redirect('admin/customers');
        if (post('do') === 'block' || post('do') === 'unblock') {
            DB::update('users', ['status' => post('do') === 'block' ? 'blocked' : 'active'], "id = ? AND role = 'customer'", [$c['id']]);
            Audit::log('customer_' . post('do'), 'user#' . $c['id']);
        } elseif (post('do') === 'reward_days') {
            DB::update('users', ['reward_days' => max(0, (int) post('reward_days'))], 'id = ?', [$c['id']]);
            Audit::log('reward_days_set', 'user#' . $c['id'], ['days' => (int) post('reward_days'), 'reason' => post('reason')]);
        } elseif (post('do') === 'add_sub') {
            // Line created by staff directly in the panel.
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', post('expiry'))) {
                flash('error', 'Enter the expiry date.');
                redirect('admin/customers/' . $c['id']);
            }
            $creds = array_filter(['server' => post('server'), 'username' => post('username'), 'password' => post('password'), 'm3u' => post('m3u')], static fn($v) => $v !== '');
            $sid   = DB::insert('subscriptions', ['user_id' => $c['id'], 'nickname' => post('nickname') ?: 'Account', 'status' => 'active', 'plan_name' => post('plan_name'), 'provider' => post('provider_id') !== '' ? 'megaott' : 'manual', 'provider_id' => post('provider_id') ?: null, 'credentials' => Crypt::encrypt((string) json_encode($creds)), 'max_connections' => post('connections') !== '' ? (int) post('connections') : null, 'activated_at' => now(), 'expires_at' => post('expiry') . ' 23:59:59', 'created_at' => now(), 'updated_at' => now()]);
            Audit::log('subscription_added', 'sub#' . $sid, ['user' => $c['id']]);
            Notify::user((int) $c['id'], 'A subscription was added to your account', 'Open your dashboard to see the details.', 'add:' . $sid);
        }
        flash('success', 'Saved.');
        redirect('admin/customers/' . $c['id']);
    }

    public static function subscriptions(): void
    {
        $st = query('status');
        $w  = $st !== '' ? 's.status = ?' : '1=1';
        self::render('subscriptions', 'subscriptions', ['rows' => DB::all("SELECT s.*, u.email FROM subscriptions s JOIN users u ON u.id = s.user_id WHERE $w ORDER BY s.expires_at IS NULL, s.expires_at LIMIT 200", $st !== '' ? [$st] : [])]);
    }

    public static function subscriptionSave(string $id): void
    {
        Auth::requireAdmin();
        $s = DB::one('SELECT * FROM subscriptions WHERE id = ?', [(int) $id]) ?? redirect('admin/subscriptions');
        $do = post('do');
        if (in_array($do, ['suspend', 'activate'], true) && MegaOtt::live() && $s['provider'] === 'megaott' && ctype_digit((string) $s['provider_id'])) {
            $r = MegaOtt::call('POST', '/subscriptions/' . (int) $s['provider_id'] . ($do === 'suspend' ? '/deactivate' : '/activate'));
            if ($r['outcome'] !== 'success') {
                flash('error', 'MegaOTT: ' . $r['error']);
                redirect('admin/subscriptions');
            }
        }
        if ($do === 'suspend') {
            DB::update('subscriptions', ['status' => 'suspended', 'updated_at' => now()], 'id = ?', [$s['id']]);
        } elseif ($do === 'activate') {
            DB::update('subscriptions', ['status' => $s['expires_at'] && $s['expires_at'] < now() ? 'expired' : 'active', 'updated_at' => now()], 'id = ?', [$s['id']]);
        } elseif ($do === 'refresh' && MegaOtt::live() && ctype_digit((string) $s['provider_id'])) {
            $r   = MegaOtt::call('GET', '/subscriptions/' . (int) $s['provider_id']);
            $exp = MegaOtt::expiry($r['data']['expiring_at'] ?? null);
            if ($exp) {
                DB::update('subscriptions', ['expires_at' => $exp . ' 23:59:59', 'status' => $exp < gmdate('Y-m-d') ? 'expired' : 'active', 'updated_at' => now()], 'id = ?', [$s['id']]);
            }
        } elseif ($do === 'expiry' && preg_match('/^\d{4}-\d{2}-\d{2}$/', post('expiry'))) {
            DB::update('subscriptions', ['expires_at' => post('expiry') . ' 23:59:59', 'status' => post('expiry') < gmdate('Y-m-d') ? 'expired' : 'active', 'updated_at' => now()], 'id = ?', [$s['id']]);
        }
        Audit::log('subscription_' . $do, 'sub#' . $s['id']);
        flash('success', 'Subscription updated.');
        redirect('admin/subscriptions');
    }

    public static function jobs(): void
    {
        self::render('jobs', 'jobs', ['rows' => DB::all("SELECT j.*, o.number, s.nickname, u.email FROM jobs j LEFT JOIN orders o ON o.id = j.order_id LEFT JOIN subscriptions s ON s.id = j.subscription_id LEFT JOIN users u ON u.id = s.user_id ORDER BY FIELD(j.state,'needs_review','failed','working','pending','succeeded'), j.id DESC LIMIT 100")]);
    }

    public static function job(string $id): void
    {
        $j = DB::one('SELECT j.*, o.number FROM jobs j LEFT JOIN orders o ON o.id = j.order_id WHERE j.id = ?', [(int) $id]) ?? redirect('admin/jobs');
        self::render('job', 'jobs', ['job' => $j, 'sub' => DB::one('SELECT s.*, u.email FROM subscriptions s JOIN users u ON u.id = s.user_id WHERE s.id = ?', [$j['subscription_id']])]);
    }

    public static function jobAction(string $id): void
    {
        Auth::requireAdmin();
        if (post('do') === 'retry') {
            Fulfillment::retryJob((int) $id);
            flash('success', 'Job retried — check its new state.');
        } elseif (post('do') === 'complete') {
            $r = Fulfillment::manualComplete((int) $id, ['expiry' => post('expiry'), 'server' => post('server'), 'username' => post('username'), 'password' => post('password'), 'm3u' => post('m3u'), 'provider_id' => post('provider_id'), 'connections' => post('connections')], post('reason'));
            $r === true ? flash('success', 'Completed. The customer was notified.') : flash('error', (string) $r);
        } elseif (post('do') === 'cancel' && post('reason') !== '') {
            DB::update('jobs', ['state' => 'failed', 'last_error' => 'Cancelled: ' . mb_substr(post('reason'), 0, 200)], "id = ? AND state <> 'succeeded'", [(int) $id]);
            Audit::log('job_cancelled', 'job#' . $id, ['reason' => post('reason')]);
        }
        redirect('admin/jobs/' . (int) $id);
    }

    public static function plans(): void
    {
        self::render('plans', 'plans', ['plans' => DB::all('SELECT * FROM plans ORDER BY sort, months'), 'packages' => json_decode((string) setting('megaott_packages', '{}'), true) ?: []]);
    }

    public static function planSave(): void
    {
        Auth::requireAdmin();
        $id   = (int) post('id');
        if (post('do') === 'delete' && $id) {
            DB::update('plans', ['active' => 0], 'id = ?', [$id]);
            flash('success', 'Plan hidden (orders keep their snapshot).');
            redirect('admin/plans');
        }
        $name = mb_substr(post('name'), 0, 80);
        $data = [
            'name' => $name, 'months' => max(1, (int) post('months')), 'price' => max(0, round((float) post('price'), 2)),
            'baseline_monthly' => post('baseline') !== '' ? round((float) post('baseline'), 2) : null, 'connections' => max(1, (int) post('connections', '1')),
            'package_id' => preg_replace('/[^0-9]/', '', post('package_id')), 'features' => mb_substr(post('features'), 0, 2000), 'badge' => mb_substr(post('badge'), 0, 40),
            'featured' => post('featured') ? 1 : 0, 'sort' => (int) post('sort'), 'active' => post('active') ? 1 : 0,
        ];
        if ($name === '' || $data['price'] <= 0) {
            flash('error', 'Name and price are required.');
            redirect('admin/plans');
        }
        if ($id) {
            DB::update('plans', $data, 'id = ?', [$id]);
        } else {
            $base = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($name)), '-') ?: 'plan';
            $slug = $base;
            for ($i = 2; DB::val('SELECT id FROM plans WHERE slug = ?', [$slug]); $i++) {
                $slug = $base . '-' . $i;
            }
            DB::insert('plans', $data + ['slug' => $slug]);
        }
        Audit::log('plan_saved', $name);
        flash('success', 'Plan saved.');
        redirect('admin/plans');
    }

    public static function posts(): void
    {
        self::render('posts', 'posts', ['rows' => DB::all('SELECT id, slug, title, published, published_at, updated_at FROM posts ORDER BY id DESC')]);
    }

    public static function postEdit(string $id): void
    {
        $p = $id === 'new' ? ['id' => 'new', 'slug' => '', 'title' => '', 'excerpt' => '', 'body' => '', 'meta_title' => '', 'meta_description' => '', 'published' => 0] : (DB::one('SELECT * FROM posts WHERE id = ?', [(int) $id]) ?? redirect('admin/posts'));
        self::render('post', 'posts', ['post' => $p]);
    }

    public static function postSave(string $id): void
    {
        Auth::requireAdmin();
        $title = mb_substr(post('title'), 0, 190);
        $slug  = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower(post('slug') ?: $title)), '-');
        if ($title === '' || $slug === '') {
            flash('error', 'Title is required.');
            redirect('admin/posts/' . $id);
        }
        $data = [
            'title' => $title, 'slug' => $slug, 'excerpt' => mb_substr(post('excerpt'), 0, 300), 'body' => (string) ($_POST['body'] ?? ''),
            'meta_title' => mb_substr(post('meta_title'), 0, 190), 'meta_description' => mb_substr(post('meta_description'), 0, 300),
            'published' => post('published') ? 1 : 0, 'updated_at' => now(),
        ];
        if ($id === 'new') {
            $data['published_at'] = now();
            $newId                = DB::insert('posts', $data);
        } else {
            $old = DB::one('SELECT published_at FROM posts WHERE id = ?', [(int) $id]);
            if (empty($old['published_at'])) {
                $data['published_at'] = now();
            }
            DB::update('posts', $data, 'id = ?', [(int) $id]);
            $newId = (int) $id;
        }
        if ($data['published']) {
            SearchEngines::queue('/blog/' . $slug);
        }
        flash('success', 'Post saved.');
        redirect('admin/posts/' . $newId);
    }

    public static function settings(): void
    {
        self::render('settings', 'settings', ['tab' => query('tab', 'general'), 's' => Settings::all()]);
    }

    public static function settingsSave(): void
    {
        Auth::requireAdmin();
        $tab    = post('tab', 'general');
        $fields = [
            'general'      => ['site_name', 'tagline', 'referral_days', 'currency', 'support_email', 'support_whatsapp', 'telegram_url'],
            'appearance'   => ['accent', 'gold', 'theme_bg', 'theme_card', 'theme_font', 'theme_radius', 'header_style', 'nav_menu', 'header_cta_text', 'header_cta_url', 'footer_about', 'footer_menu', 'social_facebook', 'social_instagram', 'social_x', 'social_youtube', 'social_tiktok', 'announce_on', 'announce_text', 'announce_url', 'announce_color', 'chat_on', 'chat_text', 'chat_url', 'custom_css', 'head_code', 'body_code'],
            'analytics'    => ['analytics_enabled', 'analytics_cookies', 'analytics_dnt', 'analytics_ip', 'heatmap_on', 'analytics_exclude_ips', 'analytics_retention'],
            'home'         => ['hero_title', 'hero_subtitle', 'stat_channels', 'stat_vod', 'stat_quality', 'stat_devices', 'features', 'faq', 'devices', 'about_text'],
            'seo'          => ['seo_title', 'seo_description', 'seo_keywords', 'og_image', 'google_verify', 'analytics_id'],
            'legal'        => ['terms_text', 'privacy_text', 'refund_text'],
            'payments'     => ['pay_nowpayments', 'nowp_api_key', 'nowp_ipn_secret', 'nowp_accept', 'pay_btcpay', 'btcpay_url', 'btcpay_store', 'btcpay_api_key', 'btcpay_webhook_secret', 'pay_manual', 'manual_wallets', 'manual_note'],
            'provisioning' => ['prov_mode', 'megaott_base', 'megaott_token', 'megaott_verified', 'megaott_country', 'megaott_adult', 'megaott_contact'],
            'email'        => ['mail_from', 'smtp_host', 'smtp_port', 'smtp_user', 'smtp_pass', 'smtp_secure', 'reminder_days'],
        ][$tab] ?? [];
        $checkboxes = ['pay_nowpayments', 'pay_btcpay', 'pay_manual', 'megaott_verified', 'megaott_adult', 'announce_on', 'chat_on', 'analytics_enabled', 'analytics_cookies', 'analytics_dnt', 'analytics_ip', 'heatmap_on'];
        $vals       = [];
        $warn       = [];
        foreach ($fields as $f) {
            if (in_array($f, $checkboxes, true)) {
                $vals[$f] = post($f) ? '1' : '0';
                continue;
            }
            $v = (string) ($_POST[$f] ?? '');
            if (in_array($f, Settings::SECRET_KEYS, true)) {
                $v = trim($v);
                if ($v === '') {
                    continue; // Blank keeps the stored secret.
                }
            }
            if (in_array($f, ['btcpay_url', 'megaott_base'], true) && $v !== '') {
                $v = rtrim(trim($v), '/');
                if (!self::safeHttpsUrl($v)) {
                    $warn[] = 'The address “' . mb_substr($v, 0, 80) . '” was not saved: it must start with https:// and contain no login, “?” or “#”.';
                    continue; // Keep the old value, still save the other fields.
                }
            }
            if (in_array($f, ['accent', 'gold', 'theme_bg', 'theme_card', 'announce_color'], true) && !preg_match('/^#[0-9a-fA-F]{6}$/', $v)) {
                continue;
            }
            if (in_array($f, ['social_facebook', 'social_instagram', 'social_x', 'social_youtube', 'social_tiktok'], true) && $v !== '' && !preg_match('#^https://\S+$#', $v)) {
                $warn[] = 'Social links must start with https://.';
                continue;
            }
            if (in_array($f, ['header_cta_url', 'announce_url', 'chat_url'], true)) {
                $v = \App\Builder::safeUrl($v);
            }
            if ($f === 'theme_radius' || $f === 'analytics_retention') {
                $v = (string) max($f === 'analytics_retention' ? 30 : 0, min($f === 'analytics_retention' ? 3650 : 28, (int) $v));
            }
            $vals[$f] = $v;
        }
        if ($tab === 'appearance') {
            if (!empty($_FILES['logo_file']['name'])) {
                $m = \App\Media::store($_FILES['logo_file'], 'Logo');
                is_array($m) ? $vals['logo_path'] = $m['path'] : $warn[] = 'Logo not uploaded: ' . $m;
            } elseif (post('logo_remove')) {
                $vals['logo_path'] = '';
            }
        }
        Settings::set($vals);
        Audit::log('settings_saved', $tab, ['keys' => array_values(array_diff(array_keys($vals), Settings::SECRET_KEYS))]);
        $warn ? flash('error', 'Other settings were saved. ' . implode(' ', $warn)) : flash('success', 'Settings saved.');
        redirect('admin/settings?tab=' . $tab);
    }

    /** https://host[/path] only — no credentials, query or fragment. */
    private static function safeHttpsUrl(string $v): bool
    {
        if (preg_match('/\s/', $v) || filter_var($v, FILTER_VALIDATE_URL) === false) {
            return false;
        }
        $p = parse_url($v);
        return is_array($p) && strtolower($p['scheme'] ?? '') === 'https' && !empty($p['host'])
            && !isset($p['user']) && !isset($p['pass']) && !isset($p['query']) && !isset($p['fragment']);
    }

    public static function providerAction(): void
    {
        Auth::requireAdmin();
        if (post('do') === 'test') {
            $r = MegaOtt::call('GET', '/user');
            $r['outcome'] === 'success'
                ? flash('success', 'Connected to MegaOTT. Credit balance: ' . ($r['data']['credit'] ?? '?'))
                : flash('error', 'MegaOTT connection failed: ' . $r['error']);
        } elseif (post('do') === 'packages') {
            $p = MegaOtt::packages();
            if (is_array($p)) {
                Settings::set(['megaott_packages' => json_encode($p)]);
                flash('success', count($p) . ' packages loaded. Pick them on each plan.');
            } else {
                flash('error', 'Could not load packages: ' . $p);
            }
        } elseif (post('do') === 'run_queue') {
            flash('success', 'Processed ' . Fulfillment::processQueue(20) . ' job(s).');
        }
        redirect(post('back') === 'plans' ? 'admin/plans' : 'admin/settings?tab=provisioning');
    }
}
