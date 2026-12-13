<?php
declare(strict_types=1);

namespace App\Services\Ai\Drivers;

use Anthropic\Client;
use Anthropic\Core\Exceptions\APIConnectionException;
use Anthropic\Core\Exceptions\APIStatusException;
use Anthropic\Core\Exceptions\AuthenticationException;
use Anthropic\Core\Exceptions\PermissionDeniedException;
use Anthropic\Core\Exceptions\RateLimitException;
use App\Services\Ai\AiCrypto;
use App\Services\Ai\AiException;

/**
 * Anthropic Claude — rédaction publicitaire (SDK PHP officiel, API Messages).
 * Sortie structurée (JSON Schema) pour obtenir des variantes exploitables ; effort réglable par modèle.
 * Sur Claude Opus 5.5 / Sonnet 5.5, le repli côté serveur (« fallbacks ») est activé : si la requête
 * est refusée par un filtre de sécurité, Anthropic la rejoue sur un modèle de repli.
 */
final class AnthropicDriver implements AiDriver
{
    private Client $client;

    public function __construct(private string $apiKey, ?string $baseUrl = null)
    {
        require_once BASE_PATH . '/vendor/autoload.php';
        $this->client = new Client(apiKey: $apiKey, baseUrl: $baseUrl ?: null, requestOptions: ['timeout' => 120.0, 'maxRetries' => 1]);
    }

    public static function operations(): array
    {
        return ['text'];
    }

    public function run(string $operation, string $model, array $in): array
    {
        if ($operation !== 'text') {
            throw new AiException('Opération non prise en charge par Anthropic.', 'unsupported');
        }
        $opt = $in['options'] ?? [];
        $outputConfig = ['effort' => in_array($opt['effort'] ?? 'low', ['low', 'medium', 'high'], true) ? ($opt['effort'] ?? 'low') : 'low'];
        if (!empty($in['schema'])) {
            $outputConfig['format'] = ['type' => 'json_schema', 'schema' => $in['schema']];
        }
        $args = [
            'maxTokens' => max(256, min(16000, (int) ($in['max_tokens'] ?? 4000))),
            'messages' => [['role' => 'user', 'content' => (string) $in['prompt']]],
            'model' => $model,
            'outputConfig' => $outputConfig,
        ];
        if (!empty($in['system'])) {
            $args['system'] = (string) $in['system'];
        }
        if (in_array($model, ['claude-opus-5-5', 'claude-sonnet-5-5', 'claude-fable-5-2', 'claude-opus-5'], true)) {
            $args['fallbacks'] = 'default';
            $args['betas'] = ['server-side-fallback-2026-07-01'];
        }
        try {
            $msg = $this->client->beta->messages->create(...$args);
        } catch (\Throwable $e) {
            throw $this->wrap($e);
        }
        if (($msg->stopReason ?? null) === 'refusal') {
            throw new AiException('Anthropic a refusé cette demande (filtre de sécurité). Reformulez le brief.', 'refusal');
        }
        $text = '';
        foreach ($msg->content as $block) {
            if (($block->type ?? '') === 'text') {
                $text .= $block->text;
            }
        }
        if (($msg->stopReason ?? null) === 'max_tokens') {
            throw new AiException('Texte tronqué (longueur maximale atteinte) : demandez moins de variantes ou un texte plus court.', 'truncated');
        }
        $data = null;
        if (!empty($in['schema'])) {
            $data = json_decode($text, true);
            if (!is_array($data)) {
                throw new AiException('Anthropic : réponse JSON illisible.', 'bad_response');
            }
        }
        return ['images' => [], 'text' => $text, 'data' => $data, 'served_model' => (string) ($msg->model ?? $model),
            'usage' => ['input_tokens' => (int) $msg->usage->inputTokens, 'output_tokens' => (int) $msg->usage->outputTokens, 'units' => null, 'images' => 0]];
    }

    public function test(): array
    {
        try {
            $n = 0;
            foreach ($this->client->models->list(limit: 20)->getItems() as $m) {
                $n++;
            }
        } catch (\Throwable $e) {
            throw $this->wrap($e);
        }
        return ['ok' => true, 'message' => 'Clé valide. ' . $n . ' modèle(s) Claude accessibles.'];
    }

    /** Erreurs du SDK, de la plus précise à la plus générale, en message affichable (sans clé). */
    private function wrap(\Throwable $e): AiException
    {
        $msg = AiCrypto::scrub($e->getMessage(), $this->apiKey);
        return match (true) {
            $e instanceof AuthenticationException, $e instanceof PermissionDeniedException => new AiException('Anthropic : clé refusée. Vérifiez la clé d\'API. ' . $msg, 'auth', 401),
            $e instanceof RateLimitException => new AiException('Anthropic : limite de débit atteinte, réessayez dans un instant.', 'rate_limit', 429),
            $e instanceof APIStatusException => new AiException('Anthropic (HTTP ' . (int) $e->status . ') : ' . $msg, (int) $e->status >= 500 ? 'provider_down' : 'invalid_request', (int) $e->status),
            $e instanceof APIConnectionException => new AiException('Anthropic injoignable : ' . $msg, 'network'),
            $e instanceof AiException => $e,
            default => new AiException('Anthropic : ' . $msg, 'provider_error'),
        };
    }
}
