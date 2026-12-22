<?php
declare(strict_types=1);

namespace App\Services\Nfc;

use App\Core\AuditLog;
use App\Core\Auth;
use App\Core\Database;
use App\Core\DocumentNumber;
use App\Core\Settings;
use App\Services\NotificationService;

/**
 * Profils numériques hébergés (https://card.hocreative.shop/p/{identifiant}).
 * L'URL du profil est celle écrite dans la puce et imprimée en QR : le contenu se modifie librement sans
 * réécrire la puce. Chaque modification crée une version (historique) ; un profil suspendu ou révoqué
 * n'affiche plus aucune donnée publique.
 */
final class NfcProfiles
{
    public const CONTACT_KINDS = ['phone', 'mobile', 'whatsapp', 'email', 'website', 'address', 'map'];
    public const BUTTON_KINDS = ['call', 'whatsapp', 'email', 'website', 'vcard', 'map', 'custom'];
    public const NETWORKS = ['facebook', 'instagram', 'linkedin', 'tiktok', 'x', 'youtube', 'snapchat', 'behance', 'whatsapp', 'pinterest', 'github', 'other'];
    private const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789';

    private static function db(): Database
    {
        return Database::instance();
    }

    public static function newSlug(): string
    {
        $a = self::ALPHABET;
        $n = strlen($a);
        do {
            $s = '';
            for ($i = 0; $i < 16; $i++) {
                $s .= $a[random_int(0, $n - 1)];
            }
        } while (self::db()->fetchColumn('SELECT id FROM nfc_digital_profiles WHERE slug = ?', [$s]));
        return $s;
    }

    public static function url(array $p): string
    {
        return NfcSetup::publicBase() . '/p/' . $p['slug'];
    }

    public static function find(int $id): ?array
    {
        $p = self::db()->fetch('SELECT p.*, COALESCE(NULLIF(c.company_name, \'\'), c.full_name) AS customer_name FROM nfc_digital_profiles p
            JOIN customers c ON c.id = p.customer_id WHERE p.id = ? AND p.deleted_at IS NULL', [$id]);
        return $p ? self::hydrate($p) : null;
    }

    public static function get(int $id): array
    {
        return self::find($id) ?? throw new \DomainException(t('nfc.err.not_found'));
    }

    public static function bySlug(string $slug): ?array
    {
        if (!preg_match('/^[A-Za-z0-9]{16}$/', $slug)) {
            return null;
        }
        $p = self::db()->fetch('SELECT * FROM nfc_digital_profiles WHERE slug = ? AND deleted_at IS NULL', [$slug]);
        return $p ? self::hydrate($p) : null;
    }

    private static function hydrate(array $p): array
    {
        $db = self::db();
        $p['contacts'] = $db->fetchAll('SELECT kind, label, value FROM nfc_profile_contacts WHERE profile_id = ? ORDER BY sort_order, id', [$p['id']]);
        $p['socials'] = $db->fetchAll('SELECT network, url FROM nfc_profile_social_links WHERE profile_id = ? ORDER BY sort_order, id', [$p['id']]);
        $p['buttons'] = $db->fetchAll('SELECT id, kind, label, target FROM nfc_profile_buttons WHERE profile_id = ? AND is_active = 1 ORDER BY sort_order, id', [$p['id']]);
        $p['url'] = self::url($p);
        return $p;
    }

    public static function list(array $f, int $limit = 200): array
    {
        $w = ['p.deleted_at IS NULL'];
        $a = [];
        if (!empty($f['customer_id'])) {
            $w[] = 'p.customer_id = ?';
            $a[] = (int) $f['customer_id'];
        }
        if (!empty($f['status'])) {
            $w[] = 'p.status = ?';
            $a[] = (string) $f['status'];
        }
        if (!empty($f['q'])) {
            $w[] = '(p.full_name LIKE ? OR p.company LIKE ? OR p.number LIKE ? OR c.full_name LIKE ? OR c.company_name LIKE ?)';
            array_push($a, ...array_fill(0, 5, '%' . $f['q'] . '%'));
        }
        return self::db()->fetchAll('SELECT p.*, COALESCE(NULLIF(c.company_name, \'\'), c.full_name) AS customer_name,
                (SELECT COUNT(*) FROM nfc_profile_analytics a WHERE a.profile_id = p.id AND a.event = \'visit\' AND a.device <> \'bot\' AND a.event_date >= CURDATE() - INTERVAL 29 DAY) AS visits_30,
                (SELECT COUNT(*) FROM nfc_chip_assignments u WHERE u.profile_id = p.id AND u.status IN (\'verified\',\'qc_passed\',\'delivered\') AND u.is_demo = 0) AS cards
            FROM nfc_digital_profiles p JOIN customers c ON c.id = p.customer_id WHERE ' . implode(' AND ', $w) . ' ORDER BY p.id DESC LIMIT ' . max(1, $limit), $a);
    }

    /* ================================================================== Validation */

    private static function s(mixed $v, int $max): string
    {
        $s = is_scalar($v) ? trim((string) $v) : '';
        $s = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $s) ?? '';
        return mb_substr($s, 0, $max);
    }

    public static function phone(string $v): ?string
    {
        $d = preg_replace('/[^\d+]/', '', $v) ?? '';
        if (preg_match('/^0([5-7]\d{8})$/', $d, $m)) {
            return '+212' . $m[1];
        }
        if (preg_match('/^\+?(\d{8,15})$/', $d, $m)) {
            return '+' . $m[1];
        }
        return null;
    }

    public static function httpUrl(string $v): ?string
    {
        $v = trim($v);
        if ($v === '') {
            return null;
        }
        if (!preg_match('#^[a-z][a-z0-9+.-]*://#i', $v)) {
            $v = 'https://' . $v;
        }
        $parts = parse_url($v);
        if (!$parts || !in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true) || empty($parts['host']) || !str_contains($parts['host'], '.')
            || filter_var($v, FILTER_VALIDATE_URL) === false || strlen($v) > 500) {
            return null;
        }
        return $v;
    }

    /** Valide et normalise une saisie ; lève une exception avec les erreurs par champ. */
    public static function clean(array $in): array
    {
        $e = [];
        $out = ['full_name' => self::s($in['full_name'] ?? '', 150), 'job_title' => self::s($in['job_title'] ?? '', 150) ?: null,
            'company' => self::s($in['company'] ?? '', 150) ?: null, 'description' => self::s($in['description'] ?? '', 1500) ?: null,
            'language' => ($in['language'] ?? 'fr') === 'ar' ? 'ar' : 'fr',
            'style' => in_array($in['style'] ?? '', ['classic', 'bold', 'minimal'], true) ? $in['style'] : 'classic',
            'theme_color' => preg_match('/^#[0-9a-fA-F]{6}$/', (string) ($in['theme_color'] ?? '')) ? strtolower($in['theme_color']) : '#1f3a93',
            'accent_color' => preg_match('/^#[0-9a-fA-F]{6}$/', (string) ($in['accent_color'] ?? '')) ? strtolower($in['accent_color']) : '#f15a24',
            'show_vcard' => !isset($in['show_vcard']) || !empty($in['show_vcard']) ? 1 : 0, 'noindex' => !isset($in['noindex']) || !empty($in['noindex']) ? 1 : 0];
        if ($out['full_name'] === '') {
            $e['full_name'] = t('nfc.err.required');
        }
        $contacts = [];
        foreach (array_slice(is_array($in['contacts'] ?? null) ? array_values($in['contacts']) : [], 0, 20) as $i => $c) {
            $kind = (string) ($c['kind'] ?? '');
            $raw = self::s($c['value'] ?? '', 500);
            if ($raw === '' || !in_array($kind, self::CONTACT_KINDS, true)) {
                continue;
            }
            $val = match ($kind) {
                'phone', 'mobile', 'whatsapp' => self::phone($raw),
                'email' => filter_var($raw, FILTER_VALIDATE_EMAIL) ? strtolower($raw) : null,
                'website' => self::httpUrl($raw),
                'map' => ($u = self::httpUrl($raw)) && preg_match('#^https://(www\.)?(google\.[a-z.]+/maps|maps\.google\.[a-z.]+|maps\.app\.goo\.gl|goo\.gl/maps)#i', $u) ? $u : null,
                default => $raw,
            };
            if ($val === null) {
                $e['contacts.' . $i] = t('nfc.err.contact_' . $kind);
                continue;
            }
            $contacts[] = ['kind' => $kind, 'label' => self::s($c['label'] ?? '', 80) ?: null, 'value' => $val];
        }
        $socials = [];
        foreach (array_slice(is_array($in['socials'] ?? null) ? array_values($in['socials']) : [], 0, 15) as $i => $s) {
            $net = (string) ($s['network'] ?? '');
            $raw = self::s($s['url'] ?? '', 500);
            if ($raw === '') {
                continue;
            }
            $u = self::httpUrl($raw);
            if (!in_array($net, self::NETWORKS, true) || $u === null || !str_starts_with($u, 'https://')) {
                $e['socials.' . $i] = t('nfc.err.social');
                continue;
            }
            $socials[] = ['network' => $net, 'url' => $u];
        }
        $buttons = [];
        foreach (array_slice(is_array($in['buttons'] ?? null) ? array_values($in['buttons']) : [], 0, 12) as $i => $b) {
            $kind = (string) ($b['kind'] ?? '');
            if (!in_array($kind, self::BUTTON_KINDS, true)) {
                continue;
            }
            $target = self::s($b['target'] ?? '', 500);
            if ($kind === 'custom') {
                $target = self::httpUrl($target) ?? '';
                if ($target === '' || !str_starts_with($target, 'https://')) {
                    $e['buttons.' . $i] = t('nfc.err.button_url');
                    continue;
                }
            } else {
                $target = '';
            }
            $buttons[] = ['kind' => $kind, 'label' => self::s($b['label'] ?? '', 60) ?: null, 'target' => $target ?: null];
        }
        if ($e) {
            throw new NfcValidationException($e);
        }
        if (!$buttons) {
            $have = array_column($contacts, 'kind');
            foreach ([['call', ['mobile', 'phone']], ['whatsapp', ['whatsapp']], ['email', ['email']], ['website', ['website']], ['map', ['map', 'address']]] as [$k, $need]) {
                if (array_intersect($need, $have)) {
                    $buttons[] = ['kind' => $k, 'label' => null, 'target' => null];
                }
            }
            if ($out['show_vcard']) {
                $buttons[] = ['kind' => 'vcard', 'label' => null, 'target' => null];
            }
        }
        return $out + ['contacts' => $contacts, 'socials' => $socials, 'buttons' => $buttons];
    }

    /* ================================================================== Écriture */

    public static function create(int $customerId, array $in, string $source = 'staff'): int
    {
        $db = self::db();
        if (!$db->fetchColumn('SELECT id FROM customers WHERE id = ? AND deleted_at IS NULL', [$customerId])) {
            throw new \DomainException(t('nfc.err.customer'));
        }
        $c = self::clean($in);
        $id = $db->transaction(static function (Database $db) use ($customerId, $c, $source): int {
            $id = (int) $db->insert('nfc_digital_profiles', ['number' => DocumentNumber::next('nfc_profile'), 'customer_id' => $customerId, 'slug' => self::newSlug(),
                'status' => 'draft', 'full_name' => $c['full_name'], 'job_title' => $c['job_title'], 'company' => $c['company'], 'description' => $c['description'],
                'language' => $c['language'], 'style' => $c['style'], 'theme_color' => $c['theme_color'], 'accent_color' => $c['accent_color'],
                'show_vcard' => $c['show_vcard'], 'noindex' => $c['noindex'], 'version' => 1, 'created_by' => Auth::id()]);
            self::writeChildren($id, $c);
            self::snapshot($id, 1, $source, null, 'Création');
            return $id;
        });
        AuditLog::log('create', 'nfc', 'nfc_profile', $id, 'Profil NFC : ' . $c['full_name']);
        return $id;
    }

    /** @param int|null $portalId compte de l'espace client à l'origine de la modification */
    public static function update(int $id, array $in, string $source = 'staff', ?int $portalId = null): void
    {
        $p = self::get($id);
        if ($p['status'] === 'revoked') {
            throw new \DomainException(t('nfc.err.revoked'));
        }
        $c = self::clean($in);
        $changed = [];
        foreach (['full_name', 'job_title', 'company', 'description', 'theme_color', 'accent_color', 'style', 'language'] as $k) {
            if ((string) $p[$k] !== (string) $c[$k]) {
                $changed[] = $k;
            }
        }
        foreach (['contacts', 'socials'] as $k) {
            $old = array_map(static fn($r) => array_intersect_key($r, array_flip(['kind', 'label', 'value', 'network', 'url'])), $p[$k]);
            if (json_encode($old) !== json_encode($c[$k])) {
                $changed[] = $k;
            }
        }
        self::db()->transaction(static function (Database $db) use ($id, $p, $c, $source, $portalId, $changed): void {
            $v = (int) $p['version'] + 1;
            $db->update('nfc_digital_profiles', ['full_name' => $c['full_name'], 'job_title' => $c['job_title'], 'company' => $c['company'], 'description' => $c['description'],
                'language' => $c['language'], 'style' => $c['style'], 'theme_color' => $c['theme_color'], 'accent_color' => $c['accent_color'],
                'show_vcard' => $c['show_vcard'], 'noindex' => $c['noindex'], 'version' => $v], 'id = :id', ['id' => $id]);
            $db->query('DELETE FROM nfc_profile_contacts WHERE profile_id = ?', [$id]);
            $db->query('DELETE FROM nfc_profile_social_links WHERE profile_id = ?', [$id]);
            $db->query('DELETE FROM nfc_profile_buttons WHERE profile_id = ?', [$id]);
            self::writeChildren($id, $c);
            self::snapshot($id, $v, $source, $portalId, $changed ? 'Modifié : ' . implode(', ', $changed) : 'Enregistré sans changement de contenu');
        });
        NfcDesigns::syncProfileFields($id);
        AuditLog::log('update', 'nfc', 'nfc_profile', $id, 'Profil NFC ' . $p['number'] . ' (' . $source . ')');
    }

    private static function writeChildren(int $id, array $c): void
    {
        $db = self::db();
        foreach ($c['contacts'] as $i => $r) {
            $db->insert('nfc_profile_contacts', $r + ['profile_id' => $id, 'sort_order' => $i]);
        }
        foreach ($c['socials'] as $i => $r) {
            $db->insert('nfc_profile_social_links', $r + ['profile_id' => $id, 'sort_order' => $i]);
        }
        foreach ($c['buttons'] as $i => $r) {
            $db->insert('nfc_profile_buttons', $r + ['profile_id' => $id, 'sort_order' => $i]);
        }
    }

    private static function snapshot(int $id, int $v, string $source, ?int $portalId, string $summary): void
    {
        $p = self::db()->fetch('SELECT * FROM nfc_digital_profiles WHERE id = ?', [$id]);
        $p = self::hydrate($p);
        unset($p['url']);
        self::db()->insert('nfc_profile_versions', ['profile_id' => $id, 'version_no' => $v, 'snapshot' => json_encode($p, JSON_UNESCAPED_UNICODE),
            'source' => in_array($source, ['staff', 'portal', 'system'], true) ? $source : 'staff', 'user_id' => $source === 'staff' ? Auth::id() : null,
            'portal_customer_id' => $portalId, 'summary' => mb_substr($summary, 0, 255)]);
    }

    public static function versions(int $id): array
    {
        return self::db()->fetchAll('SELECT v.id, v.version_no, v.source, v.summary, v.created_at, u.full_name FROM nfc_profile_versions v LEFT JOIN users u ON u.id = v.user_id
            WHERE v.profile_id = ? ORDER BY v.version_no DESC', [$id]);
    }

    /* ================================================================== Statuts */

    public static function activate(int $id): void
    {
        $p = self::get($id);
        if ($p['status'] === 'revoked') {
            throw new \DomainException(t('nfc.err.revoked'));
        }
        if ($p['status'] === 'active') {
            return;
        }
        self::db()->update('nfc_digital_profiles', ['status' => 'active', 'published_at' => $p['published_at'] ?? date('Y-m-d H:i:s'), 'suspended_at' => null,
            'suspended_reason' => null, 'suspension_requested_at' => null], 'id = :id', ['id' => $id]);
        self::systemVersion($id, 'Profil activé');
        AuditLog::log('status', 'nfc', 'nfc_profile', $id, 'Profil ' . $p['number'] . ' activé');
    }

    public static function suspend(int $id, string $reason): void
    {
        $p = self::get($id);
        if (!in_array($p['status'], ['active', 'draft'], true)) {
            throw new \DomainException(t('nfc.err.profile_transition'));
        }
        self::db()->update('nfc_digital_profiles', ['status' => 'suspended', 'suspended_at' => date('Y-m-d H:i:s'), 'suspended_reason' => mb_substr(trim($reason), 0, 255) ?: null],
            'id = :id', ['id' => $id]);
        self::systemVersion($id, 'Profil suspendu' . ($reason !== '' ? ' : ' . mb_substr($reason, 0, 120) : ''));
        AuditLog::log('status', 'nfc', 'nfc_profile', $id, 'Profil ' . $p['number'] . ' suspendu');
    }

    /** Révocation définitive : l'URL ne répondra plus jamais ; les cartes liées sont marquées révoquées. */
    public static function revoke(int $id, string $reason): void
    {
        $p = self::get($id);
        if ($p['status'] === 'revoked') {
            return;
        }
        if (trim($reason) === '') {
            throw new \DomainException(t('nfc.err.reason_required'));
        }
        self::db()->transaction(static function (Database $db) use ($id, $reason): void {
            $db->update('nfc_digital_profiles', ['status' => 'revoked', 'revoked_at' => date('Y-m-d H:i:s'), 'suspended_reason' => mb_substr(trim($reason), 0, 255)], 'id = :id', ['id' => $id]);
            $db->query("UPDATE nfc_chip_assignments SET status = 'revoked', revoked_at = NOW(), revoke_reason = ? WHERE profile_id = ? AND status IN ('verified','qc_passed','delivered')",
                [mb_substr('Profil révoqué : ' . trim($reason), 0, 255), $id]);
        });
        self::systemVersion($id, 'Profil révoqué : ' . mb_substr($reason, 0, 120));
        AuditLog::log('status', 'nfc', 'nfc_profile', $id, 'Profil ' . $p['number'] . ' révoqué');
    }

    /** Demande de suspension depuis l'espace client : notifie l'équipe (la suspension reste une décision interne). */
    public static function requestSuspension(int $id, int $portalId, string $reason): void
    {
        $p = self::get($id);
        if ($p['status'] !== 'active') {
            throw new \DomainException(t('nfc.err.profile_transition'));
        }
        self::db()->update('nfc_digital_profiles', ['suspension_requested_at' => date('Y-m-d H:i:s')], 'id = :id', ['id' => $id]);
        self::db()->insert('nfc_profile_versions', ['profile_id' => $id, 'version_no' => (int) $p['version'] + 1, 'snapshot' => json_encode(['request' => 'suspension']),
            'source' => 'portal', 'portal_customer_id' => $portalId, 'summary' => mb_substr('Demande de suspension : ' . $reason, 0, 255)]);
        self::db()->update('nfc_digital_profiles', ['version' => (int) $p['version'] + 1], 'id = :id', ['id' => $id]);
        NotificationService::create('nfc_profile', t('nfc.notif.suspend_title', ['n' => $p['number']]), mb_substr($reason, 0, 300), 'nfc/profiles/' . $id, 'warning',
            null, null, 'nfc_susp_' . $id . '_' . date('YmdH'));
    }

    private static function systemVersion(int $id, string $summary): void
    {
        $v = (int) self::db()->fetchColumn('SELECT version FROM nfc_digital_profiles WHERE id = ?', [$id]) + 1;
        self::db()->update('nfc_digital_profiles', ['version' => $v], 'id = :id', ['id' => $id]);
        self::snapshot($id, $v, 'system', null, $summary);
    }

    /* ================================================================== Médias */

    public static function mediaPath(?int $mediaId): ?string
    {
        if (!$mediaId) {
            return null;
        }
        $m = self::db()->fetch('SELECT stored_name FROM nfc_profile_media WHERE id = ?', [$mediaId]);
        $p = $m ? BASE_PATH . '/storage/uploads/' . $m['stored_name'] : null;
        return $p && is_file($p) ? $p : null;
    }

    /** Photo (carré 600 px) ou couverture (1200 × 420) : ré-encodée en JPEG (métadonnées supprimées). */
    public static function uploadMedia(int $id, string $kind, array $file): int
    {
        $p = self::get($id);
        if (!in_array($kind, ['photo', 'cover'], true)) {
            throw new \DomainException(t('nfc.err.media'));
        }
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || (int) ($file['size'] ?? 0) <= 0 || (int) $file['size'] > 6 * 1024 * 1024) {
            throw new \DomainException(t('nfc.err.media_size'));
        }
        $info = @getimagesize((string) $file['tmp_name']);
        if (!$info || !in_array($info['mime'] ?? '', ['image/jpeg', 'image/png', 'image/webp'], true) || $info[0] < 80 || $info[1] < 80 || $info[0] * $info[1] > 40_000_000) {
            throw new \DomainException(t('nfc.err.media'));
        }
        $src = @imagecreatefromstring((string) file_get_contents((string) $file['tmp_name']));
        if (!$src) {
            throw new \DomainException(t('nfc.err.media'));
        }
        [$tw, $th] = $kind === 'photo' ? [600, 600] : [1200, 420];
        $sw = imagesx($src);
        $sh = imagesy($src);
        $scale = max($tw / $sw, $th / $sh);
        $cw = (int) round($tw / $scale);
        $ch = (int) round($th / $scale);
        $dst = imagecreatetruecolor($tw, $th);
        imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
        imagecopyresampled($dst, $src, 0, 0, (int) (($sw - $cw) / 2), (int) (($sh - $ch) / 2), $tw, $th, $cw, $ch);
        ob_start();
        imagejpeg($dst, null, 86);
        $jpg = (string) ob_get_clean();
        imagedestroy($src);
        imagedestroy($dst);
        $dir = 'nfc/profiles/' . $id;
        @mkdir(BASE_PATH . '/storage/uploads/' . $dir, 0775, true);
        $name = $dir . '/' . bin2hex(random_bytes(16)) . '.jpg';
        file_put_contents(BASE_PATH . '/storage/uploads/' . $name, $jpg);
        $mid = (int) self::db()->insert('nfc_profile_media', ['profile_id' => $id, 'kind' => $kind, 'stored_name' => $name, 'mime_type' => 'image/jpeg',
            'file_size' => strlen($jpg), 'width_px' => $tw, 'height_px' => $th, 'sha256' => hash('sha256', $jpg)]);
        self::db()->update('nfc_digital_profiles', [$kind . '_media_id' => $mid], 'id = :id', ['id' => $id]);
        self::systemVersion($id, $kind === 'photo' ? 'Nouvelle photo' : 'Nouvelle couverture');
        return $mid;
    }

    /* ================================================================== vCard */

    private static function vEsc(string $s): string
    {
        return str_replace(["\\", "\n", ';', ','], ["\\\\", '\\n', '\\;', '\\,'], $s);
    }

    private static function fold(string $line): string
    {
        $out = '';
        while (strlen($line) > 75) {
            $cut = 75;
            while ($cut > 0 && (ord($line[$cut]) & 0xC0) === 0x80) {
                $cut--;
            }
            $out .= substr($line, 0, $cut) . "\r\n ";
            $line = substr($line, $cut);
        }
        return $out . $line;
    }

    /** vCard 3.0 (RFC 2426), photo incluse en JPEG base64. */
    public static function vcard(array $p): string
    {
        $parts = preg_split('/\s+/u', trim($p['full_name'])) ?: [$p['full_name']];
        $last = count($parts) > 1 ? array_pop($parts) : '';
        $l = ['BEGIN:VCARD', 'VERSION:3.0', 'N:' . self::vEsc($last) . ';' . self::vEsc(implode(' ', $parts)) . ';;;', 'FN:' . self::vEsc($p['full_name'])];
        if ($p['company']) {
            $l[] = 'ORG:' . self::vEsc($p['company']);
        }
        if ($p['job_title']) {
            $l[] = 'TITLE:' . self::vEsc($p['job_title']);
        }
        foreach ($p['contacts'] as $c) {
            $l[] = match ($c['kind']) {
                'phone' => 'TEL;TYPE=WORK,VOICE:' . $c['value'],
                'mobile' => 'TEL;TYPE=CELL:' . $c['value'],
                'whatsapp' => 'TEL;TYPE=CELL,MSG:' . $c['value'],
                'email' => 'EMAIL;TYPE=INTERNET:' . $c['value'],
                'website' => 'URL:' . $c['value'],
                'address' => 'ADR;TYPE=WORK:;;' . self::vEsc($c['value']) . ';;;;',
                'map' => 'URL;TYPE=MAP:' . $c['value'],
                default => '',
            };
        }
        foreach ($p['socials'] as $s) {
            $l[] = 'X-SOCIALPROFILE;TYPE=' . strtoupper($s['network']) . ':' . $s['url'];
        }
        $l[] = 'URL;TYPE=PROFILE:' . self::url($p);
        if ($p['description']) {
            $l[] = 'NOTE:' . self::vEsc(mb_substr($p['description'], 0, 500));
        }
        if ($path = self::mediaPath($p['photo_media_id'] ? (int) $p['photo_media_id'] : null)) {
            $l[] = 'PHOTO;ENCODING=b;TYPE=JPEG:' . base64_encode((string) file_get_contents($path));
        }
        $l[] = 'REV:' . gmdate('Ymd\THis\Z', strtotime((string) ($p['updated_at'] ?? $p['created_at'])));
        $l[] = 'END:VCARD';
        return implode("\r\n", array_map([self::class, 'fold'], array_filter($l, static fn($x) => $x !== ''))) . "\r\n";
    }

    /* ================================================================== Abonnements */

    public static function subscriptions(int $id): array
    {
        return self::db()->fetchAll('SELECT s.*, so.number AS so_number FROM nfc_profile_subscriptions s LEFT JOIN sales_orders so ON so.id = s.sales_order_id
            WHERE s.profile_id = ? ORDER BY s.starts_on DESC', [$id]);
    }

    public static function addSubscription(int $id, string $plan, string $start, ?float $price, ?int $soId = null): int
    {
        self::get($id);
        $plan = in_array($plan, ['included', 'yearly', 'lifetime'], true) ? $plan : 'yearly';
        $start = preg_match('/^\d{4}-\d{2}-\d{2}$/', $start) ? $start : date('Y-m-d');
        $end = $plan === 'lifetime' ? null : date('Y-m-d', strtotime($start . ' +1 year -1 day'));
        return (int) self::db()->insert('nfc_profile_subscriptions', ['profile_id' => $id, 'plan' => $plan, 'starts_on' => $start, 'ends_on' => $end,
            'price' => round(max(0, $price ?? (float) Settings::get('nfc_default_hosting_price', 120)), 2), 'status' => 'active', 'sales_order_id' => $soId,
            'created_by' => Auth::id()]);
    }

    /** Tâche planifiée : abonnements échus → expirés ; profil suspendu après le délai de grâce s'il n'a plus d'abonnement actif. */
    public static function expireSubscriptions(): int
    {
        $db = self::db();
        $n = $db->query("UPDATE nfc_profile_subscriptions SET status = 'expired' WHERE status = 'active' AND ends_on IS NOT NULL AND ends_on < CURDATE()")->rowCount();
        $grace = max(0, (int) Settings::get('nfc_hosting_grace_days', 30));
        foreach ($db->fetchAll("SELECT p.id FROM nfc_digital_profiles p WHERE p.status = 'active' AND p.deleted_at IS NULL
            AND EXISTS (SELECT 1 FROM nfc_profile_subscriptions s WHERE s.profile_id = p.id)
            AND NOT EXISTS (SELECT 1 FROM nfc_profile_subscriptions s WHERE s.profile_id = p.id AND s.status = 'active')
            AND (SELECT MAX(s.ends_on) FROM nfc_profile_subscriptions s WHERE s.profile_id = p.id) < CURDATE() - INTERVAL $grace DAY") as $r) {
            self::suspend((int) $r['id'], 'Hébergement expiré (délai de grâce de ' . $grace . ' jours dépassé)');
            $n++;
        }
        return $n;
    }

    /* ================================================================== QR du profil */

    /**
     * QR de l'URL du profil (la même que dans la puce) : SVG, PNG ou PDF. Le PNG est décodé avant d'être servi.
     * @return array{mime: string, body: string, ext: string, verified: ?bool}
     */
    public static function qrFile(array $p, string $format): array
    {
        $design = \App\Services\Qr\QrDesign::normalize(['ecc' => 'M', 'size_mm' => 25]);
        $m = \App\Services\Qr\QrEngine::matrix($p['url'], 'M') ?? throw new \DomainException(t('nfc.err.invalid'));
        $g = \App\Services\Qr\QrEngine::geometry($m, $design, false);
        $mod = 25 / max(1, count($m) + 8);
        return match ($format) {
            'png' => (static function () use ($g, $p): array {
                $png = \App\Services\Qr\QrRender::png($g, null, 12, true);
                $ok = \App\Services\Qr\QrVerify::decode($png)['text'] === $p['url'];
                if (!$ok) {
                    throw new \DomainException(t('nfc.err.qr_unreadable'));
                }
                return ['mime' => 'image/png', 'body' => $png, 'ext' => 'png', 'verified' => true];
            })(),
            'pdf' => ['mime' => 'application/pdf', 'body' => \App\Services\Qr\QrRender::pdf($g, null, $mod, 'QR ' . $p['number']), 'ext' => 'pdf', 'verified' => null],
            default => ['mime' => 'image/svg+xml', 'body' => \App\Services\Qr\QrRender::svg($g, null, $mod), 'ext' => 'svg', 'verified' => null],
        };
    }
}
