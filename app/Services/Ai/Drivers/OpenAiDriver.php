<?php
declare(strict_types=1);

namespace App\Services\Ai\Drivers;

use App\Services\Ai\AiException;
use App\Services\Ai\AiHttp;

/**
 * OpenAI — API Images (modèles GPT Image) : génération (/v1/images/generations) et retouche
 * guidée par un texte (/v1/images/edits : jusqu'à 16 images, masque facultatif, fond transparent,
 * fidélité d'entrée). L'ancien point d'accès /images/variations est retiré : les variantes passent
 * par une retouche. Réponse en base64 (data[].b64_json) avec l'usage en jetons.
 */
final class OpenAiDriver implements AiDriver
{
    private string $base;

    public function __construct(private string $apiKey, ?string $baseUrl = null)
    {
        $this->base = rtrim($baseUrl ?: 'https://api.openai.com', '/');
    }

    public static function operations(): array
    {
        return ['text_to_image', 'image_edit'];
    }

    private function headers(): array
    {
        return ['Authorization' => 'Bearer ' . $this->apiKey, 'Content-Type' => 'application/json'];
    }

    public function run(string $operation, string $model, array $in): array
    {
        $opt = $in['options'] ?? [];
        $body = [
            'model' => $model,
            'prompt' => (string) $in['prompt'],
            'n' => max(1, min(4, (int) ($in['n'] ?? 1))),
            'size' => self::size((string) ($in['size'] ?? 'auto')),
            'quality' => in_array($in['quality'] ?? $opt['quality'] ?? 'auto', ['auto', 'low', 'medium', 'high'], true) ? ($in['quality'] ?? $opt['quality'] ?? 'auto') : 'auto',
            'output_format' => 'png',
        ];
        $bg = (string) ($in['background'] ?? 'auto');
        if (in_array($bg, ['transparent', 'opaque'], true)) {
            $body['background'] = $bg;
        }
        if ($operation === 'image_edit') {
            if (empty($in['images'])) {
                throw new AiException('Une image source est nécessaire pour la retouche.', 'invalid_request');
            }
            $body['images'] = array_map(static fn (string $p) => ['image_url' => AiHttp::dataUrl($p)], array_slice($in['images'], 0, 16));
            if (!empty($in['mask'])) {
                $body['mask'] = ['image_url' => AiHttp::dataUrl($in['mask'])];
            }
            if (!empty($opt['input_fidelity']) && !str_starts_with($model, 'gpt-image-2')) {
                $body['input_fidelity'] = $opt['input_fidelity'];
            }
            $url = $this->base . '/v1/images/edits';
        } elseif ($operation === 'text_to_image') {
            $url = $this->base . '/v1/images/generations';
        } else {
            throw new AiException('Opération non prise en charge par OpenAI.', 'unsupported');
        }
        $data = AiHttp::json(AiHttp::request('POST', $url, $this->headers(), $body, 240), 'OpenAI');
        $images = [];
        foreach ($data['data'] ?? [] as $d) {
            if (!empty($d['b64_json'])) {
                $bytes = base64_decode((string) $d['b64_json'], true);
                if ($bytes !== false && $bytes !== '') {
                    $images[] = ['bytes' => $bytes, 'mime' => 'image/png', 'revised_prompt' => $d['revised_prompt'] ?? null];
                }
            }
        }
        if (!$images) {
            throw new AiException('OpenAI n\'a renvoyé aucune image.', 'bad_response');
        }
        $u = $data['usage'] ?? [];
        return ['images' => $images, 'text' => null, 'data' => null, 'served_model' => $data['model'] ?? $model,
            'usage' => ['input_tokens' => $u['input_tokens'] ?? null, 'output_tokens' => $u['output_tokens'] ?? null, 'units' => null, 'images' => count($images)]];
    }

    /** Tailles prises en charge par tous les modèles GPT Image : carré, paysage, portrait (ou « auto »). */
    public static function size(string $size): string
    {
        return in_array($size, ['auto', '1024x1024', '1536x1024', '1024x1536'], true) ? $size : 'auto';
    }

    /** Taille la plus proche d'un rapport largeur / hauteur. */
    public static function sizeFor(float $ratio): string
    {
        return $ratio > 1.2 ? '1536x1024' : ($ratio < 0.83 ? '1024x1536' : '1024x1024');
    }

    public function test(): array
    {
        $data = AiHttp::json(AiHttp::request('GET', $this->base . '/v1/models', ['Authorization' => 'Bearer ' . $this->apiKey], null, 20), 'OpenAI');
        $ids = array_column($data['data'] ?? [], 'id');
        $img = array_values(array_filter($ids, static fn ($i) => str_starts_with((string) $i, 'gpt-image')));
        return ['ok' => true, 'message' => 'Clé valide. Modèles d\'image accessibles : ' . ($img ? implode(', ', array_slice($img, 0, 8)) : 'aucun listé')];
    }
}
