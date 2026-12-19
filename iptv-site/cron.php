<?php
/**
 * Scheduled tasks. In cPanel → Cron Jobs, add (every minute):
 *   php /home/USER/public_html/cron.php >/dev/null 2>&1
 * or, if CLI PHP is unavailable:  curl -s "https://your-site/cron.php?key=CRON_KEY" >/dev/null
 */
declare(strict_types=1);

define('APP_ROOT', __DIR__);
define('APP', true);

if (!is_file(APP_ROOT . '/app/config.php')) {
    exit;
}
require APP_ROOT . '/app/bootstrap.php';

if (PHP_SAPI !== 'cli' && !hash_equals((string) (CONFIG['cron_key'] ?? ''), (string) ($_GET['key'] ?? ''))) {
    http_response_code(403);
    exit('Forbidden');
}

use App\{DB, Fulfillment, Notify};

$lockFile = APP_ROOT . '/storage/cron.lock';
$fp       = fopen($lockFile, 'c');
if (!$fp || !flock($fp, LOCK_EX | LOCK_NB)) {
    exit; // Previous run still working.
}

// 1. Provisioning queue (retries, reconciliation).
$processed = Fulfillment::processQueue(20);

// 2. Expire unpaid gateway orders after 48 hours.
DB::q("UPDATE orders SET status = 'expired', updated_at = ? WHERE status = 'pending' AND created_at < ?", [now(), gmdate('Y-m-d H:i:s', time() - 172800)]);

// 3. Mark ended subscriptions as expired.
DB::q("UPDATE subscriptions SET status = 'expired', updated_at = ? WHERE status = 'active' AND expires_at < ?", [now(), now()]);

// 4. Expiry reminders (once per account / expiry / offset).
foreach (array_filter(array_map('intval', explode(',', (string) setting('reminder_days', '7,3,1')))) as $days) {
    $day = gmdate('Y-m-d', time() + $days * 86400);
    foreach (DB::all("SELECT * FROM subscriptions WHERE status = 'active' AND DATE(expires_at) = ?", [$day]) as $s) {
        Notify::user((int) $s['user_id'], "Your subscription expires in $days day(s)", 'Your account "' . $s['nickname'] . '" expires on ' . fmt_date($s['expires_at']) . '. Plans never renew automatically — renew from your dashboard to keep watching.', 'exp:' . $s['id'] . ':' . $day . ':' . $days);
    }
}

App\Settings::set(['cron_last_run' => now()]);

// 5. Analytics retention.
App\Analytics::purge();

// 6. SEO housekeeping: send queued URLs to IndexNow, check a few external links,
//    and run a full SEO audit once a week (results appear in Admin → SEO).
foreach ([
    'indexnow' => static fn() => App\SearchEngines::flushQueue(),
    'links'    => static fn() => App\Controllers\AdminSeo::checkExternal(5),
    'audit'    => static function () {
        if (strtotime((string) setting('seo_audit_auto', '1970-01-01') . ' UTC') < time() - 7 * 86400) {
            App\Settings::set(['seo_audit_auto' => now()]);
            App\SeoTools::audit();
        }
    },
] as $task => $fn) {
    try {
        $fn();
    } catch (Throwable $e) {
        App\Log::error('Cron ' . $task . ': ' . $e->getMessage());
    }
}

flock($fp, LOCK_UN);
if (PHP_SAPI === 'cli') {
    echo "ok, jobs processed: $processed\n";
}
