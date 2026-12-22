<?php
declare(strict_types=1);

namespace App\Services\Nfc;

use App\Core\Config;
use App\Core\Database;
use App\Core\Request;
use App\Core\Settings;
use App\Services\Qr\QrScans;

/**
 * Statistiques des profils hébergés : visites, téléchargements vCard, clics sur les boutons.
 *
 * Respect de la vie privée : aucune adresse IP stockée (condensat journalier non réversible, impossible de
 * suivre un visiteur d'un jour à l'autre), aucun cookie, robots d'aperçu enregistrés mais exclus des chiffres.
 * Source : la puce et le QR imprimé contiennent la même URL — une visite ne peut PAS être attribuée à un
 * toucher NFC plutôt qu'à un scan QR ou à un lien partagé ; seul le référent (quand il existe) est affiché.
 */
final class NfcAnalytics
{
    private static function db(): Database
    {
        return Database::instance();
    }

    public static function record(int $profileId, string $event, ?string $buttonKind = null, ?int $buttonId = null): void
    {
        $ua = mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 500);
        [$device] = QrScans::device($ua);
        [, $os, $browser] = QrScans::device($ua);
        $ref = (string) ($_SERVER['HTTP_REFERER'] ?? '');
        $host = $ref !== '' ? strtolower((string) parse_url($ref, PHP_URL_HOST)) : '';
        $own = strtolower((string) parse_url(NfcSetup::publicBase(), PHP_URL_HOST));
        $day = date('Y-m-d');
        try {
            self::db()->insert('nfc_profile_analytics', ['profile_id' => $profileId, 'event' => $event, 'button_kind' => $buttonKind, 'button_id' => $buttonId,
                'event_date' => $day, 'device' => in_array($device, ['mobile', 'tablet', 'desktop', 'bot', 'other'], true) ? $device : 'other',
                'os' => $os ? mb_substr((string) $os, 0, 30) : null, 'browser' => $browser ? mb_substr((string) $browser, 0, 30) : null,
                'referrer_host' => $host !== '' && $host !== $own ? mb_substr($host, 0, 190) : null,
                'visitor_hash' => hash('sha256', $day . '|' . Config::get('app.key', 'hoc') . '|' . Request::ip() . '|' . $ua)]);
        } catch (\Throwable) {
            // les statistiques ne doivent jamais bloquer l'affichage du profil
        }
    }

    /** @param array $scope ['profile_id' => …] ou ['customer_id' => …] ou [] */
    public static function stats(array $scope, string $from, string $to): array
    {
        $w = ["a.event_date BETWEEN ? AND ?", "a.device <> 'bot'"];
        $p = [$from, $to];
        $join = '';
        if (!empty($scope['profile_id'])) {
            $w[] = 'a.profile_id = ?';
            $p[] = (int) $scope['profile_id'];
        } elseif (!empty($scope['customer_id'])) {
            $join = ' JOIN nfc_digital_profiles pr ON pr.id = a.profile_id';
            $w[] = 'pr.customer_id = ?';
            $p[] = (int) $scope['customer_id'];
        }
        $where = implode(' AND ', $w);
        $db = self::db();
        $tot = $db->fetch("SELECT SUM(a.event = 'visit') AS visits, COUNT(DISTINCT CASE WHEN a.event = 'visit' THEN CONCAT(a.event_date, a.visitor_hash) END) AS uniques,
            SUM(a.event = 'vcard') AS vcards, SUM(a.event = 'click') AS clicks FROM nfc_profile_analytics a$join WHERE $where", $p) ?: [];
        $daily = [];
        for ($d = strtotime($from); $d <= strtotime($to); $d += 86400) {
            $daily[date('Y-m-d', $d)] = ['visits' => 0, 'clicks' => 0];
        }
        foreach ($db->fetchAll("SELECT a.event_date AS d, SUM(a.event = 'visit') AS v, SUM(a.event IN ('click','vcard')) AS c FROM nfc_profile_analytics a$join WHERE $where GROUP BY a.event_date", $p) as $r) {
            $daily[$r['d']] = ['visits' => (int) $r['v'], 'clicks' => (int) $r['c']];
        }
        $by = static fn(string $col, string $ev) => $db->fetchAll("SELECT COALESCE($col, '—') AS k, COUNT(*) AS n FROM nfc_profile_analytics a$join WHERE $where AND a.event $ev
            GROUP BY k ORDER BY n DESC LIMIT 10", $p);
        $buttons = $by('a.button_kind', "IN ('click','vcard')");
        foreach ($buttons as &$b) {
            if ($b['k'] === '—') {
                $b['k'] = 'vcard';
            }
        }
        unset($b);
        $bots = (int) $db->fetchColumn('SELECT COUNT(*) FROM nfc_profile_analytics a' . $join . ' WHERE ' . str_replace("a.device <> 'bot'", "a.device = 'bot'", $where), $p);
        return ['visits' => (int) ($tot['visits'] ?? 0), 'uniques' => (int) ($tot['uniques'] ?? 0), 'vcards' => (int) ($tot['vcards'] ?? 0), 'clicks' => (int) ($tot['clicks'] ?? 0),
            'daily' => $daily, 'devices' => $by('a.device', "= 'visit'"), 'referrers' => $by('a.referrer_host', "= 'visit'"), 'buttons' => $buttons, 'bots' => $bots];
    }

    public static function top(string $from, string $to, int $limit = 10): array
    {
        return self::db()->fetchAll("SELECT p.id, p.number, p.full_name, p.company, p.status, SUM(a.event = 'visit') AS visits, SUM(a.event IN ('click','vcard')) AS actions
            FROM nfc_profile_analytics a JOIN nfc_digital_profiles p ON p.id = a.profile_id WHERE a.event_date BETWEEN ? AND ? AND a.device <> 'bot'
            GROUP BY p.id ORDER BY visits DESC LIMIT " . max(1, $limit), [$from, $to]);
    }

    /** Dernière visite (preuve d'appoint lors du test de toucher en contrôle qualité). */
    public static function lastVisit(int $profileId): ?string
    {
        return self::db()->fetchColumn("SELECT MAX(created_at) FROM nfc_profile_analytics WHERE profile_id = ? AND event = 'visit' AND device <> 'bot'", [$profileId]) ?: null;
    }

    public static function purge(): int
    {
        $days = max(30, (int) Settings::get('nfc_analytics_retention_days', 395));
        return self::db()->query('DELETE FROM nfc_profile_analytics WHERE event_date < CURDATE() - INTERVAL ' . $days . ' DAY')->rowCount();
    }
}
