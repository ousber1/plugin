<?php
declare(strict_types=1);

namespace App\Services\Ai\Drivers;

use App\Services\Ai\AiException;
use App\Services\Ai\AiHttp;

/**
 * Replicate — modèles hébergés (agrandissement Real-ESRGAN, détourage, restauration de photos).
 * Le nom du modèle est « propriétaire/nom » (dernière version publiée) ou « propriétaire/nom:version ».
 * L'image est envoyée par l'API Files, la prédiction est suivie jusqu'à son terme ; le coût réel
 * est calculé sur le temps de calcul déclaré (metrics.predict_time).
 */
final class ReplicateDriver implements AiDriver
{
    private string $base;

    public function __construct(private string $apiKey, ?string $baseUrl = null)
    {
        $this->base = rtrim($baseUrl ?: 'https://api.replicate.com', '/');
    }

    public static function operations(): array
    {
        return ['upscale', 'remove_bg', 'restore'];
    }

    private function auth(): array
    {
        return ['Authorization' => 'Bearer ' . $this->apiKey];
    }

    public function run(string $operation, string $model, array $in): array
    {
        if (!in_array($operation, self::operations(), true) || empty($in['images'][0])) {
            throw new AiException('Opération ou image manquante pour Replicate.', 'invalid_request');
        }
        $opt = $in['options'] ?? [];
        $version = $this->version($model);
        $file = AiHttp::json(AiHttp::request('POST', $this->base . '/v1/files', $this->auth(),
            ['content' => new \CURLFile($in['images'][0], (new \finfo(FILEINFO_MIME_TYPE))->file($in['images'][0]) ?: 'image/png', 'image.png')], 120), 'Replicate');
        $imageUrl = $file['urls']['get'] ?? null;
        if (!$imageUrl) {
            throw new AiException('Replicate : envoi de l\'image refusé.', 'bad_response');
        }
        $input = [(string) ($opt['input'] ?? 'image') => $imageUrl];
        if (isset($in['scale']) || isset($opt['scale'])) {
            $input['scale'] = (int) ($in['scale'] ?? $opt['scale']);
        }
        $pred = AiHttp::json(AiHttp::request('POST', $this->base . '/v1/predictions', $this->auth() + ['Content-Type' => 'application/json', 'Prefer' => 'wait=55'],
            ['version' => $version, 'input' => $input], 90), 'Replicate');
        $deadline = time() + 240;
        while (!in_array($pred['status'] ?? '', ['succeeded', 'failed', 'canceled'], true)) {
            if (time() > $deadline || empty($pred['urls']['get'])) {
                throw new AiException('Replicate : délai dépassé, la prédiction n\'est pas terminée.', 'timeout');
            }
            sleep(2);
            $pred = AiHttp::json(AiHttp::request('GET', $pred['urls']['get'], $this->auth(), null, 30), 'Replicate');
        }
        if (($pred['status'] ?? '') !== 'succeeded') {
            throw new AiException('Replicate : échec — ' . mb_substr((string) ($pred['error'] ?? 'inconnu'), 0, 300), 'provider_error');
        }
        $out = $pred['output'] ?? null;
        $urls = is_array($out) ? array_values(array_filter($out, 'is_string')) : (is_string($out) ? [$out] : []);
        $images = [];
        foreach (array_slice($urls, 0, 4) as $u) {
            [$st, $h, $bytes] = AiHttp::request('GET', $u, [], null, 120);
            if ($st === 200 && $bytes !== '') {
                $images[] = ['bytes' => $bytes, 'mime' => explode(';', $h['content-type'] ?? 'image/png')[0]];
            }
        }
        if (!$images) {
            throw new AiException('Replicate n\'a renvoyé aucune image.', 'bad_response');
        }
        $seconds = isset($pred['metrics']['predict_time']) ? (float) $pred['metrics']['predict_time'] : null;
        return ['images' => $images, 'text' => null, 'data' => null, 'served_model' => $model,
            'usage' => ['input_tokens' => null, 'output_tokens' => null, 'units' => $seconds, 'images' => count($images)]];
    }

    /** Version à utiliser : explicite (« :version ») ou dernière version publiée du modèle. */
    private function version(string $model): string
    {
        if (str_contains($model, ':')) {
            return substr($model, strpos($model, ':') + 1);
        }
        if (!preg_match('#^[a-z0-9_.-]+/[a-z0-9_.-]+$#i', $model)) {
            throw new AiException('Nom de modèle Replicate invalide (propriétaire/nom).', 'config');
        }
        $m = AiHttp::json(AiHttp::request('GET', $this->base . '/v1/models/' . $model, $this->auth(), null, 30), 'Replicate');
        $v = $m['latest_version']['id'] ?? null;
        if (!$v) {
            throw new AiException('Replicate : aucune version publiée pour ' . $model . '.', 'not_found');
        }
        return (string) $v;
    }

    public function test(): array
    {
        $a = AiHttp::json(AiHttp::request('GET', $this->base . '/v1/account', $this->auth(), null, 20), 'Replicate');
        return ['ok' => true, 'message' => 'Clé valide (compte ' . ($a['username'] ?? '?') . ').'];
    }
}
