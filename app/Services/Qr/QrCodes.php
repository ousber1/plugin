<?php
declare(strict_types=1);

namespace App\Services\Qr;

use App\Core\Auth;
use App\Core\Database;
use App\Core\DocumentNumber;

/**
 * QR codes : création, enregistrement, design versionné, mode statique / dynamique, test de lecture,
 * exports et liens POS.
 *
 * Règle de production : un QR n'est « prêt » (status = ready) que si son dernier test de lecture réel
 * a réussi ET porte sur exactement le contenu et le design actuels (verify_hash). Toute modification
 * du contenu ou du design remet le QR en brouillon jusqu'au prochain test.
 *
 * QR dynamique : le QR encode une adresse HO CREATIVE fixe (/q/{code}) ; seule la destination change.
 * Le code est aléatoire (10 caractères base 62, ≈ 59 bits) : impossible à deviner ou à énumérer.
 */
final class QrCodes
{
    public const SHORT_LEN = 10;
    private const ALPHABET = '23456789abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ';

    private static function db(): Database
    {
        return Database::instance();
    }

    // ------------------------------------------------------------------ lecture

    public static function get(int $id): ?array
    {
        $r = self::db()->fetch('SELECT q.*, c.full_name AS customer_name, p.name AS product_name, p.code AS product_code, so.number AS sales_order_number,
                po.number AS production_number, cp.name AS campaign_name, cp.number AS campaign_number, b.number AS batch_number, t.name AS template_name
            FROM qr_codes q
            LEFT JOIN customers c ON c.id = q.customer_id
            LEFT JOIN products p ON p.id = q.product_id
            LEFT JOIN sales_orders so ON so.id = q.sales_order_id
            LEFT JOIN production_orders po ON po.id = q.production_order_id
            LEFT JOIN qr_code_campaigns cp ON cp.id = q.campaign_id
            LEFT JOIN qr_code_bulk_batches b ON b.id = q.bulk_batch_id
            LEFT JOIN qr_code_templates t ON t.id = q.template_id
            WHERE q.id = ?', [$id]);
        return $r ? self::hydrate($r) : null;
    }

    public static function find(int $id): array
    {
        $q = self::get($id);
        if (!$q) {
            throw new \DomainException(t('qr.err.not_found'));
        }
        return $q;
    }

    private static function hydrate(array $r): array
    {
        $r['data'] = json_decode((string) $r['data_json'], true) ?: [];
        $r['design'] = QrDesign::normalize(json_decode((string) $r['design_json'], true) ?: []);
        $r['verify'] = $r['verify_report'] ? (json_decode((string) $r['verify_report'], true) ?: null) : null;
        $r['ready'] = self::isReady($r);
        $r['redirect_url'] = $r['short_code'] ? QrSettings::redirectUrl((string) $r['short_code']) : null;
        return $r;
    }

    public static function list(array $f, int $limit = 50, int $offset = 0): array
    {
        [$where, $params] = self::filters($f);
        $rows = self::db()->fetchAll('SELECT q.id, q.number, q.name, q.qr_type, q.mode, q.short_code, q.summary, q.status, q.is_active, q.expires_at,
                q.verify_status, q.verify_hash, q.payload, q.design_json, q.logo_asset_id, q.scan_count, q.last_scan_at, q.updated_at, q.created_at,
                c.full_name AS customer_name, cp.name AS campaign_name
            FROM qr_codes q LEFT JOIN customers c ON c.id = q.customer_id LEFT JOIN qr_code_campaigns cp ON cp.id = q.campaign_id
            WHERE ' . $where . ' ORDER BY q.id DESC LIMIT ' . (int) $limit . ' OFFSET ' . (int) $offset, $params);
        foreach ($rows as &$r) {
            $r['ready'] = self::isReady($r);
            $r['size_mm'] = (float) ((json_decode((string) $r['design_json'], true) ?: [])['size_mm'] ?? 0);
            unset($r['design_json']);
        }
        return $rows;
    }

    public static function count(array $f): int
    {
        [$where, $params] = self::filters($f);
        return (int) self::db()->fetchColumn('SELECT COUNT(*) FROM qr_codes q LEFT JOIN customers c ON c.id = q.customer_id WHERE ' . $where, $params);
    }

    private static function filters(array $f): array
    {
        $w = ['1=1'];
        $p = [];
        if (($f['q'] ?? '') !== '') {
            $w[] = '(q.number LIKE ? OR q.name LIKE ? OR q.summary LIKE ? OR c.full_name LIKE ? OR q.short_code = ?)';
            $like = '%' . $f['q'] . '%';
            array_push($p, $like, $like, $like, $like, $f['q']);
        }
        foreach (['qr_type' => 'type', 'mode' => 'mode', 'status' => 'status'] as $col => $k) {
            if (($f[$k] ?? '') !== '') {
                $w[] = 'q.' . $col . ' = ?';
                $p[] = $f[$k];
            }
        }
        if (($f['status'] ?? '') === '') {
            $w[] = "q.status <> 'archived'";
        }
        foreach (['customer_id', 'campaign_id', 'product_id', 'sales_order_id', 'bulk_batch_id'] as $k) {
            if ((int) ($f[$k] ?? 0) > 0) {
                $w[] = 'q.' . $k . ' = ?';
                $p[] = (int) $f[$k];
            }
        }
        return [implode(' AND ', $w), $p];
    }

    // ------------------------------------------------------------------ contenu

    /** Contexte de construction : produit POS, document hébergé. */
    public static function context(string $type, array $data): array
    {
        $ctx = [];
        if ($type === 'product' && (int) ($data['product_id'] ?? 0) > 0) {
            $ctx['product'] = self::db()->fetch('SELECT id, name, code AS sku, selling_price AS sale_price FROM products WHERE id = ? AND deleted_at IS NULL', [(int) $data['product_id']]);
        }
        if ($type === 'document' && (int) ($data['asset_id'] ?? 0) > 0) {
            $a = QrAssets::get((int) $data['asset_id']);
            if ($a && $a['kind'] === 'document' && $a['public_token']) {
                $ctx['asset_url'] = QrSettings::documentUrl((string) $a['public_token']);
                $ctx['asset_name'] = $a['original_name'];
            }
        }
        return $ctx;
    }

    /**
     * Contenu final : en dynamique, la destination est le contenu « web » construit, et le QR encode la redirection.
     * @return array{payload:string, destination:?string, errors:array, summary:string, data:array}
     */
    public static function resolve(string $type, string $mode, array $data, ?string $shortCode): array
    {
        $b = QrPayload::build($type, $data, self::context($type, $data));
        $dest = null;
        $payload = $b['payload'];
        if ($mode === 'dynamic') {
            if (!QrPayload::isWebType($type, $b['data'])) {
                $b['errors']['_'] = 'dynamic_type';
            } elseif (!isset($b['errors']['url']) && $b['payload'] !== '') {
                $dest = $b['payload'];
                if ($blocked = self::blocked($dest)) {
                    $b['errors']['url'] = 'blocked_domain';
                }
            }
            $payload = $shortCode ? QrSettings::redirectUrl($shortCode) : QrSettings::redirectUrl(str_repeat('x', self::SHORT_LEN));
        }
        return ['payload' => $payload, 'destination' => $dest, 'errors' => $b['errors'], 'summary' => $b['summary'], 'data' => $b['data']];
    }

    /** Domaine bloqué (réglages) — empêche d'utiliser le service de redirection pour des sites interdits. */
    public static function blocked(string $url): bool
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        if ($host === '') {
            return true;
        }
        foreach (preg_split('/\s+/', QrSettings::get('blocked_domains')) as $d) {
            if ($d !== '' && ($host === $d || str_ends_with($host, '.' . $d))) {
                return true;
            }
        }
        // Une redirection qui renvoie vers une autre adresse /q/ créerait des boucles
        $self = strtolower((string) parse_url(QrSettings::redirectUrl('x'), PHP_URL_HOST));
        return $self !== '' && $host === $self && str_contains((string) parse_url($url, PHP_URL_PATH) . (string) parse_url($url, PHP_URL_QUERY), 'q/');
    }

    public static function newShortCode(): string
    {
        $max = strlen(self::ALPHABET) - 1;
        for ($try = 0; $try < 10; $try++) {
            $c = '';
            for ($i = 0; $i < self::SHORT_LEN; $i++) {
                $c .= self::ALPHABET[random_int(0, $max)];
            }
            if (!self::db()->fetchColumn('SELECT id FROM qr_codes WHERE short_code = ?', [$c])) {
                return $c;
            }
        }
        throw new \RuntimeException('Impossible de générer un identifiant QR unique.');
    }

    // ------------------------------------------------------------------ enregistrement

    /**
     * Crée ou modifie un QR. $in : name, qr_type, mode, data (array), design (array), logo_asset_id, customer_id,
     * campaign_id, product_id, sales_order_id, sales_order_item_id, template_id, expires_at, starts_at.
     * Le type et le mode d'un QR dynamique déjà créé ne changent plus (le QR imprimé encode son adresse).
     */
    public static function save(?int $id, array $in, bool $verify = true): int
    {
        $db = self::db();
        $old = $id ? self::find($id) : null;
        $type = $old && $old['mode'] === 'dynamic' ? $old['qr_type'] : (string) ($in['qr_type'] ?? 'url');
        if (!isset(QrPayload::TYPES[$type])) {
            throw new QrValidationException(['qr_type' => 'type']);
        }
        $mode = $old ? $old['mode'] : (($in['mode'] ?? 'static') === 'dynamic' ? 'dynamic' : 'static');
        if (!$old && $mode === 'dynamic' && !can('qr.dynamic.manage')) {
            throw new \DomainException(t('qr.err.forbidden_dynamic'));
        }
        $short = $old['short_code'] ?? ($mode === 'dynamic' ? self::newShortCode() : null);
        $data = is_array($in['data'] ?? null) ? $in['data'] : [];
        $r = self::resolve($type, $mode, $data, $short);
        if ($r['errors']) {
            throw new QrValidationException($r['errors']);
        }
        $design = QrDesign::normalize(is_array($in['design'] ?? null) ? $in['design'] : []);
        $logoId = (int) ($in['logo_asset_id'] ?? $design['logo']['asset_id'] ?? 0);
        $logo = $logoId ? QrAssets::get($logoId) : null;
        if ($logoId && (!$logo || $logo['kind'] !== 'logo')) {
            throw new QrValidationException(['logo' => 'logo_missing']);
        }
        $design['logo']['asset_id'] = $logo ? (int) $logo['id'] : 0;
        $a = QrEngine::analyse($r['payload'], $design, (bool) $logo, QrSettings::printRules());
        if (in_array('capacity', $a['errors'], true)) {
            throw new QrValidationException(['_' => 'capacity']);
        }
        $name = mb_substr(trim((string) ($in['name'] ?? '')), 0, 150) ?: mb_substr($r['summary'] ?: t('qr.type.' . $type), 0, 150);
        $row = [
            'name' => $name, 'qr_type' => $type, 'mode' => $mode, 'short_code' => $short,
            'data_json' => json_encode($r['data'], JSON_UNESCAPED_UNICODE), 'destination' => $r['destination'],
            'payload' => $r['payload'], 'summary' => mb_substr($r['summary'], 0, 255),
            'design_json' => json_encode($design, JSON_UNESCAPED_UNICODE), 'logo_asset_id' => $logo ? (int) $logo['id'] : null,
            'updated_by' => Auth::id(),
        ];
        foreach (['customer_id', 'campaign_id', 'product_id', 'sales_order_id', 'sales_order_item_id', 'template_id'] as $k) {
            if (array_key_exists($k, $in)) {
                $row[$k] = (int) $in[$k] ?: null;
            }
        }
        foreach (['starts_at', 'expires_at'] as $k) {
            if (array_key_exists($k, $in)) {
                $row[$k] = self::datetime($in[$k]);
            }
        }
        self::checkLinks($row);
        $hash = QrDesign::hash($row['payload'], $design, $logo['sha256'] ?? '');
        $changed = !$old || $old['verify_hash'] !== $hash;
        if ($changed) {
            $row['status'] = 'draft';
            $row['verify_status'] = 'none';
            $row['verify_hash'] = null;
        }
        $qid = $db->transaction(static function (Database $db) use ($id, $old, $row, $mode, $design) {
            if (!$id) {
                $row['number'] = DocumentNumber::next('qr_code');
                $row['created_by'] = Auth::id();
                $id = $db->insert('qr_codes', $row);
            } else {
                $db->update('qr_codes', $row, 'id = :id', ['id' => $id]);
            }
            if ($mode === 'dynamic' && $row['destination'] !== ($old['destination'] ?? null)) {
                $db->insert('qr_code_redirects', ['qr_id' => $id, 'destination' => $row['destination'], 'previous' => $old['destination'] ?? null,
                    'note' => $old ? 'Destination modifiée' : 'Destination initiale', 'changed_by' => Auth::id()]);
            }
            $last = $db->fetch('SELECT design_json, payload FROM qr_code_designs WHERE qr_id = ? ORDER BY version_no DESC LIMIT 1', [$id]);
            if (!$last || $last['design_json'] !== $row['design_json'] || $last['payload'] !== $row['payload']) {
                $no = (int) $db->fetchColumn('SELECT COALESCE(MAX(version_no), 0) + 1 FROM qr_code_designs WHERE qr_id = ?', [$id]);
                $db->insert('qr_code_designs', ['qr_id' => $id, 'version_no' => $no, 'design_json' => $row['design_json'], 'payload' => $row['payload'], 'created_by' => Auth::id()]);
            }
            return (int) $id;
        });
        QrLog::log($old ? 'update' : 'create', ($old ? 'QR modifié : ' : 'QR créé : ') . $name . ' (' . $type . ', ' . $mode . ')'
            . ($old && $mode === 'dynamic' && $row['destination'] !== $old['destination'] ? ' — destination : ' . $row['destination'] : ''), $qid);
        if ($verify && $changed) {
            self::verify($qid);
        }
        return $qid;
    }

    public static function checkLinks(array $row): void
    {
        $db = self::db();
        if (!empty($row['customer_id']) && !$db->fetchColumn('SELECT id FROM customers WHERE id = ? AND deleted_at IS NULL', [$row['customer_id']])) {
            throw new QrValidationException(['customer_id' => 'link']);
        }
        if (!empty($row['product_id']) && !$db->fetchColumn('SELECT id FROM products WHERE id = ? AND deleted_at IS NULL', [$row['product_id']])) {
            throw new QrValidationException(['product_id' => 'link']);
        }
        if (!empty($row['campaign_id']) && !$db->fetchColumn('SELECT id FROM qr_code_campaigns WHERE id = ?', [$row['campaign_id']])) {
            throw new QrValidationException(['campaign_id' => 'link']);
        }
        if (!empty($row['sales_order_id'])) {
            $so = $db->fetch('SELECT id, customer_id FROM sales_orders WHERE id = ? AND deleted_at IS NULL', [$row['sales_order_id']]);
            if (!$so) {
                throw new QrValidationException(['sales_order_id' => 'link']);
            }
            if (!empty($row['customer_id']) && (int) $so['customer_id'] !== (int) $row['customer_id']) {
                throw new QrValidationException(['sales_order_id' => 'order_customer']);
            }
            if (!empty($row['sales_order_item_id']) && !$db->fetchColumn('SELECT id FROM sales_order_items WHERE id = ? AND sales_order_id = ?', [$row['sales_order_item_id'], $row['sales_order_id']])) {
                throw new QrValidationException(['sales_order_item_id' => 'link']);
            }
        } elseif (!empty($row['sales_order_item_id'])) {
            throw new QrValidationException(['sales_order_item_id' => 'link']);
        }
    }

    private static function datetime($v): ?string
    {
        $v = trim((string) $v);
        if ($v === '') {
            return null;
        }
        $ts = strtotime(str_replace('T', ' ', $v));
        return $ts ? date('Y-m-d H:i:s', $ts) : null;
    }

    // ------------------------------------------------------------------ test de lecture

    public static function logoPath(array $q): ?string
    {
        return $q['logo_asset_id'] ? QrAssets::path(QrAssets::get((int) $q['logo_asset_id'])) : null;
    }

    public static function currentHash(array $q): string
    {
        $logo = $q['logo_asset_id'] ? QrAssets::get((int) $q['logo_asset_id']) : null;
        $design = $q['design'] ?? QrDesign::normalize(json_decode((string) ($q['design_json'] ?? '{}'), true) ?: []);
        return QrDesign::hash((string) $q['payload'], $design, $logo['sha256'] ?? '');
    }

    public static function isReady(array $q): bool
    {
        return ($q['verify_status'] ?? '') === 'passed' && !empty($q['verify_hash']) && ($q['status'] ?? '') !== 'archived'
            && hash_equals((string) $q['verify_hash'], self::currentHash($q));
    }

    /**
     * Test de lecture réel + contrôles de lisibilité. Le QR passe « prêt » uniquement si le décodage
     * réussit et qu'aucune combinaison refusée n'est détectée.
     */
    public static function verify(int $id): array
    {
        $q = self::find($id);
        $logo = self::logoPath($q);
        $a = QrEngine::analyse((string) $q['payload'], $q['design'], (bool) $logo, QrSettings::printRules());
        $v = QrVerify::run((string) $q['payload'], $q['design'], $logo);
        $passed = $v['passed'] && !$a['errors'];
        $report = ['passed' => $passed, 'decode' => $v, 'errors' => $a['errors'], 'warnings' => $a['warnings'], 'info' => $a['info'], 'at' => date('Y-m-d H:i:s')];
        self::db()->update('qr_codes', [
            'verify_status' => $passed ? 'passed' : 'failed', 'verify_hash' => self::currentHash($q), 'verify_report' => json_encode($report, JSON_UNESCAPED_UNICODE),
            'verified_at' => date('Y-m-d H:i:s'), 'status' => $q['status'] === 'archived' ? 'archived' : ($passed ? 'ready' : 'draft'),
        ], 'id = :id', ['id' => $id]);
        self::db()->query('UPDATE qr_code_designs SET verify_status = ? WHERE qr_id = ? ORDER BY version_no DESC LIMIT 1', [$passed ? 'passed' : 'failed', $id]);
        QrLog::log('verify', 'Test de lecture ' . ($passed ? 'réussi' : 'échoué') . ' (' . $v['ms'] . ' ms' . ($a['errors'] ? ', ' . implode(', ', $a['errors']) : '') . ')', $id);
        return $report;
    }

    public static function requireReady(array $q): void
    {
        if (!self::isReady($q)) {
            throw new \DomainException(t('qr.err.not_ready'));
        }
    }

    // ------------------------------------------------------------------ dynamique

    public static function setDestination(int $id, string $url, string $note = ''): void
    {
        $q = self::find($id);
        if ($q['mode'] !== 'dynamic') {
            throw new \DomainException(t('qr.err.not_dynamic'));
        }
        $data = $q['data'];
        $field = 'url';
        if ($q['qr_type'] === 'whatsapp') {
            // WhatsApp : la destination reste un lien wa.me valide
            $e = [];
            $u = QrPayload::url($url, $e, 'url');
            if ($e || !preg_match('#^https://(wa\.me|api\.whatsapp\.com)/#', $u)) {
                throw new QrValidationException(['url' => 'url']);
            }
            $phone = (string) preg_replace('#^https://(wa\.me|api\.whatsapp\.com)/(send\?phone=)?([0-9]+).*$#', '$3', $u);
            $data['phone'] = $phone;
            parse_str((string) parse_url($u, PHP_URL_QUERY), $qs);
            $data['message'] = (string) ($qs['text'] ?? '');
        } elseif ($q['qr_type'] === 'maps') {
            $data = ['url' => $url];
        } elseif ($q['qr_type'] === 'document') {
            $data = ['url' => $url, 'asset_id' => ''];
        } else {
            $data[$field] = $url;
        }
        self::save($id, ['data' => $data, 'design' => $q['design'], 'logo_asset_id' => $q['logo_asset_id']], false);
        $q2 = self::find($id);
        if ($note !== '') {
            self::db()->query('UPDATE qr_code_redirects SET note = ? WHERE qr_id = ? ORDER BY id DESC LIMIT 1', [mb_substr($note, 0, 255), $id]);
        }
        // Le QR imprimé ne change pas : son test de lecture reste valable
        if ($q2['payload'] !== $q['payload']) {
            throw new \LogicException('La destination ne doit jamais modifier l\'image du QR dynamique.');
        }
    }

    public static function setActive(int $id, bool $on): void
    {
        $q = self::find($id);
        self::db()->update('qr_codes', ['is_active' => $on ? 1 : 0, 'updated_by' => Auth::id()], 'id = :id', ['id' => $id]);
        QrLog::log($on ? 'activate' : 'deactivate', ($on ? 'QR activé : ' : 'QR désactivé : ') . $q['number'], $id);
    }

    public static function setAccess(int $id, ?string $startsAt, ?string $expiresAt, ?string $password, bool $clearPassword): void
    {
        $q = self::find($id);
        if ($q['mode'] !== 'dynamic') {
            throw new \DomainException(t('qr.err.not_dynamic'));
        }
        $row = ['starts_at' => self::datetime($startsAt), 'expires_at' => self::datetime($expiresAt), 'updated_by' => Auth::id()];
        if ($row['starts_at'] && $row['expires_at'] && $row['expires_at'] <= $row['starts_at']) {
            throw new QrValidationException(['expires_at' => 'end_before_start']);
        }
        if ($clearPassword) {
            $row['password_hash'] = null;
        } elseif ($password !== null && $password !== '') {
            if (mb_strlen($password) < 4 || mb_strlen($password) > 64) {
                throw new QrValidationException(['password' => 'password_len']);
            }
            $row['password_hash'] = password_hash($password, PASSWORD_DEFAULT);
        }
        self::db()->update('qr_codes', $row, 'id = :id', ['id' => $id]);
        QrLog::log('access', 'Accès modifié (début ' . ($row['starts_at'] ?? '—') . ', fin ' . ($row['expires_at'] ?? '—')
            . (array_key_exists('password_hash', $row) ? ($row['password_hash'] ? ', mot de passe défini' : ', mot de passe retiré') : '') . ')', $id);
    }

    public static function redirects(int $id): array
    {
        return self::db()->fetchAll('SELECT r.*, u.full_name AS user_name FROM qr_code_redirects r LEFT JOIN users u ON u.id = r.changed_by WHERE r.qr_id = ? ORDER BY r.id DESC LIMIT 100', [$id]);
    }

    public static function versions(int $id): array
    {
        return self::db()->fetchAll('SELECT d.id, d.version_no, d.verify_status, d.design_json, d.created_at, u.full_name AS user_name FROM qr_code_designs d LEFT JOIN users u ON u.id = d.created_by
            WHERE d.qr_id = ? ORDER BY d.version_no DESC LIMIT 50', [$id]);
    }

    // ------------------------------------------------------------------ cycle de vie

    public static function duplicate(int $id): int
    {
        $q = self::find($id);
        $in = ['name' => mb_substr($q['name'] . ' (copie)', 0, 150), 'qr_type' => $q['qr_type'], 'mode' => $q['mode'], 'data' => $q['data'], 'design' => $q['design'],
            'logo_asset_id' => $q['logo_asset_id'], 'customer_id' => $q['customer_id'], 'campaign_id' => $q['campaign_id'], 'product_id' => $q['product_id'],
            'template_id' => $q['template_id']];
        $new = self::save(null, $in);
        QrLog::log('duplicate', 'Copie de ' . $q['number'], $new);
        return $new;
    }

    public static function archive(int $id): void
    {
        $q = self::find($id);
        self::db()->update('qr_codes', ['status' => 'archived', 'is_active' => 0, 'updated_by' => Auth::id()], 'id = :id', ['id' => $id]);
        QrLog::log('archive', 'QR archivé : ' . $q['number'] . ($q['mode'] === 'dynamic' ? ' (redirection désactivée)' : ''), $id);
    }

    public static function restore(int $id): void
    {
        $q = self::find($id);
        self::db()->update('qr_codes', ['status' => 'draft', 'is_active' => 1, 'updated_by' => Auth::id()], 'id = :id', ['id' => $id]);
        QrLog::log('restore', 'QR restauré : ' . $q['number'], $id);
        self::verify($id);
    }

    /** Suppression définitive : seulement un QR jamais scanné ni envoyé en production (sinon : archiver). */
    public static function delete(int $id): void
    {
        $q = self::find($id);
        if ((int) $q['scan_count'] > 0 || $q['production_order_id']) {
            throw new \DomainException(t('qr.err.delete_used'));
        }
        self::db()->query('DELETE FROM qr_codes WHERE id = ?', [$id]);
        \App\Core\AuditLog::log('delete', 'qr', 'qr_code', $id, 'QR supprimé : ' . $q['number']);
    }

    // ------------------------------------------------------------------ rendu

    public static function geometry(array $q): array
    {
        $logo = self::logoPath($q);
        $m = QrEngine::matrix((string) $q['payload'], $q['design']['ecc']);
        if (!$m) {
            throw new \DomainException(t('qr.err.capacity'));
        }
        return [QrEngine::geometry($m, $q['design'], (bool) $logo), $logo];
    }

    /**
     * @param string $format svg | png | pdf
     * @return array{content:string, mime:string, name:string}
     */
    public static function export(array $q, string $format, array $opt = []): array
    {
        [$g, $logo] = self::geometry($q);
        $mm = $q['design']['size_mm'] / $g['n'];
        $base = preg_replace('/[^A-Za-z0-9_-]+/', '-', $q['number'] . '-' . self::slug($q['name']));
        switch ($format) {
            case 'png':
                $dpi = (int) max(72, min(1200, (int) ($opt['dpi'] ?? $q['design']['dpi'])));
                $px = (int) max(1, min(64, round($mm / 25.4 * $dpi)));
                return ['content' => QrRender::png($g, $logo, $px), 'mime' => 'image/png', 'name' => $base . '-' . $dpi . 'dpi.png'];
            case 'pdf':
                return ['content' => QrRender::pdf($g, $logo, $mm, $q['number'] . ' — ' . $q['name'], !empty($opt['marks'])), 'mime' => 'application/pdf', 'name' => $base . '.pdf'];
            default:
                return ['content' => QrRender::svg($g, $logo, $mm), 'mime' => 'image/svg+xml', 'name' => $base . '.svg'];
        }
    }

    public static function slug(string $s): string
    {
        $s = (string) iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s);
        return trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($s)), '-') ?: 'qr';
    }

    /** Aperçu du studio : rendu + analyse sans rien enregistrer. */
    public static function preview(array $in, ?array $existing = null): array
    {
        $type = $existing && $existing['mode'] === 'dynamic' ? $existing['qr_type'] : (string) ($in['qr_type'] ?? 'url');
        $mode = $existing ? $existing['mode'] : (($in['mode'] ?? 'static') === 'dynamic' ? 'dynamic' : 'static');
        if (!isset(QrPayload::TYPES[$type])) {
            $type = 'url';
        }
        $r = self::resolve($type, $mode, is_array($in['data'] ?? null) ? $in['data'] : [], $existing['short_code'] ?? null);
        $design = QrDesign::normalize(is_array($in['design'] ?? null) ? $in['design'] : []);
        $logoId = (int) ($in['logo_asset_id'] ?? $design['logo']['asset_id'] ?? 0);
        $logoPath = $logoId ? QrAssets::path(QrAssets::get($logoId)) : null;
        $a = QrEngine::analyse($r['payload'], $design, (bool) $logoPath, QrSettings::printRules());
        $svg = null;
        $dims = null;
        if ($a['matrix']) {
            $g = QrEngine::geometry($a['matrix'], $design, (bool) $logoPath);
            $mm = $design['size_mm'] / $g['n'];
            $svg = QrRender::svg($g, $logoPath, $mm, false);
            $dims = ['qr_mm' => $design['size_mm'], 'w_mm' => round($g['W'] * $mm, 1), 'h_mm' => round($g['H'] * $mm, 1), 'module_mm' => round($mm, 3)];
        }
        return ['svg' => $svg, 'payload' => $r['payload'], 'destination' => $r['destination'], 'summary' => $r['summary'],
            'field_errors' => $r['errors'], 'errors' => $a['errors'], 'warnings' => $a['warnings'], 'info' => $a['info'], 'dims' => $dims, 'mode' => $mode, 'type' => $type];
    }
}
