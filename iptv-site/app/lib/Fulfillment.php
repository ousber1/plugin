<?php
declare(strict_types=1);

namespace App;

/**
 * Provisioning queue (MegaOTT or manual).
 *  - One job per paid order (UNIQUE idem_key + MySQL GET_LOCK) → duplicate webhooks are harmless.
 *  - Jobs are claimed with a conditional UPDATE; the step is saved before any remote write.
 *  - Create: the username is chosen and saved first, so a lost response is reconciled with
 *    GET /subscriptions/by-username (200 = adopt, 404 = safe to send again).
 *  - Renew: expiry read before and after /extend; a lost response is reconciled by comparing them.
 *  - Permanent errors (bad token, unmapped package, validation) go straight to staff review.
 */
final class Fulfillment
{
    private const MAX_ATTEMPTS = 5;

    public static function enqueue(array $order): void
    {
        if (($order['purpose'] ?? '') === 'gift') {
            return; // gift purchases issue a code instead (Gifts::issue)
        }
        $lock = 'ord_' . $order['id'];
        if ((string) DB::val('SELECT GET_LOCK(?, 10)', [$lock]) !== '1') {
            return;
        }
        try {
            if (DB::val('SELECT id FROM jobs WHERE idem_key = ?', ['order:' . $order['id']])) {
                return;
            }
            $snap = json_decode($order['plan_snapshot'], true);
            if ($order['purpose'] === 'renew') {
                $subId = (int) $order['subscription_id'];
                $sub   = DB::one('SELECT * FROM subscriptions WHERE id = ? AND user_id = ?', [$subId, $order['user_id']]);
                $type  = 'renew';
            } else {
                $subId = DB::insert('subscriptions', [
                    'user_id' => $order['user_id'], 'nickname' => $snap['nickname'] ?: 'Account ' . ((int) DB::val('SELECT COUNT(*) FROM subscriptions WHERE user_id = ?', [$order['user_id']]) + 1),
                    'status' => 'pending', 'plan_name' => $snap['name'], 'provider' => 'manual', 'created_at' => now(), 'updated_at' => now(),
                ]);
                DB::update('orders', ['subscription_id' => $subId], 'id = ?', [$order['id']]);
                $sub  = ['id' => $subId];
                $type = 'create';
            }
            $jobId = DB::insert('jobs', [
                'idem_key' => 'order:' . $order['id'], 'type' => $type, 'state' => 'pending', 'order_id' => $order['id'],
                'subscription_id' => $subId, 'payload' => json_encode(['months' => (int) $snap['months'], 'package' => (string) $snap['package_id'], 'connections' => (int) $snap['connections'], 'plan' => $snap['name']]),
                'next_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
            if (!$sub) {
                self::review($jobId, 'Renewal target does not belong to the paying customer.');
            }
        } finally {
            DB::val('SELECT RELEASE_LOCK(?)', [$lock]);
        }
        if (!empty($jobId) && $sub) {
            self::run($jobId); // Try immediately; cron retries if needed.
        }
    }

    public static function processQueue(int $limit = 10): int
    {
        // Jobs stuck while sending (worker died) are reconciled, never replayed blindly.
        foreach (DB::all("SELECT * FROM jobs WHERE state = 'working' AND locked_at < ?", [gmdate('Y-m-d H:i:s', time() - 600)]) as $j) {
            $step = $j['step'] === 'send' ? ($j['type'] === 'create' ? 'reconcile_create' : 'reconcile') : $j['step'];
            DB::update('jobs', ['state' => 'pending', 'step' => $step, 'locked_at' => null], 'id = ?', [$j['id']]);
        }
        $n = 0;
        foreach (DB::all("SELECT id FROM jobs WHERE state = 'pending' AND next_at <= ? ORDER BY id LIMIT " . max(1, $limit), [now()]) as $j) {
            $n += self::run((int) $j['id']) ? 1 : 0;
        }
        return $n;
    }

    public static function run(int $id): bool
    {
        if (DB::update('jobs', ['state' => 'working', 'locked_at' => now(), 'attempts' => DB::val('SELECT attempts FROM jobs WHERE id = ?', [$id]) + 1], "id = ? AND state = 'pending'", [$id]) !== 1) {
            return false;
        }
        $job = DB::one('SELECT * FROM jobs WHERE id = ?', [$id]);
        $sub = DB::one('SELECT * FROM subscriptions WHERE id = ?', [$job['subscription_id']]);
        try {
            if (!MegaOtt::live()) {
                self::review($id, 'Manual provisioning: create or extend the line in your panel, then complete this job.', false);
            } elseif (!$sub || !in_array($sub['provider'], ['megaott', 'manual'], true)) {
                self::review($id, 'Subscription missing or created on another panel.');
            } elseif ($job['type'] === 'create') {
                self::create($job, $sub);
            } else {
                self::renew($job, $sub);
            }
        } catch (\Throwable $e) {
            self::review($id, 'Unexpected error: ' . Log::redact($e->getMessage()));
        }
        return true;
    }

    private static function payload(array $job): array
    {
        return json_decode((string) $job['payload'], true) ?: [];
    }

    private static function step(int $id, string $step, array $extra = []): void
    {
        DB::update('jobs', array_merge(['step' => $step, 'updated_at' => now()], $extra), 'id = ?', [$id]);
    }

    public static function review(int $id, string $reason, bool $flagSub = true): void
    {
        DB::update('jobs', ['state' => 'needs_review', 'review_reason' => mb_substr($reason, 0, 255), 'locked_at' => null, 'updated_at' => now()], 'id = ?', [$id]);
        if ($flagSub) {
            $job = DB::one('SELECT subscription_id, type FROM jobs WHERE id = ?', [$id]);
            if ($job && $job['type'] === 'create') {
                DB::update('subscriptions', ['status' => 'review', 'updated_at' => now()], "id = ? AND status = 'pending'", [$job['subscription_id']]);
            }
        }
        Log::info("Job #$id needs review: $reason");
    }

    private static function retry(array $job, array $r, string $step): void
    {
        if ($r['permanent'] ?? false) {
            self::review((int) $job['id'], 'Needs attention: ' . $r['error']);
            return;
        }
        if ((int) $job['attempts'] >= self::MAX_ATTEMPTS) {
            self::review((int) $job['id'], 'Gave up after ' . $job['attempts'] . ' attempts: ' . $r['error']);
            return;
        }
        DB::update('jobs', ['state' => 'pending', 'step' => $step, 'locked_at' => null, 'last_error' => mb_substr($r['error'], 0, 500), 'next_at' => gmdate('Y-m-d H:i:s', time() + min(3600, 60 * (2 ** (int) $job['attempts']))), 'updated_at' => now()], 'id = ?', [$job['id']]);
    }

    private static function adopt(array $sub, array $data): void
    {
        DB::update('subscriptions', [
            'provider' => 'megaott', 'provider_id' => (string) $data['id'],
            'credentials' => Crypt::encrypt((string) json_encode(MegaOtt::creds($data))),
            'max_connections' => isset($data['max_connections']) ? (int) $data['max_connections'] : null, 'updated_at' => now(),
        ], 'id = ?', [$sub['id']]);
    }

    private static function create(array $job, array $sub): void
    {
        $p = self::payload($job);
        if ($job['step'] === 'reconcile_create') {
            $f = MegaOtt::call('GET', '/subscriptions/by-username', ['username' => $p['username'] ?? '']);
            if ($f['outcome'] === 'success' && !empty($f['data']['id'])) {
                self::adopt($sub, $f['data']);
                $job['step'] = 'verify';
            } elseif ($f['code'] === 404) {
                $job['step'] = 'start'; // Not created: safe to send again.
            } else {
                self::review((int) $job['id'], 'Could not confirm whether the line was created: ' . $f['error']);
                return;
            }
        }
        if ($job['step'] === 'start') {
            $sub = DB::one('SELECT * FROM subscriptions WHERE id = ?', [$sub['id']]);
            if (!empty($sub['provider_id'])) {
                $job['step'] = 'verify'; // Already created earlier — never create twice.
            } else {
                if (!ctype_digit((string) ($p['package'] ?? ''))) {
                    self::review((int) $job['id'], 'This plan has no MegaOTT package ID (Admin → Plans).');
                    return;
                }
                if (empty($p['username'])) {
                    $p['username'] = strtolower(random_code(10));
                    self::step((int) $job['id'], 'start', ['payload' => json_encode($p)]);
                }
                self::step((int) $job['id'], 'send');
                $r = MegaOtt::call('POST', '/subscriptions', [
                    'type' => 'm3u', 'username' => $p['username'], 'package_id' => (int) $p['package'],
                    'max_connections' => max(1, (int) ($p['connections'] ?? 1)), 'forced_country' => (string) setting('megaott_country', 'ALL') ?: 'ALL',
                    'adult' => setting('megaott_adult') === '1' ? 1 : 0, 'whatsapp_telegram' => (string) setting('megaott_contact'),
                    'enable_vpn' => 0, 'paid' => 1, 'note' => 'site-sub-' . $sub['id'],
                ]);
                if ($r['outcome'] === 'success' && !empty($r['data']['id'])) {
                    self::adopt($sub, $r['data']);
                    $job['step'] = 'verify';
                } elseif ($r['outcome'] === 'ambiguous') {
                    DB::update('jobs', ['state' => 'pending', 'step' => 'reconcile_create', 'locked_at' => null, 'next_at' => gmdate('Y-m-d H:i:s', time() + 30), 'last_error' => mb_substr($r['error'], 0, 500)], 'id = ?', [$job['id']]);
                    return;
                } else {
                    self::retry($job, $r, 'start');
                    return;
                }
            }
        }
        $sub = DB::one('SELECT * FROM subscriptions WHERE id = ?', [$sub['id']]);
        $g   = MegaOtt::call('GET', '/subscriptions/' . (int) $sub['provider_id']);
        $exp = MegaOtt::expiry($g['data']['expiring_at'] ?? null);
        if ($g['outcome'] !== 'success' || $exp === '') {
            self::retry($job, $g + ['error' => $g['error'] ?: 'No expiry in lookup'], 'verify');
            return;
        }
        self::complete($job, $sub, $exp);
    }

    private static function renew(array $job, array $sub): void
    {
        $p = self::payload($job);
        if (empty($sub['provider_id']) || !ctype_digit((string) $sub['provider_id'])) {
            self::review((int) $job['id'], 'Subscription has no MegaOTT id; extend it manually.');
            return;
        }
        if ((int) $sub['user_id'] !== (int) DB::val('SELECT user_id FROM orders WHERE id = ?', [$job['order_id']])) {
            self::review((int) $job['id'], 'Ownership changed since purchase.');
            return;
        }
        $path = '/subscriptions/' . (int) $sub['provider_id'];
        if ($job['step'] === 'start') {
            $before = MegaOtt::call('GET', $path);
            $pre    = MegaOtt::expiry($before['data']['expiring_at'] ?? null);
            if ($before['outcome'] !== 'success' || $pre === '') {
                self::retry($job, $before, 'start');
                return;
            }
            if (!ctype_digit((string) ($p['package'] ?? ''))) {
                self::review((int) $job['id'], 'This plan has no MegaOTT package ID (Admin → Plans).');
                return;
            }
            self::step((int) $job['id'], 'send', ['pre_expiry' => $pre]);
            $job['pre_expiry'] = $pre;
            $r = MegaOtt::call('POST', $path . '/extend', ['package_id' => (int) $p['package'], 'paid' => 1]);
            if ($r['outcome'] === 'failed') {
                self::retry($job, $r, 'start');
                return;
            }
            $job['step'] = $r['outcome'] === 'success' ? 'verify' : 'reconcile';
        }
        $after = MegaOtt::call('GET', $path);
        $exp   = MegaOtt::expiry($after['data']['expiring_at'] ?? null);
        if ($after['outcome'] !== 'success' || $exp === '') {
            self::retry($job, $after, $job['step']);
            return;
        }
        if ($job['pre_expiry'] && $exp > $job['pre_expiry']) {
            self::complete($job, $sub, $exp);
            return;
        }
        self::review((int) $job['id'], $job['step'] === 'reconcile' ? 'Request timed out and the expiry did not move. Check the panel, then retry.' : 'Panel said success but the expiry did not move.');
    }

    public static function complete(array $job, array $sub, string $expiry, int $actor = 0): void
    {
        $fields = ['status' => strtotime($expiry . ' 23:59:59 UTC') < time() ? 'expired' : 'active', 'expires_at' => $expiry . ' 23:59:59', 'updated_at' => now()];
        if (empty($sub['activated_at'])) {
            $fields['activated_at'] = now();
        }
        $p = self::payload($job);
        if (!empty($p['plan'])) {
            $fields['plan_name'] = $p['plan'];
        }
        DB::update('subscriptions', $fields, 'id = ?', [$sub['id']]);
        DB::update('jobs', ['state' => 'succeeded', 'step' => 'done', 'locked_at' => null, 'last_error' => '', 'review_reason' => '', 'updated_at' => now()], 'id = ?', [$job['id']]);
        Audit::log('job_succeeded', 'job#' . $job['id'], ['expiry' => $expiry], $actor);
        Notify::user((int) $sub['user_id'], $job['type'] === 'create' ? 'Your subscription is active' : 'Your subscription was extended', 'Your account "' . $sub['nickname'] . '" is active until ' . fmt_date($expiry . ' 00:00:00') . '. Player details are in your dashboard.', 'job:' . $job['id']);
    }

    /** Staff completes a job after doing the work in the panel. */
    public static function manualComplete(int $jobId, array $f, string $reason): bool|string
    {
        $job = DB::one('SELECT * FROM jobs WHERE id = ?', [$jobId]);
        if (!$job || $job['state'] === 'succeeded') {
            return 'Job not found or already completed.';
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $f['expiry'] ?? '')) {
            return 'Enter the confirmed expiry date.';
        }
        if (trim($reason) === '') {
            return 'A reason is required.';
        }
        $sub   = DB::one('SELECT * FROM subscriptions WHERE id = ?', [$job['subscription_id']]);
        $creds = array_filter(['server' => $f['server'] ?? '', 'username' => $f['username'] ?? '', 'password' => $f['password'] ?? '', 'm3u' => $f['m3u'] ?? ''], static fn($v) => $v !== '');
        if ($creds) {
            $old = json_decode(Crypt::decrypt((string) $sub['credentials']), true) ?: [];
            DB::update('subscriptions', ['credentials' => Crypt::encrypt((string) json_encode(array_merge($old, $creds)))], 'id = ?', [$sub['id']]);
        }
        $upd = [];
        if (!empty($f['provider_id'])) {
            $upd['provider_id'] = preg_replace('/[^0-9]/', '', $f['provider_id']);
            $upd['provider']    = 'megaott';
        }
        if (($f['connections'] ?? '') !== '') {
            $upd['max_connections'] = max(1, (int) $f['connections']);
        }
        if ($upd) {
            DB::update('subscriptions', $upd, 'id = ?', [$sub['id']]);
        }
        Audit::log('manual_completion', 'job#' . $jobId, ['reason' => $reason, 'fields' => array_keys($creds)]);
        self::complete($job, DB::one('SELECT * FROM subscriptions WHERE id = ?', [$sub['id']]), $f['expiry'], (int) Auth::id());
        return true;
    }

    public static function retryJob(int $jobId): void
    {
        $job  = DB::one('SELECT * FROM jobs WHERE id = ?', [$jobId]);
        if (!$job || !in_array($job['state'], ['needs_review', 'failed'], true)) {
            return;
        }
        $step = $job['type'] === 'create' ? (json_decode((string) $job['payload'], true)['username'] ?? '' ? 'reconcile_create' : 'start') : 'start';
        DB::update('jobs', ['state' => 'pending', 'step' => $step, 'attempts' => 0, 'next_at' => now(), 'review_reason' => ''], 'id = ?', [$jobId]);
        DB::update('subscriptions', ['status' => 'pending'], "id = ? AND status = 'review'", [$job['subscription_id']]);
        Audit::log('job_retry', 'job#' . $jobId);
        self::run($jobId);
    }
}
