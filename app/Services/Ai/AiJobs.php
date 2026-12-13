<?php
declare(strict_types=1);

namespace App\Services\Ai;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Logger;
use App\Core\Settings;

/**
 * File des tâches d'IA. Une demande crée une tâche « queued » (budget, limites et modèle vérifiés),
 * puis elle est exécutée hors de la requête de l'utilisateur : requête détachée lancée par le
 * navigateur (session libérée, connexion fermée si FastCGI) ou tâche planifiée (cron) pour les
 * tâches restées en attente. Un verrou sur le statut garantit une seule exécution par tâche.
 * Chaque appel est journalisé (ai_usage_logs) avec l'usage réel renvoyé par le fournisseur.
 */
final class AiJobs
{
    public const MAX_IMAGES = 4;

    /** Crée une tâche. $in : operation, project_id, model_id, prompt, system, params, input_asset_ids, mask_path, schema… */
    public static function dispatch(array $in): int
    {
        $db = Database::instance();
        $op = (string) ($in['operation'] ?? '');
        if (!in_array($op, AiProviders::OPERATIONS, true)) {
            throw new AiException('Opération d\'IA inconnue.', 'invalid_request');
        }
        $model = AiProviders::model($op, !empty($in['model_id']) ? (int) $in['model_id'] : null);
        $prompt = trim((string) ($in['prompt'] ?? ''));
        if (in_array($op, ['text_to_image', 'image_edit', 'text'], true) && mb_strlen($prompt) < 3) {
            throw new AiException('Décrivez votre demande (texte trop court).', 'invalid_request');
        }
        if (mb_strlen($prompt) > 12000) {
            throw new AiException('Texte trop long (12 000 caractères maximum).', 'invalid_request');
        }
        $params = is_array($in['params'] ?? null) ? $in['params'] : [];
        $params['n'] = max(1, min(self::MAX_IMAGES, (int) ($params['n'] ?? 1)));
        $est = self::estimate($model, $op, $prompt, $params);
        self::checkLimits($est);
        $pid = !empty($in['project_id']) ? (int) $in['project_id'] : null;
        $assets = array_values(array_map('intval', (array) ($in['input_asset_ids'] ?? [])));
        if ($pid && $assets) {
            $ok = (int) $db->fetchColumn('SELECT COUNT(*) FROM ai_design_assets WHERE project_id = ? AND deleted_at IS NULL AND id IN (' . implode(',', array_fill(0, count($assets), '?')) . ')', array_merge([$pid], $assets));
            if ($ok !== count($assets)) {
                throw new AiException('Image source introuvable dans ce projet.', 'invalid_request');
            }
        } elseif ($assets) {
            throw new AiException('Une image source doit appartenir à un projet.', 'invalid_request');
        }
        if (in_array($op, ['image_edit', 'remove_bg', 'upscale', 'restore'], true) && !$assets) {
            throw new AiException('Choisissez l\'image à traiter.', 'invalid_request');
        }
        $params += ['input_asset_ids' => $assets, 'mask_path' => $in['mask_path'] ?? null, 'system' => $in['system'] ?? null,
            'schema' => $in['schema'] ?? null, 'max_tokens' => $in['max_tokens'] ?? null, 'asset_kind' => $in['asset_kind'] ?? null, 'label' => $in['label'] ?? null];
        return $db->insert('ai_generation_jobs', [
            'project_id' => $pid, 'user_id' => Auth::id(), 'provider_id' => (int) $db->fetchColumn('SELECT id FROM ai_providers WHERE code = ?', [$model['provider']]),
            'model' => $model['model'], 'operation' => $op, 'prompt' => $prompt !== '' ? $prompt : null,
            'params' => json_encode($params + ['model_id' => (int) $model['id']], JSON_UNESCAPED_UNICODE), 'input_asset_id' => $assets[0] ?? null,
            'est_cost_usd' => $est,
        ]);
    }

    /** Coût estimé (USD) selon le tarif du modèle. */
    public static function estimate(array $model, string $op, string $prompt, array $params): float
    {
        $ci = (float) $model['cost_input'];
        $co = (float) $model['cost_output'];
        return round(match ($model['cost_mode']) {
            'per_image' => $ci * max(1, (int) ($params['n'] ?? 1)),
            'per_mtok' => ($ci * (mb_strlen($prompt) / 3 + 600) + $co * min(4000, (int) ($params['max_tokens'] ?? 2500)) * 0.6) / 1_000_000,
            'per_second' => $ci * 12,
            default => $ci,
        }, 6);
    }

    /** Coût réel (USD) à partir de l'usage déclaré, quand le fournisseur le communique. */
    public static function actual(array $model, array $usage): ?float
    {
        return match ($model['cost_mode']) {
            'per_mtok' => isset($usage['input_tokens'], $usage['output_tokens'])
                ? round(((int) $usage['input_tokens'] * (float) $model['cost_input'] + (int) $usage['output_tokens'] * (float) $model['cost_output']) / 1_000_000, 6) : null,
            'per_second' => isset($usage['units']) ? round((float) $usage['units'] * (float) $model['cost_input'], 6) : null,
            'per_call' => isset($usage['units']) ? round((float) $usage['units'] * (float) $model['cost_input'], 6) : null,
            'per_image' => null,
            default => null,
        };
    }

    public static function rate(): float
    {
        return max(0.01, (float) Settings::get('ai_usd_rate', 10));
    }

    /** Budgets quotidien / mensuel (MAD) et nombre de tâches par employé et par jour. */
    public static function checkLimits(float $estUsd): void
    {
        $db = Database::instance();
        $rate = self::rate();
        $pendingMad = (float) $db->fetchColumn("SELECT COALESCE(SUM(est_cost_usd), 0) FROM ai_generation_jobs WHERE status IN ('queued','running')") * $rate;
        $estMad = $estUsd * $rate;
        $day = (float) $db->fetchColumn('SELECT COALESCE(SUM(cost_mad), 0) FROM ai_usage_logs WHERE created_at >= CURDATE()');
        $month = (float) $db->fetchColumn("SELECT COALESCE(SUM(cost_mad), 0) FROM ai_usage_logs WHERE created_at >= DATE_FORMAT(CURDATE(), '%Y-%m-01')");
        $dayLimit = (float) Settings::get('ai_daily_budget_mad', 100);
        $monthLimit = (float) Settings::get('ai_monthly_budget_mad', 1500);
        if ($dayLimit > 0 && $day + $pendingMad + $estMad > $dayLimit) {
            throw new AiException(sprintf('Budget IA du jour atteint (%s / %s MAD). Un administrateur peut l\'augmenter dans IA › Utilisation & coûts.', number_format($day, 2, ',', ' '), number_format($dayLimit, 2, ',', ' ')), 'budget');
        }
        if ($monthLimit > 0 && $month + $pendingMad + $estMad > $monthLimit) {
            throw new AiException(sprintf('Budget IA du mois atteint (%s / %s MAD).', number_format($month, 2, ',', ' '), number_format($monthLimit, 2, ',', ' ')), 'budget');
        }
        $perUser = (int) Settings::get('ai_user_daily_jobs', 60);
        if ($perUser > 0 && Auth::id()) {
            $n = (int) $db->fetchColumn('SELECT COUNT(*) FROM ai_generation_jobs WHERE user_id = ? AND created_at >= CURDATE()', [Auth::id()]);
            if ($n >= $perUser) {
                throw new AiException('Limite quotidienne de ' . $perUser . ' demandes d\'IA atteinte pour votre compte.', 'limit');
            }
        }
    }

    public static function find(int $id): ?array
    {
        return Database::instance()->fetch('SELECT * FROM ai_generation_jobs WHERE id = ?', [$id]);
    }

    /** Exécute une tâche en attente (sans effet si elle est déjà prise ou terminée). */
    public static function run(int $id): array
    {
        $db = Database::instance();
        $claimed = $db->query("UPDATE ai_generation_jobs SET status = 'running', started_at = NOW(), attempts = attempts + 1 WHERE id = ? AND status = 'queued'", [$id])->rowCount();
        $job = self::find($id);
        if (!$job) {
            throw new AiException('Tâche introuvable.', 'not_found');
        }
        if ($claimed !== 1) {
            return $job;
        }
        @set_time_limit(300);
        $params = json_decode((string) $job['params'], true) ?: [];
        $model = $db->fetch('SELECT m.*, p.code AS provider FROM ai_models m JOIN ai_providers p ON p.id = m.provider_id WHERE m.id = ?', [(int) ($params['model_id'] ?? 0)]);
        $project = $job['project_id'] ? $db->fetch('SELECT id, customer_id FROM ai_design_projects WHERE id = ?', [$job['project_id']]) : null;
        $t = microtime(true);
        $usage = [];
        try {
            if (!$model) {
                throw new AiException('Modèle supprimé depuis la demande.', 'not_configured');
            }
            $paths = [];
            foreach ((array) ($params['input_asset_ids'] ?? []) as $aid) {
                $paths[] = AiDesign::assetPath((int) $aid);
            }
            $mask = !empty($params['mask_path']) && AiDesign::safeRel((string) $params['mask_path']) ? BASE_PATH . '/storage/uploads/' . $params['mask_path'] : null;
            $options = json_decode((string) ($model['options'] ?? ''), true) ?: [];
            $res = AiProviders::driver($model['provider'])->run($job['operation'], $model['model'], [
                'prompt' => (string) $job['prompt'], 'system' => $params['system'] ?? null, 'images' => $paths, 'mask' => $mask,
                'n' => $params['n'] ?? 1, 'size' => $params['size'] ?? 'auto', 'quality' => $params['quality'] ?? null, 'background' => $params['background'] ?? 'auto',
                'scale' => $params['scale'] ?? null, 'schema' => $params['schema'] ?? null, 'max_tokens' => $params['max_tokens'] ?? null, 'options' => $options,
            ]);
            $usage = $res['usage'] ?? [];
            $assets = [];
            if ($job['project_id'] && !empty($res['images'])) {
                $kind = (string) ($params['asset_kind'] ?? ($job['operation'] === 'text_to_image' ? 'generated' : 'edited'));
                foreach ($res['images'] as $i => $img) {
                    $assets[] = AiDesign::storeAsset((int) $job['project_id'], $img['bytes'], $kind, [
                        'label' => ($params['label'] ?? null) ?: self::label($job['operation']) . (count($res['images']) > 1 ? ' ' . ($i + 1) : ''),
                        'parent_id' => $job['input_asset_id'], 'job_id' => (int) $job['id'], 'operation' => $job['operation'],
                        'prompt' => $job['prompt'], 'created_by' => $job['user_id'],
                    ]);
                }
            }
            $result = ['assets' => $assets, 'text' => $res['text'] ?? null, 'data' => $res['data'] ?? null, 'served_model' => $res['served_model'] ?? null];
            $db->update('ai_generation_jobs', ['status' => 'succeeded', 'finished_at' => date('Y-m-d H:i:s'), 'error' => null,
                'result' => json_encode($result, JSON_UNESCAPED_UNICODE)], 'id = :id', ['id' => $id]);
            $db->query("UPDATE ai_providers SET last_success_at = NOW(), status = 'ok', last_error = NULL WHERE id = ?", [$job['provider_id']]);
            self::log($job, $model, $usage, true, null, $t, $project, $params);
        } catch (\Throwable $e) {
            $msg = $e instanceof AiException ? $e->getMessage() : 'Erreur interne pendant la tâche d\'IA.';
            if (!$e instanceof AiException) {
                Logger::error('Tâche IA #' . $id . ' : ' . $e->getMessage(), ['file' => $e->getFile(), 'line' => $e->getLine()]);
            }
            $db->update('ai_generation_jobs', ['status' => 'failed', 'finished_at' => date('Y-m-d H:i:s'), 'error' => mb_substr($msg, 0, 1000)], 'id = :id', ['id' => $id]);
            if ($job['provider_id'] && $e instanceof AiException && in_array($e->errorCode, ['auth', 'billing', 'network', 'provider_down', 'not_found'], true)) {
                $db->query("UPDATE ai_providers SET status = 'error', last_error = ? WHERE id = ?", [mb_substr($msg, 0, 500), $job['provider_id']]);
            }
            if ($model) {
                self::log($job, $model, $usage, false, $e instanceof AiException ? $e->errorCode : 'internal', $t, $project, $params);
            }
        }
        if ($job['project_id']) {
            $db->query("UPDATE ai_design_projects SET status = IF(status = 'draft', 'in_progress', status) WHERE id = ?", [$job['project_id']]);
        }
        return self::find($id);
    }

    private static function log(array $job, array $model, array $usage, bool $ok, ?string $err, float $t, ?array $project, array $params): void
    {
        $est = $ok ? (float) $job['est_cost_usd'] : 0.0;
        $actual = $ok ? self::actual($model, $usage) : null;
        if ($ok && $model['cost_mode'] === 'per_image' && isset($usage['images'])) {
            $est = round((float) $model['cost_input'] * (int) $usage['images'], 6);
        }
        Database::instance()->insert('ai_usage_logs', [
            'job_id' => (int) $job['id'], 'provider_id' => $job['provider_id'], 'provider_code' => (string) $model['provider'], 'model' => (string) $model['model'],
            'operation' => (string) $job['operation'], 'user_id' => $job['user_id'], 'customer_id' => $project['customer_id'] ?? null, 'project_id' => $job['project_id'],
            'success' => $ok ? 1 : 0, 'images' => (int) ($usage['images'] ?? 0), 'image_size' => isset($params['size']) ? mb_substr((string) $params['size'], 0, 20) : null,
            'input_tokens' => $usage['input_tokens'] ?? null, 'output_tokens' => $usage['output_tokens'] ?? null, 'units' => $usage['units'] ?? null,
            'est_cost_usd' => $est, 'actual_cost_usd' => $actual, 'cost_mad' => round(($actual ?? $est) * self::rate(), 4),
            'duration_ms' => (int) round((microtime(true) - $t) * 1000), 'error_code' => $err,
        ]);
    }

    public static function label(string $op): string
    {
        return ['text_to_image' => 'Concept IA', 'image_edit' => 'Retouche IA', 'remove_bg' => 'Détourage', 'upscale' => 'Agrandissement IA', 'restore' => 'Restauration', 'text' => 'Texte'][$op] ?? $op;
    }

    /** Tâches restées en attente (navigateur fermé) et tâches bloquées : exécutées par la tâche planifiée. */
    public static function processPending(int $limit = 5): string
    {
        $db = Database::instance();
        $stale = $db->query("UPDATE ai_generation_jobs SET status = 'failed', finished_at = NOW(), error = 'Tâche interrompue (délai dépassé).' WHERE status = 'running' AND started_at < NOW() - INTERVAL 15 MINUTE")->rowCount();
        $ids = $db->fetchAll("SELECT id FROM ai_generation_jobs WHERE status = 'queued' AND created_at < NOW() - INTERVAL 1 MINUTE ORDER BY id LIMIT " . max(1, $limit));
        $done = 0;
        foreach ($ids as $r) {
            self::run((int) $r['id']);
            $done++;
        }
        return $done . ' exécutée(s), ' . $stale . ' interrompue(s)';
    }

    /** Vue JSON d'une tâche pour le navigateur (avec les fichiers produits). */
    public static function view(array $job): array
    {
        $r = json_decode((string) ($job['result'] ?? ''), true) ?: [];
        $assets = [];
        foreach ((array) ($r['assets'] ?? []) as $aid) {
            $a = AiDesign::asset((int) $aid);
            if ($a) {
                $assets[] = AiDesign::assetView($a);
            }
        }
        return ['id' => (int) $job['id'], 'status' => $job['status'], 'operation' => $job['operation'], 'model' => $job['model'], 'error' => $job['error'],
            'assets' => $assets, 'text' => $r['text'] ?? null, 'data' => $r['data'] ?? null, 'served_model' => $r['served_model'] ?? null,
            'est_cost_mad' => round((float) $job['est_cost_usd'] * self::rate(), 2)];
    }
}
