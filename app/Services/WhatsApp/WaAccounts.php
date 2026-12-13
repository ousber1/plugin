<?php
declare(strict_types=1);

namespace App\Services\WhatsApp;

use App\Core\AuditLog;
use App\Core\Auth;
use App\Core\Crypto;
use App\Core\Database;

/** Comptes WhatsApp Business (numéros). Le jeton et le secret d'application sont chiffrés en base. */
final class WaAccounts
{
    public static function all(): array
    {
        return Database::instance()->fetchAll('SELECT * FROM wa_accounts ORDER BY is_default DESC, id');
    }

    public static function find(int $id): ?array
    {
        return Database::instance()->fetch('SELECT * FROM wa_accounts WHERE id = ?', [$id]) ?: null;
    }

    public static function default(): ?array
    {
        return Database::instance()->fetch('SELECT * FROM wa_accounts WHERE is_active = 1 ORDER BY is_default DESC, id LIMIT 1') ?: null;
    }

    /** Ligne prête pour WaApi (jeton déchiffré). Ne jamais transmettre au navigateur. */
    public static function forApi(array $acc): array
    {
        $acc['token'] = self::secret($acc['access_token'] ?? null);
        return $acc;
    }

    public static function api(array $acc): WaApi
    {
        return new WaApi(self::forApi($acc));
    }

    public static function secret(?string $enc): string
    {
        if ($enc === null || $enc === '') {
            return '';
        }
        try {
            return Crypto::decrypt($enc);
        } catch (\Throwable) {
            return '';
        }
    }

    /** Création / mise à jour. Les champs secrets vides conservent la valeur existante. */
    public static function save(?int $id, array $in): int
    {
        $db = Database::instance();
        $name = mb_substr(trim((string) ($in['name'] ?? '')), 0, 100);
        $pnid = preg_replace('/\D+/', '', (string) ($in['phone_number_id'] ?? '')) ?? '';
        $waba = preg_replace('/\D+/', '', (string) ($in['waba_id'] ?? '')) ?? '';
        if ($name === '' || $pnid === '' || $waba === '') {
            throw new \DomainException('Nom, identifiant du numéro (Phone Number ID) et identifiant du compte (WABA ID) sont obligatoires.');
        }
        $ver = (string) ($in['api_version'] ?? 'v21.0');
        if (!preg_match('/^v\d{2}\.\d$/', $ver)) {
            throw new \DomainException('Version de l\'API invalide (ex. v21.0).');
        }
        $base = rtrim(trim((string) ($in['graph_base_url'] ?? '')), '/') ?: 'https://graph.facebook.com';
        if (!preg_match('#^https://[a-z0-9.\-]+(:\d+)?$#i', $base) && !(defined('HOC_TESTING') && preg_match('#^http://127\.0\.0\.1:\d+$#', $base))) {
            throw new \DomainException('Adresse de l\'API Graph invalide (https://graph.facebook.com).');
        }
        $dup = $db->fetchColumn('SELECT id FROM wa_accounts WHERE phone_number_id = ? AND id <> ?', [$pnid, (int) $id]);
        if ($dup) {
            throw new \DomainException('Ce numéro (Phone Number ID) est déjà configuré.');
        }
        $row = ['name' => $name, 'phone_number_id' => $pnid, 'waba_id' => $waba, 'api_version' => $ver, 'graph_base_url' => $base,
            'is_active' => !empty($in['is_active']) ? 1 : 0];
        foreach (['access_token', 'app_secret'] as $k) {
            $v = trim((string) ($in[$k] ?? ''));
            if ($v !== '') {
                if (strlen($v) > 1000 || preg_match('/\s/', $v)) {
                    throw new \DomainException('Valeur secrète invalide (' . $k . ').');
                }
                $row[$k] = Crypto::encrypt($v);
            }
        }
        $verify = trim((string) ($in['verify_token'] ?? ''));
        if ($verify !== '') {
            if (!preg_match('/^[A-Za-z0-9_\-]{12,64}$/', $verify)) {
                throw new \DomainException('Jeton de vérification : 12 à 64 caractères (lettres, chiffres, - et _).');
            }
            $row['verify_token'] = $verify;
        }
        if ($id) {
            $db->update('wa_accounts', $row, 'id = :id', ['id' => $id]);
            AuditLog::log('update', 'whatsapp', 'wa_account', $id, 'Compte WhatsApp modifié : ' . $name);
        } else {
            $row += ['verify_token' => $row['verify_token'] ?? bin2hex(random_bytes(16)), 'created_by' => Auth::id(),
                'is_default' => (int) $db->fetchColumn('SELECT COUNT(*) FROM wa_accounts') === 0 ? 1 : 0];
            $id = $db->insert('wa_accounts', $row);
            AuditLog::log('create', 'whatsapp', 'wa_account', $id, 'Compte WhatsApp ajouté : ' . $name);
        }
        if (!empty($in['is_default'])) {
            $db->query('UPDATE wa_accounts SET is_default = (id = ?)', [$id]);
        }
        return $id;
    }

    /** Test de connexion : met à jour le nom vérifié et le numéro affiché. */
    public static function test(int $id): array
    {
        $acc = self::find($id) ?? throw new \DomainException('Compte introuvable.');
        $db = Database::instance();
        try {
            $info = self::api($acc)->phoneInfo();
            $db->update('wa_accounts', ['last_check_at' => date('Y-m-d H:i:s'), 'last_check_ok' => 1, 'last_error' => null,
                'display_phone' => mb_substr((string) ($info['display_phone_number'] ?? ''), 0, 30) ?: null,
                'verified_name' => mb_substr((string) ($info['verified_name'] ?? ''), 0, 150) ?: null], 'id = :id', ['id' => $id]);
            return ['ok' => true, 'message' => 'Connexion réussie : ' . ($info['verified_name'] ?? '') . ' ' . ($info['display_phone_number'] ?? '')
                . (isset($info['quality_rating']) ? ' — qualité ' . $info['quality_rating'] : '')];
        } catch (WaException $e) {
            $db->update('wa_accounts', ['last_check_at' => date('Y-m-d H:i:s'), 'last_check_ok' => 0, 'last_error' => mb_substr($e->getMessage(), 0, 500)], 'id = :id', ['id' => $id]);
            return ['ok' => false, 'message' => $e->getMessage()];
        }
    }

    /** Synchronise les modèles approuvés depuis Meta. */
    public static function syncTemplates(int $id): int
    {
        $acc = self::find($id) ?? throw new \DomainException('Compte introuvable.');
        $db = Database::instance();
        $list = self::api($acc)->templates();
        $seen = [];
        foreach ($list as $t) {
            $name = (string) ($t['name'] ?? '');
            $lang = (string) ($t['language'] ?? '');
            if ($name === '' || $lang === '') {
                continue;
            }
            $body = '';
            foreach ((array) ($t['components'] ?? []) as $c) {
                if (strtoupper((string) ($c['type'] ?? '')) === 'BODY') {
                    $body = (string) ($c['text'] ?? '');
                }
            }
            preg_match_all('/\{\{(\d+)\}\}/', $body, $m);
            $params = $m[1] ? max(array_map('intval', $m[1])) : 0;
            $db->query('INSERT INTO wa_templates (account_id, meta_id, name, language, category, status, body_text, param_count, components, synced_at)
                        VALUES (?,?,?,?,?,?,?,?,?,NOW())
                        ON DUPLICATE KEY UPDATE meta_id = VALUES(meta_id), category = VALUES(category), status = VALUES(status), body_text = VALUES(body_text),
                          param_count = VALUES(param_count), components = VALUES(components), synced_at = NOW()',
                [$id, (string) ($t['id'] ?? ''), mb_substr($name, 0, 100), mb_substr($lang, 0, 15), mb_substr((string) ($t['category'] ?? ''), 0, 30),
                 mb_substr((string) ($t['status'] ?? ''), 0, 20), $body, $params, json_encode($t['components'] ?? [], JSON_UNESCAPED_UNICODE)]);
            $seen[] = $name . '|' . $lang;
        }
        // Modèles supprimés chez Meta
        foreach ($db->fetchAll('SELECT id, name, language FROM wa_templates WHERE account_id = ?', [$id]) as $r) {
            if (!in_array($r['name'] . '|' . $r['language'], $seen, true)) {
                $db->query("UPDATE wa_templates SET status = 'DELETED' WHERE id = ?", [$r['id']]);
            }
        }
        AuditLog::log('sync', 'whatsapp', 'wa_account', $id, count($seen) . ' modèle(s) synchronisé(s)');
        return count($seen);
    }

    public static function templates(?int $accountId = null, bool $approvedOnly = true): array
    {
        $acc = $accountId ?: (int) (self::default()['id'] ?? 0);
        return Database::instance()->fetchAll('SELECT * FROM wa_templates WHERE account_id = ?' . ($approvedOnly ? " AND status = 'APPROVED'" : '') . ' ORDER BY name, language', [$acc]);
    }
}
