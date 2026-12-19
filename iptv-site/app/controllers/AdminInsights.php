<?php
declare(strict_types=1);

namespace App\Controllers;

use App\{Auth, Audit, DB, Settings};

/** Admin: visitor analytics, sales reports, CSV exports, audit log and system status. */
final class AdminInsights
{
    /** Selected date range → [from, to, label, key, prevFrom, prevTo] (UTC). */
    public static function range(): array
    {
        $key  = query('range', '30d');
        $ends = time();
        $map  = ['today' => [strtotime(gmdate('Y-m-d 00:00:00')), 'Today'], '7d' => [$ends - 7 * 86400, 'Last 7 days'], '30d' => [$ends - 30 * 86400, 'Last 30 days'], '90d' => [$ends - 90 * 86400, 'Last 90 days'], '12m' => [$ends - 365 * 86400, 'Last 12 months']];
        if ($key === 'custom' && preg_match('/^\d{4}-\d{2}-\d{2}$/', query('from')) && preg_match('/^\d{4}-\d{2}-\d{2}$/', query('to'))) {
            $start = strtotime(query('from') . ' 00:00:00 UTC');
            $ends  = min(time(), strtotime(query('to') . ' 23:59:59 UTC'));
            if ($start === false || $ends === false || $start > $ends) {
                [$start, $label, $key] = [time() - 30 * 86400, 'Last 30 days', '30d'];
            } else {
                $label = fmt_date(gmdate('Y-m-d H:i:s', $start)) . ' – ' . fmt_date(gmdate('Y-m-d H:i:s', $ends));
            }
        } else {
            $key            = isset($map[$key]) ? $key : '30d';
            [$start, $label] = $map[$key];
        }
        $len = max(3600, $ends - $start);
        $f   = static fn(int $t) => gmdate('Y-m-d H:i:s', $t);
        return [$f($start), $f($ends), $label, $key, $f($start - $len), $f($start)];
    }

    private static function kpis(string $from, string $to): array
    {
        $w = 'ts BETWEEN ? AND ?';
        $p = [$from, $to];
        $base = DB::one("SELECT COUNT(DISTINCT vid) v, COUNT(*) pv, COUNT(DISTINCT sid) s, COALESCE(SUM(is_new),0) n FROM visits WHERE $w", $p);
        $bounce = (int) DB::val("SELECT COUNT(*) FROM (SELECT sid FROM visits WHERE $w GROUP BY sid HAVING COUNT(*) = 1) x", $p);
        $dur = (float) DB::val("SELECT AVG(d) FROM (SELECT TIMESTAMPDIFF(SECOND, MIN(ts), MAX(ts)) + MAX(dur) d FROM visits WHERE $w GROUP BY sid) x", $p);
        $paid = DB::one("SELECT COUNT(*) n, COALESCE(SUM(amount),0) rev FROM orders WHERE status = 'paid' AND paid_at BETWEEN ? AND ?", $p);
        $s = max(1, (int) $base['s']);
        return [
            'visitors' => (int) $base['v'], 'pageviews' => (int) $base['pv'], 'sessions' => (int) $base['s'], 'new' => (int) $base['n'],
            'bounce' => $base['s'] ? $bounce / $s * 100 : 0.0, 'duration' => $dur, 'pps' => $base['s'] ? $base['pv'] / $s : 0.0,
            'orders' => (int) $paid['n'], 'revenue' => (float) $paid['rev'],
            'conversion' => $base['v'] ? $paid['n'] / $base['v'] * 100 : 0.0,
            'rpv' => $base['v'] ? (float) $paid['rev'] / $base['v'] : 0.0,
        ];
    }

    public static function analytics(): void
    {
        [$from, $to, $label, $key, $pf, $pt] = self::range();
        $w     = 'ts BETWEEN ? AND ?';
        $p     = [$from, $to];
        $hourly = strtotime($to . ' UTC') - strtotime($from . ' UTC') <= 2 * 86400;
        $series = [];
        if ($hourly) {
            for ($t = strtotime(substr($from, 0, 13) . ':00:00 UTC'); $t <= strtotime($to . ' UTC'); $t += 3600) {
                $series[gmdate('Y-m-d H', $t)] = ['v' => 0, 'pv' => 0];
            }
            $rows = DB::all("SELECT DATE_FORMAT(ts, '%Y-%m-%d %H') k, COUNT(DISTINCT vid) v, COUNT(*) pv FROM visits WHERE $w GROUP BY k", $p);
        } else {
            for ($t = strtotime(substr($from, 0, 10) . ' UTC'); $t <= strtotime($to . ' UTC'); $t += 86400) {
                $series[gmdate('Y-m-d', $t)] = ['v' => 0, 'pv' => 0];
            }
            $rows = DB::all("SELECT DATE(ts) k, COUNT(DISTINCT vid) v, COUNT(*) pv FROM visits WHERE $w GROUP BY k", $p);
        }
        foreach ($rows as $r) {
            if (isset($series[$r['k']])) {
                $series[$r['k']] = ['v' => (int) $r['v'], 'pv' => (int) $r['pv']];
            }
        }
        $group = static fn(string $col, string $extra = '', int $limit = 10, string $count = 'COUNT(DISTINCT vid)') => DB::all("SELECT $col label, $count n FROM visits WHERE $w $extra GROUP BY label ORDER BY n DESC LIMIT $limit", $p);
        $heat = array_fill(1, 7, array_fill(0, 24, 0));
        foreach (DB::all("SELECT DAYOFWEEK(ts) d, HOUR(ts) h, COUNT(*) n FROM visits WHERE $w GROUP BY d, h", $p) as $r) {
            $heat[(int) $r['d']][(int) $r['h']] = (int) $r['n'];
        }
        $k = self::kpis($from, $to);
        Admin::render('analytics', 'analytics', [
            'from' => $from, 'to' => $to, 'label' => $label, 'key' => $key, 'hourly' => $hourly,
            'k' => $k, 'prev' => self::kpis($pf, $pt), 'series' => $series,
            'pages'    => DB::all("SELECT path, MAX(title) title, COUNT(*) pv, COUNT(DISTINCT vid) v, AVG(NULLIF(dur, 0)) t FROM visits WHERE $w GROUP BY path ORDER BY pv DESC LIMIT 12", $p),
            'entries'  => $group('path', 'AND is_entry = 1', 8, 'COUNT(*)'),
            'sources'  => DB::all("SELECT source label, medium, COUNT(*) n FROM visits WHERE $w AND is_entry = 1 GROUP BY source, medium ORDER BY n DESC LIMIT 12", $p),
            'refs'     => $group('ref_host', "AND is_entry = 1 AND ref_host <> ''", 10, 'COUNT(*)'),
            'campaigns'=> DB::all("SELECT campaign label, source, COUNT(*) n FROM visits WHERE $w AND is_entry = 1 AND campaign <> '' GROUP BY campaign, source ORDER BY n DESC LIMIT 10", $p),
            'devices'  => $group('device', '', 5),
            'browsers' => $group('browser', '', 8),
            'oses'     => $group('os', '', 8),
            'countries'=> $group('country', "AND country <> ''", 12),
            'langs'    => $group('lang', "AND lang <> ''", 10),
            'heat'     => $heat,
            'funnel'   => [
                ['Visitors', $k['visitors']],
                ['Viewed sign-up or sign-in', (int) DB::val("SELECT COUNT(DISTINCT vid) FROM visits WHERE $w AND path IN ('/register', '/login')", $p)],
                ['Created an account', (int) DB::val("SELECT COUNT(*) FROM users WHERE role = 'customer' AND created_at BETWEEN ? AND ?", $p)],
                ['Started checkout', (int) DB::val('SELECT COUNT(*) FROM orders WHERE created_at BETWEEN ? AND ?', $p)],
                ['Paid', $k['orders']],
            ],
            'sales'    => DB::all("SELECT IF(source = '', 'Unknown', source) label, COUNT(*) n, SUM(amount) rev FROM orders WHERE status = 'paid' AND paid_at BETWEEN ? AND ? GROUP BY label ORDER BY rev DESC LIMIT 10", $p),
            'live'     => self::liveData(),
            'cfMissing'=> !$k['visitors'] || (int) DB::val("SELECT COUNT(*) FROM visits WHERE $w AND country <> ''", $p) === 0,
        ]);
    }

    private static function liveData(): array
    {
        $since = gmdate('Y-m-d H:i:s', time() - 300);
        $rows  = DB::all('SELECT v.vid, v.path, v.title, v.device, v.country, v.ts FROM visits v JOIN (SELECT vid, MAX(id) mid FROM visits WHERE ts >= ? GROUP BY vid) l ON l.mid = v.id ORDER BY v.id DESC LIMIT 30', [$since]);
        $pages = [];
        foreach ($rows as $r) {
            $pages[$r['path']] = ($pages[$r['path']] ?? 0) + 1;
        }
        arsort($pages);
        return ['count' => count($rows), 'pages' => array_slice($pages, 0, 8, true), 'recent' => array_map(static fn($r) => ['path' => $r['path'], 'device' => $r['device'], 'country' => $r['country'], 'ago' => max(0, time() - strtotime($r['ts'] . ' UTC'))], array_slice($rows, 0, 10))];
    }

    public static function live(): void
    {
        Auth::requireAdmin();
        header('Content-Type: application/json');
        header('Cache-Control: no-store');
        echo json_encode(self::liveData(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    // ------------------------------------------------------------------ reports & exports

    public static function reports(): void
    {
        $months = [];
        for ($i = 11; $i >= 0; $i--) {
            $months[gmdate('Y-m', strtotime(gmdate('Y-m-01') . " -$i month"))] = ['rev' => 0.0, 'n' => 0, 'new' => 0, 'renew' => 0, 'cust' => 0];
        }
        $since = array_key_first($months) . '-01 00:00:00';
        foreach (DB::all("SELECT DATE_FORMAT(paid_at, '%Y-%m') m, SUM(amount) rev, COUNT(*) n, SUM(purpose = 'new') nw, SUM(purpose = 'renew') rn FROM orders WHERE status = 'paid' AND paid_at >= ? GROUP BY m", [$since]) as $r) {
            if (isset($months[$r['m']])) {
                $months[$r['m']] = array_merge($months[$r['m']], ['rev' => (float) $r['rev'], 'n' => (int) $r['n'], 'new' => (int) $r['nw'], 'renew' => (int) $r['rn']]);
            }
        }
        foreach (DB::all("SELECT DATE_FORMAT(created_at, '%Y-%m') m, COUNT(*) n FROM users WHERE role = 'customer' AND created_at >= ? GROUP BY m", [$since]) as $r) {
            if (isset($months[$r['m']])) {
                $months[$r['m']]['cust'] = (int) $r['n'];
            }
        }
        $totals = DB::one("SELECT COUNT(*) n, COALESCE(SUM(amount),0) rev, COALESCE(AVG(amount),0) aov, COALESCE(SUM(discount),0) disc FROM orders WHERE status = 'paid'");
        $buyers = (int) DB::val("SELECT COUNT(DISTINCT user_id) FROM orders WHERE status = 'paid'");
        Admin::render('reports', 'reports', [
            'months'  => $months, 'totals' => $totals, 'buyers' => $buyers,
            'repeat'  => (int) DB::val("SELECT COUNT(*) FROM (SELECT user_id FROM orders WHERE status = 'paid' GROUP BY user_id HAVING COUNT(*) > 1) x"),
            'byPlan'  => DB::all("SELECT JSON_UNQUOTE(JSON_EXTRACT(plan_snapshot, '$.name')) label, COUNT(*) n, SUM(amount) rev FROM orders WHERE status = 'paid' GROUP BY label ORDER BY rev DESC"),
            'byGw'    => DB::all("SELECT gateway label, COUNT(*) n, SUM(amount) rev FROM orders WHERE status = 'paid' GROUP BY label ORDER BY rev DESC"),
            'byCoupon'=> DB::all("SELECT coupon_code label, COUNT(*) n, SUM(amount) rev, SUM(discount) disc FROM orders WHERE status = 'paid' AND coupon_code IS NOT NULL GROUP BY label ORDER BY n DESC LIMIT 10"),
            'subs'    => DB::all('SELECT status label, COUNT(*) n FROM subscriptions GROUP BY status ORDER BY n DESC'),
            'expiring'=> DB::all("SELECT s.id, s.nickname, s.plan_name, s.expires_at, u.email, u.id uid FROM subscriptions s JOIN users u ON u.id = s.user_id WHERE s.status = 'active' AND s.expires_at BETWEEN ? AND ? ORDER BY s.expires_at LIMIT 15", [now(), gmdate('Y-m-d H:i:s', time() + 14 * 86400)]),
            'topCust' => DB::all("SELECT u.id, u.name, u.email, COUNT(*) n, SUM(o.amount) rev FROM orders o JOIN users u ON u.id = o.user_id WHERE o.status = 'paid' GROUP BY u.id ORDER BY rev DESC LIMIT 10"),
        ]);
    }

    public static function export(string $what): void
    {
        $u = Auth::requireAdmin();
        [$from, $to] = self::range();
        $sets = [
            'orders' => ["SELECT o.number, o.created_at, o.paid_at, o.status, o.purpose, JSON_UNQUOTE(JSON_EXTRACT(o.plan_snapshot, '$.name')) plan, o.amount, o.currency, o.discount, o.coupon_code, o.gateway, o.source, u.email FROM orders o JOIN users u ON u.id = o.user_id WHERE o.created_at BETWEEN ? AND ? ORDER BY o.id", [$from, $to]],
            'customers' => ["SELECT u.id, u.name, u.email, u.status, u.created_at, u.last_login_at, u.reward_days, (SELECT COUNT(*) FROM orders o WHERE o.user_id = u.id AND o.status = 'paid') paid_orders, (SELECT COALESCE(SUM(amount),0) FROM orders o WHERE o.user_id = u.id AND o.status = 'paid') spent FROM users u WHERE u.role = 'customer' ORDER BY u.id", []],
            'subscriptions' => ['SELECT s.id, u.email, s.nickname, s.plan_name, s.status, s.provider, s.max_connections, s.activated_at, s.expires_at FROM subscriptions s JOIN users u ON u.id = s.user_id ORDER BY s.id', []],
            'visits' => ["SELECT DATE(ts) day, COUNT(DISTINCT vid) visitors, COUNT(*) pageviews, COUNT(DISTINCT sid) sessions, SUM(is_entry AND medium = 'organic') search_sessions FROM visits WHERE ts BETWEEN ? AND ? GROUP BY day ORDER BY day", [$from, $to]],
            'pages' => ['SELECT path, COUNT(*) pageviews, COUNT(DISTINCT vid) visitors, ROUND(AVG(NULLIF(dur,0))) avg_seconds FROM visits WHERE ts BETWEEN ? AND ? GROUP BY path ORDER BY pageviews DESC', [$from, $to]],
        ];
        if (!isset($sets[$what])) {
            http_response_code(404);
            exit('Unknown export');
        }
        Audit::log('export', $what, ['from' => $from, 'to' => $to], (int) $u['id']);
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $what . '-' . gmdate('Ymd') . '.csv"');
        header('Cache-Control: no-store');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        $first = true;
        foreach (DB::q($sets[$what][0], $sets[$what][1]) as $row) {
            if ($first) {
                fputcsv($out, array_keys($row));
                $first = false;
            }
            // Neutralise spreadsheet formulas.
            fputcsv($out, array_map(static fn($v) => is_string($v) && preg_match('/^[=+\-@\t\r]/', $v) ? "'" . $v : $v, $row));
        }
        fclose($out);
    }

    // ------------------------------------------------------------------ audit & system

    public static function audit(): void
    {
        $q    = query('q');
        $act  = query('action');
        $page = max(1, (int) query('page', '1'));
        $w    = '1=1';
        $p    = [];
        if ($act !== '') {
            $w  .= ' AND a.action = ?';
            $p[] = $act;
        }
        if ($q !== '') {
            $w .= ' AND (a.target LIKE ? OR a.context LIKE ? OR a.ip LIKE ? OR u.email LIKE ?)';
            array_push($p, "%$q%", "%$q%", "%$q%", "%$q%");
        }
        Admin::render('audit', 'audit', [
            'rows'    => DB::all("SELECT a.*, u.email FROM audit a LEFT JOIN users u ON u.id = a.user_id WHERE $w ORDER BY a.id DESC LIMIT 50 OFFSET " . (($page - 1) * 50), $p),
            'total'   => (int) DB::val("SELECT COUNT(*) FROM audit a LEFT JOIN users u ON u.id = a.user_id WHERE $w", $p),
            'actions' => DB::all('SELECT action, COUNT(*) n FROM audit GROUP BY action ORDER BY action'),
            'page'    => $page,
        ]);
    }

    public static function system(): void
    {
        $dbSize = (float) DB::val('SELECT COALESCE(SUM(data_length + index_length),0) FROM information_schema.TABLES WHERE table_schema = DATABASE()');
        $cron   = (string) Settings::get('cron_last_run', '');
        $checks = [
            ['PHP version', PHP_VERSION, version_compare(PHP_VERSION, '8.1', '>=')],
            ['MySQL / MariaDB', (string) DB::val('SELECT VERSION()'), true],
            ['Database version', 'v' . Settings::get('db_version', '1'), true],
            ['Database size', number_format($dbSize / 1048576, 1) . ' MB', true],
            ['HTTPS', \App\Http::isHttps() ? 'On' : 'Off — enable AutoSSL in cPanel', \App\Http::isHttps()],
            ['Cron job', $cron ? 'Last run ' . fmt_date($cron, true) . ' UTC' : 'Never ran — add it in cPanel → Cron Jobs', $cron !== '' && strtotime($cron . ' UTC') > time() - 600],
            ['storage/ writable', is_writable(APP_ROOT . '/storage') ? 'Yes' : 'No', is_writable(APP_ROOT . '/storage')],
            ['uploads/ writable', is_writable(APP_ROOT . '/uploads') ? 'Yes' : 'No', is_writable(APP_ROOT . '/uploads')],
            ['Install folder removed', is_dir(APP_ROOT . '/install') ? 'No — delete /install in File Manager' : 'Yes', !is_dir(APP_ROOT . '/install')],
            ['sodium (encryption)', extension_loaded('sodium') ? 'Loaded' : 'Missing', extension_loaded('sodium')],
            ['curl', extension_loaded('curl') ? 'Loaded' : 'Missing', extension_loaded('curl')],
            ['GD / image support', function_exists('getimagesize') ? 'OK' : 'Missing', function_exists('getimagesize')],
            ['Max upload size', (string) ini_get('upload_max_filesize'), true],
            ['Memory limit', (string) ini_get('memory_limit'), true],
            ['Payments enabled', implode(', ', array_keys(\App\Payments\Gateway::enabled())) ?: 'None', (bool) \App\Payments\Gateway::enabled()],
            ['Activation mode', Settings::get('prov_mode') === 'live' ? 'MegaOTT live' : 'Manual', true],
            ['Debug mode', DEBUG ? 'On — turn off in app/config.php' : 'Off', !DEBUG],
        ];
        $counts = [];
        foreach (['users', 'orders', 'subscriptions', 'jobs', 'visits', 'pages', 'media', 'coupons', 'posts', 'messages', 'audit'] as $t) {
            $counts[$t] = (int) DB::val("SELECT COUNT(*) FROM `$t`");
        }
        Admin::render('system', 'system', ['checks' => $checks, 'counts' => $counts, 'logs' => self::logTail()]);
    }

    private static function logTail(): array
    {
        $out = [];
        foreach (glob(APP_ROOT . '/storage/logs/*.log') ?: [] as $f) {
            $lines = @file($f, FILE_IGNORE_NEW_LINES) ?: [];
            $out[basename($f)] = array_slice($lines, -15);
        }
        return $out;
    }
}
