<?php
declare(strict_types=1);

namespace App\Services\Ai\Drivers;

use App\Services\Ai\AiException;
use App\Services\Ai\AiHttp;

/**
 * remove.bg — détourage (PNG transparent). Les crédits facturés sont lus dans l'en-tête
 * X-Credits-Charged. Note : remove.bg annonce sa fermeture au profit de Leonardo.ai ;
 * vérifiez la disponibilité avec « Tester la connexion ».
 */
final class RemoveBgDriver implements AiDriver
{
    private string $base;

    public function __construct(private string $apiKey, ?string $baseUrl = null)
    {
        $this->base = rtrim($baseUrl ?: 'https://api.remove.bg', '/');
    }

    public static function operations(): array
    {
        return ['remove_bg'];
    }

    public function run(string $operation, string $model, array $in): array
    {
        if ($operation !== 'remove_bg' || empty($in['images'][0])) {
            throw new AiException('Image manquante pour le détourage.', 'invalid_request');
        }
        $size = (string) (($in['options']['size'] ?? 'auto'));
        [$st, $h, $body] = AiHttp::request('POST', $this->base . '/v1.0/removebg', ['X-Api-Key' => $this->apiKey, 'Accept' => 'image/png'],
            ['image_file' => new \CURLFile($in['images'][0]), 'size' => in_array($size, ['auto', 'preview', 'full', '4k'], true) ? $size : 'auto', 'format' => 'png'], 120);
        if ($st !== 200) {
            $data = json_decode($body, true);
            throw AiHttp::error($st, is_array($data) ? $data : [], $body, 'remove.bg');
        }
        $credits = isset($h['x-credits-charged']) ? (float) $h['x-credits-charged'] : null;
        return ['images' => [['bytes' => $body, 'mime' => 'image/png']], 'text' => null, 'data' => null, 'served_model' => 'removebg',
            'usage' => ['input_tokens' => null, 'output_tokens' => null, 'units' => $credits, 'images' => 1]];
    }

    public function test(): array
    {
        $a = AiHttp::json(AiHttp::request('GET', $this->base . '/v1.0/account', ['X-Api-Key' => $this->apiKey], null, 20), 'remove.bg');
        $c = $a['data']['attributes']['credits']['total'] ?? null;
        return ['ok' => true, 'message' => 'Clé valide.' . ($c !== null ? ' Crédits disponibles : ' . $c . '.' : '')];
    }
}
