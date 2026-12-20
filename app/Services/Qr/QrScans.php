<?php
declare(strict_types=1);

namespace App\Services\Qr;

use App\Core\Config;
use App\Core\Database;
use App\Core\Request;

/**
 * Point public des QR dynamiques (/q/{code}) et statistiques de scans.
 *
 * Vie privée : aucune adresse IP n'est enregistrée. Le visiteur est représenté par une empreinte
 * sha256(sel du jour + IP + navigateur), non réversible et qui change chaque jour : elle permet de
 * compter les visiteurs uniques d'une journée, rien de plus. Pas d'empreinte d'appareil, pas de cookie.
 * Pays / ville uniquement s'ils sont fournis par un en-tête de proxy fiable activé dans les réglages.
 * Les robots d'aperçu de liens (WhatsApp, Facebook…) sont enregistrés comme « bot » et exclus des totaux.
 */
final class QrScans
{
    private static function db(): Database
    {
        return Database::instance();
    }

    // ------------------------------------------------------------------ point public

    /** Limitation par adresse (compteur par minute). true = autorisé. */
    public static function allow(string $kind = 'scan', ?int $limit = null): bool
    {
        $limit ??= (int) QrSettings::num('rate_limit_per_minute');
        $bucket = hash('sha256', $kind . '|' . Request::ip() . '|' . date('Y-m-d') . '|' . Config::get('app.key', 'hoc'));
        $minute = date('Y-m-d H:i:00');
        $db = self::db();
        try {
            $db->query('INSERT INTO qr_code_rate_limits (bucket, minute_at, hits) VALUES (?, ?, 1) ON DUPLICATE KEY UPDATE hits = hits + 1', [$bucket, $minute]);
            if (random_int(1, 100) === 1) {
                $db->query('DELETE FROM qr_code_rate_limits WHERE minute_at < (NOW() - INTERVAL 15 MINUTE)');
            }
            $window = $kind === 'password' ? 10 : 1;
            $hits = (int) $db->fetchColumn('SELECT COALESCE(SUM(hits), 0) FROM qr_code_rate_limits WHERE bucket = ? AND minute_at > (NOW() - INTERVAL ' . $window . ' MINUTE)', [$bucket]);
            return $hits <= $limit;
        } catch (\Throwable) {
            return true;
        }
    }

    /**
     * Résout un scan. Renvoie state : redirect | not_found | inactive | expired | not_started | password | rate_limited,
     * avec url (redirect) et qr (pour l'écran d'information).
     * @param ?bool $passwordOk null = pas de saisie ; true/false = résultat de la saisie du mot de passe
     */
    public static function handle(string $code, ?bool $passwordOk = null): array
    {
        if (!preg_match('/^[A-Za-z0-9]{6,16}$/', $code)) {
            return ['state' => 'not_found'];
        }
        if (!self::allow()) {
            return ['state' => 'rate_limited'];
        }
        $q = self::db()->fetch("SELECT id, number, name, qr_type, mode, destination, is_active, status, starts_at, expires_at, password_hash, campaign_id
            FROM qr_codes WHERE short_code = ? AND mode = 'dynamic'", [$code]);
        if (!$q) {
            return ['state' => 'not_found'];
        }
        $camp = $q['campaign_id'] ? self::db()->fetch('SELECT is_active, starts_on, ends_on FROM qr_code_campaigns WHERE id = ?', [$q['campaign_id']]) : null;
        $now = time();
        $state = 'redirect';
        if (!(int) $q['is_active'] || $q['status'] === 'archived' || ($camp && !(int) $camp['is_active'])) {
            $state = 'inactive';
        } elseif (($q['expires_at'] && strtotime((string) $q['expires_at']) <= $now) || ($camp && $camp['ends_on'] && strtotime($camp['ends_on'] . ' 23:59:59') < $now)) {
            $state = 'expired';
        } elseif (($q['starts_at'] && strtotime((string) $q['starts_at']) > $now) || ($camp && $camp['starts_on'] && strtotime((string) $camp['starts_on']) > $now)) {
            $state = 'not_started';
        } elseif ($q['password_hash']) {
            if ($passwordOk === null) {
                $state = 'password';
            } elseif ($passwordOk === false) {
                $state = 'password_failed';
            }
        }
        if (!$q['destination'] && $state === 'redirect') {
            $state = 'inactive';
        }
        // Le formulaire de mot de passe n'est pas un scan : seul l'affichage initial et le résultat sont comptés
        self::record($q, match ($state) {
            'redirect' => 'redirected',
            'password' => 'password',
            'password_failed' => 'password_failed',
            default => $state,
        });
        return ['state' => $state === 'password_failed' ? 'password' : $state, 'failed' => $state === 'password_failed',
            'url' => $state === 'redirect' ? (string) $q['destination'] : null, 'qr' => $q];
    }

    public static function checkPassword(string $code, string $password): bool
    {
        if (!self::allow('password', 10)) {
            return false;
        }
        $h = self::db()->fetchColumn("SELECT password_hash FROM qr_codes WHERE short_code = ? AND mode = 'dynamic'", [$code]);
        return $h && password_verify($password, (string) $h);
    }

    public static function device(string $ua): array
    {
        $device = 'other';
        if ($ua === '' || preg_match('/bot|crawl|spider|preview|facebookexternalhit|WhatsApp|Slackbot|TelegramBot|Discordbot|LinkedInBot|SkypeUriPreview|curl|wget|python-requests|Go-http/i', $ua)) {
            $device = 'bot';
        } elseif (preg_match('/iPad|Tablet|Android(?!.*Mobile)/i', $ua)) {
            $device = 'tablet';
        } elseif (preg_match('/Mobi|iPhone|iPod|Android/i', $ua)) {
            $device = 'mobile';
        } elseif (preg_match('/Windows|Macintosh|X11|CrOS|Linux/i', $ua)) {
            $device = 'desktop';
        }
        $os = match (true) {
            (bool) preg_match('/iPhone|iPad|iPod|iOS/i', $ua) => 'iOS',
            (bool) preg_match('/Android/i', $ua) => 'Android',
            (bool) preg_match('/Windows/i', $ua) => 'Windows',
            (bool) preg_match('/CrOS/i', $ua) => 'ChromeOS',
            (bool) preg_match('/Macintosh|Mac OS X/i', $ua) => 'macOS',
            (bool) preg_match('/Linux/i', $ua) => 'Linux',
            default => null,
        };
        $browser = match (true) {
            (bool) preg_match('/SamsungBrowser/i', $ua) => 'Samsung',
            (bool) preg_match('/Edg\//i', $ua) => 'Edge',
            (bool) preg_match('/OPR\/|Opera/i', $ua) => 'Opera',
            (bool) preg_match('/Firefox|FxiOS/i', $ua) => 'Firefox',
            (bool) preg_match('/Chrome|CriOS/i', $ua) => 'Chrome',
            (bool) preg_match('/Safari/i', $ua) => 'Safari',
            default => null,
        };
        return [$device, $os, $browser];
    }

    private static function record(array $q, string $outcome): void
    {
        $ua = mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 500);
        [$device, $os, $browser] = self::device($ua);
        $ref = (string) ($_SERVER['HTTP_REFERER'] ?? '');
        $refHost = $ref !== '' ? mb_substr(strtolower((string) parse_url($ref, PHP_URL_HOST)), 0, 190) : null;
        $country = null;
        $city = null;
        if (QrSettings::get('trust_country_header') === '1') {
            $c = strtoupper((string) ($_SERVER['HTTP_CF_IPCOUNTRY'] ?? $_SERVER['HTTP_X_COUNTRY_CODE'] ?? ''));
            $country = preg_match('/^[A-Z]{2}$/', $c) && !in_array($c, ['XX', 'T1'], true) ? $c : null;
            $ct = trim((string) ($_SERVER['HTTP_CF_IPCITY'] ?? ''));
            $city = $ct !== '' ? mb_substr($ct, 0, 80) : null;
        }
        $day = date('Y-m-d');
        $hash = hash('sha256', $day . '|' . Config::get('app.key', 'hoc') . '|' . Request::ip() . '|' . $ua);
        try {
            self::db()->insert('qr_code_scans', ['qr_id' => $q['id'], 'campaign_id' => $q['campaign_id'], 'scan_date' => $day, 'outcome' => $outcome,
                'device' => $device, 'os' => $os, 'browser' => $browser, 'referrer_host' => $refHost ?: null, 'country' => $country, 'city' => $city, 'visitor_hash' => $hash]);
            if ($outcome === 'redirected' && $device !== 'bot') {
                self::db()->query('UPDATE qr_codes SET scan_count = scan_count + 1, last_scan_at = NOW() WHERE id = ?', [$q['id']]);
            }
        } catch (\Throwable) {
        }
    }

    // ------------------------------------------------------------------ statistiques

    /**
     * @param array $scope ['qr_id' => int] | ['campaign_id' => int] | [] (tous) ; $from/$to au format Y-m-d
     */
    public static function stats(array $scope, string $from, string $to): array
    {
        $w = ["s.scan_date BETWEEN ? AND ?"];
        $p = [$from, $to];
        if (!empty($scope['qr_id'])) {
            $w[] = 's.qr_id = ?';
            $p[] = (int) $scope['qr_id'];
        } elseif (!empty($scope['campaign_id'])) {
            $w[] = 's.campaign_id = ?';
            $p[] = (int) $scope['campaign_id'];
        } elseif (!empty($scope['customer_id'])) {
            $w[] = 's.qr_id IN (SELECT id FROM qr_codes WHERE customer_id = ?)';
            $p[] = (int) $scope['customer_id'];
        }
        $where = implode(' AND ', $w);
        $ok = $where . " AND s.outcome = 'redirected' AND s.device <> 'bot'";
        $db = self::db();
        $tot = $db->fetch("SELECT COUNT(*) AS scans, COUNT(DISTINCT s.scan_date, s.visitor_hash) AS uniques FROM qr_code_scans s WHERE $ok", $p);
        $daily = [];
        foreach ($db->fetchAll("SELECT s.scan_date AS d, COUNT(*) AS n, COUNT(DISTINCT s.visitor_hash) AS u FROM qr_code_scans s WHERE $ok GROUP BY s.scan_date", $p) as $r) {
            $daily[$r['d']] = ['n' => (int) $r['n'], 'u' => (int) $r['u']];
        }
        $series = [];
        for ($d = strtotime($from); $d <= strtotime($to); $d += 86400) {
            $k = date('Y-m-d', $d);
            $series[] = ['date' => $k, 'scans' => $daily[$k]['n'] ?? 0, 'uniques' => $daily[$k]['u'] ?? 0];
        }
        $monthly = $db->fetchAll("SELECT DATE_FORMAT(s.scan_date, '%Y-%m') AS m, COUNT(*) AS n FROM qr_code_scans s WHERE $ok GROUP BY m ORDER BY m", $p);
        $group = static fn(string $col) => $db->fetchAll("SELECT COALESCE(s.$col, '—') AS k, COUNT(*) AS n FROM qr_code_scans s WHERE $ok GROUP BY k ORDER BY n DESC LIMIT 10", $p);
        $outcomes = $db->fetchAll("SELECT s.outcome AS k, COUNT(*) AS n FROM qr_code_scans s WHERE $where AND s.device <> 'bot' GROUP BY s.outcome", $p);
        $bots = (int) $db->fetchColumn("SELECT COUNT(*) FROM qr_code_scans s WHERE $where AND s.device = 'bot'", $p);
        return ['scans' => (int) $tot['scans'], 'uniques' => (int) $tot['uniques'], 'series' => $series, 'monthly' => $monthly,
            'devices' => $group('device'), 'os' => $group('os'), 'browsers' => $group('browser'), 'referrers' => $group('referrer_host'),
            'countries' => $group('country'), 'outcomes' => $outcomes, 'bots' => $bots, 'from' => $from, 'to' => $to];
    }

    /** Classement des QR les plus scannés sur la période. */
    public static function top(string $from, string $to, int $limit = 10, ?int $campaignId = null): array
    {
        $p = [$from, $to];
        $extra = '';
        if ($campaignId) {
            $extra = ' AND s.campaign_id = ?';
            $p[] = $campaignId;
        }
        return self::db()->fetchAll("SELECT q.id, q.number, q.name, q.qr_type, COUNT(*) AS scans, COUNT(DISTINCT s.scan_date, s.visitor_hash) AS uniques
            FROM qr_code_scans s JOIN qr_codes q ON q.id = s.qr_id
            WHERE s.scan_date BETWEEN ? AND ? AND s.outcome = 'redirected' AND s.device <> 'bot'$extra
            GROUP BY q.id ORDER BY scans DESC LIMIT " . (int) $limit, $p);
    }

    public static function campaignComparison(string $from, string $to): array
    {
        return self::db()->fetchAll("SELECT c.id, c.number, c.name, c.is_active, COUNT(DISTINCT q.id) AS codes,
                (SELECT COUNT(*) FROM qr_code_scans s WHERE s.campaign_id = c.id AND s.scan_date BETWEEN ? AND ? AND s.outcome = 'redirected' AND s.device <> 'bot') AS scans,
                (SELECT COUNT(DISTINCT s.scan_date, s.visitor_hash) FROM qr_code_scans s WHERE s.campaign_id = c.id AND s.scan_date BETWEEN ? AND ? AND s.outcome = 'redirected' AND s.device <> 'bot') AS uniques
            FROM qr_code_campaigns c LEFT JOIN qr_codes q ON q.campaign_id = c.id AND q.status <> 'archived'
            GROUP BY c.id ORDER BY scans DESC, c.id DESC LIMIT 50", [$from, $to, $from, $to]);
    }

    /** Purge des scans au-delà de la durée de conservation (tâche planifiée). */
    public static function purge(): string
    {
        $days = (int) QrSettings::num('scan_retention_days');
        $n = self::db()->query('DELETE FROM qr_code_scans WHERE scan_date < (CURDATE() - INTERVAL ' . max(30, $days) . ' DAY)')->rowCount();
        self::db()->query('DELETE FROM qr_code_rate_limits WHERE minute_at < (NOW() - INTERVAL 15 MINUTE)');
        return $n . ' scan(s) supprimé(s)';
    }
}
