<?php
declare(strict_types=1);

namespace App\Services\Ai;

use App\Core\AuditLog;
use App\Core\Auth;
use App\Core\Database;
use App\Services\Ai\Drivers\AiDriver;
use App\Services\Ai\Drivers\AnthropicDriver;
use App\Services\Ai\Drivers\OpenAiDriver;
use App\Services\Ai\Drivers\RemoveBgDriver;
use App\Services\Ai\Drivers\ReplicateDriver;

/**
 * Registre des fournisseurs d'IA : pilotes, clés chiffrées, modèles et tarifs par opération,
 * test de connexion et surveillance de la disponibilité. Ajouter un fournisseur = un pilote
 * (AiDriver) + une ligne dans DRIVERS ; rien d'autre à réécrire.
 */
final class AiProviders
{
    /** @var array<string, class-string<AiDriver>> */
    public const DRIVERS = [
        'openai' => OpenAiDriver::class,
        'anthropic' => AnthropicDriver::class,
        'replicate' => ReplicateDriver::class,
        'removebg' => RemoveBgDriver::class,
    ];

    /** Opérations d'IA (les retouches locales, sans IA, sont faites dans le navigateur). */
    public const OPERATIONS = ['text_to_image', 'image_edit', 'remove_bg', 'upscale', 'restore', 'text'];

    public const COST_MODES = ['per_call', 'per_image', 'per_mtok', 'per_second'];

    /** Fournisseurs et leurs modèles (sans la clé ; seul l'indice est renvoyé). */
    public static function all(): array
    {
        $db = Database::instance();
        $rows = $db->fetchAll('SELECT id, code, name, key_hint, base_url, is_active, status, last_check_at, last_latency_ms, last_error, last_success_at, failures_24h,
            (api_key_enc IS NOT NULL) AS has_key FROM ai_providers ORDER BY id');
        foreach ($rows as &$r) {
            $r['operations'] = isset(self::DRIVERS[$r['code']]) ? self::DRIVERS[$r['code']]::operations() : [];
            $r['models'] = $db->fetchAll('SELECT * FROM ai_models WHERE provider_id = ? ORDER BY operation, is_default DESC, label', [$r['id']]);
            $r['failures_24h'] = (int) $db->fetchColumn('SELECT COUNT(*) FROM ai_usage_logs WHERE provider_id = ? AND success = 0 AND created_at > NOW() - INTERVAL 1 DAY', [$r['id']]);
            $r['calls_24h'] = (int) $db->fetchColumn('SELECT COUNT(*) FROM ai_usage_logs WHERE provider_id = ? AND created_at > NOW() - INTERVAL 1 DAY', [$r['id']]);
        }
        return $rows;
    }

    public static function find(int $id): array
    {
        $p = Database::instance()->fetch('SELECT * FROM ai_providers WHERE id = ?', [$id]);
        if (!$p) {
            throw new \DomainException('Fournisseur introuvable.');
        }
        return $p;
    }

    /** Modèles utilisables pour une opération : fournisseur actif, clé saisie, opération prise en charge. */
    public static function available(string $operation): array
    {
        $rows = Database::instance()->fetchAll("SELECT m.id, m.model, m.label, m.cost_mode, m.cost_input, m.cost_output, m.options, m.is_default, p.code AS provider, p.name AS provider_name, p.status
            FROM ai_models m JOIN ai_providers p ON p.id = m.provider_id
            WHERE m.operation = ? AND m.is_active = 1 AND p.is_active = 1 AND p.api_key_enc IS NOT NULL
            ORDER BY m.is_default DESC, p.id, m.label", [$operation]);
        return array_values(array_filter($rows, static fn ($r) => isset(self::DRIVERS[$r['provider']]) && in_array($operation, self::DRIVERS[$r['provider']]::operations(), true)));
    }

    /** Toutes les opérations disponibles (pour activer / désactiver les boutons de l'interface). */
    public static function capabilities(): array
    {
        $out = [];
        foreach (self::OPERATIONS as $op) {
            $out[$op] = array_map(static fn ($m) => ['id' => (int) $m['id'], 'label' => $m['label'] . ' — ' . $m['provider_name'], 'provider' => $m['provider'], 'default' => (bool) $m['is_default']], self::available($op));
        }
        return $out;
    }

    /** Modèle choisi (ou modèle par défaut) pour une opération, avec son fournisseur. */
    public static function model(string $operation, ?int $modelId = null): array
    {
        $list = self::available($operation);
        if (!$list) {
            throw new AiException('Aucun fournisseur d\'IA configuré pour cette opération. Ajoutez une clé d\'API dans IA › Fournisseurs.', 'not_configured');
        }
        if ($modelId) {
            foreach ($list as $m) {
                if ((int) $m['id'] === $modelId) {
                    return $m;
                }
            }
            throw new AiException('Modèle indisponible pour cette opération.', 'not_configured');
        }
        return $list[0];
    }

    public static function driver(string $code): AiDriver
    {
        $p = Database::instance()->fetch('SELECT * FROM ai_providers WHERE code = ?', [$code]);
        if (!$p || !isset(self::DRIVERS[$code])) {
            throw new AiException('Fournisseur inconnu.', 'config');
        }
        $key = AiCrypto::decrypt($p['api_key_enc']);
        if ($key === null || $key === '') {
            throw new AiException('Clé d\'API absente ou illisible pour ' . $p['name'] . '.', 'not_configured');
        }
        $class = self::DRIVERS[$code];
        return new $class($key, $p['base_url'] ?: null);
    }

    /** Enregistre la clé (chiffrée), l'adresse et l'état d'un fournisseur. Clé vide = inchangée. */
    public static function save(int $id, array $in): void
    {
        $p = self::find($id);
        $data = ['is_active' => !empty($in['is_active']) ? 1 : 0, 'updated_by' => Auth::id()];
        $base = trim((string) ($in['base_url'] ?? ''));
        if ($base !== '' && !preg_match('#^https://[a-z0-9.-]+(:\d+)?(/[\w./-]*)?$#i', $base) && !preg_match('#^http://(127\.0\.0\.1|localhost)(:\d+)?(/[\w./-]*)?$#i', $base)) {
            throw new \DomainException('Adresse invalide : HTTPS obligatoire.');
        }
        $data['base_url'] = $base !== '' ? rtrim($base, '/') : null;
        $key = trim((string) ($in['api_key'] ?? ''));
        $changed = false;
        if (!empty($in['clear_key'])) {
            $data += ['api_key_enc' => null, 'key_hint' => null, 'status' => 'unknown', 'is_active' => 0];
            $changed = true;
        } elseif ($key !== '') {
            if (strlen($key) < 8 || strlen($key) > 300 || preg_match('/\s/', $key)) {
                throw new \DomainException('Clé d\'API invalide.');
            }
            $data += ['api_key_enc' => AiCrypto::encrypt($key), 'key_hint' => AiCrypto::hint($key), 'status' => 'unknown'];
            $changed = true;
        }
        if ($data['is_active'] && !$changed && $p['api_key_enc'] === null) {
            throw new \DomainException('Saisissez la clé d\'API avant d\'activer ce fournisseur.');
        }
        Database::instance()->update('ai_providers', $data, 'id = :id', ['id' => $id]);
        AuditLog::log('update', 'ai', 'ai_provider', $id, 'Fournisseur IA ' . $p['name'] . ($changed ? ' — clé d\'API modifiée' : '') . ', ' . ($data['is_active'] ? 'actif' : 'inactif'));
    }

    /** Test de connexion : met à jour l'état et la latence. */
    public static function test(int $id): array
    {
        $p = self::find($id);
        $t = microtime(true);
        try {
            $r = self::driver($p['code'])->test();
            $ok = true;
            $msg = $r['message'];
        } catch (AiException $e) {
            $ok = false;
            $msg = $e->getMessage();
        }
        $ms = (int) round((microtime(true) - $t) * 1000);
        Database::instance()->update('ai_providers', ['status' => $ok ? 'ok' : 'error', 'last_check_at' => date('Y-m-d H:i:s'), 'last_latency_ms' => $ms,
            'last_error' => $ok ? null : mb_substr($msg, 0, 500)] + ($ok ? ['last_success_at' => date('Y-m-d H:i:s')] : []), 'id = :id', ['id' => $id]);
        AuditLog::log('test', 'ai', 'ai_provider', $id, 'Test de connexion ' . $p['name'] . ' : ' . ($ok ? 'OK' : 'échec'));
        return ['ok' => $ok, 'message' => $msg, 'latency_ms' => $ms];
    }

    public static function saveModel(?int $id, array $in): int
    {
        $db = Database::instance();
        $op = (string) ($in['operation'] ?? '');
        $provider = self::find((int) ($in['provider_id'] ?? 0));
        if (!in_array($op, self::OPERATIONS, true) || !in_array($op, self::DRIVERS[$provider['code']]::operations(), true)) {
            throw new \DomainException('Ce fournisseur ne propose pas cette opération.');
        }
        $model = trim((string) ($in['model'] ?? ''));
        if (!preg_match('#^[A-Za-z0-9._:/-]{2,160}$#', $model)) {
            throw new \DomainException('Identifiant de modèle invalide.');
        }
        $options = trim((string) ($in['options'] ?? ''));
        if ($options !== '' && !is_array(json_decode($options, true))) {
            throw new \DomainException('Options : JSON invalide.');
        }
        $mode = in_array($in['cost_mode'] ?? '', self::COST_MODES, true) ? $in['cost_mode'] : 'per_call';
        $data = ['provider_id' => (int) $provider['id'], 'operation' => $op, 'model' => $model, 'label' => mb_substr(trim((string) ($in['label'] ?? '')) ?: $model, 0, 120),
            'cost_mode' => $mode, 'cost_input' => max(0, (float) ($in['cost_input'] ?? 0)), 'cost_output' => max(0, (float) ($in['cost_output'] ?? 0)),
            'options' => $options !== '' ? $options : null, 'is_active' => !empty($in['is_active']) ? 1 : 0, 'is_default' => !empty($in['is_default']) ? 1 : 0];
        return $db->transaction(static function (Database $db) use ($id, $data, $op): int {
            if ($data['is_default']) {
                $db->query('UPDATE ai_models SET is_default = 0 WHERE operation = ?', [$op]);
            }
            if ($id) {
                $db->update('ai_models', $data, 'id = :id', ['id' => $id]);
            } else {
                if ($db->fetchColumn('SELECT id FROM ai_models WHERE provider_id = ? AND operation = ? AND model = ?', [$data['provider_id'], $op, $data['model']])) {
                    throw new \DomainException('Ce modèle existe déjà pour cette opération.');
                }
                $id = $db->insert('ai_models', $data);
            }
            AuditLog::log($id ? 'update' : 'create', 'ai', 'ai_model', $id, 'Modèle IA ' . $data['model'] . ' (' . $op . ')');
            return $id;
        });
    }

    public static function deleteModel(int $id): void
    {
        Database::instance()->query('DELETE FROM ai_models WHERE id = ?', [$id]);
        AuditLog::log('delete', 'ai', 'ai_model', $id, 'Modèle IA supprimé');
    }
}
