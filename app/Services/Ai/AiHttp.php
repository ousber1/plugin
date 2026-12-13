<?php
declare(strict_types=1);

namespace App\Services\Ai;

/**
 * Appels HTTPS aux fournisseurs (cURL). Corps JSON, multipart (CURLFile) ou brut.
 * Retourne [statut, en-têtes (minuscules), corps]. Ne journalise jamais les en-têtes d'authentification.
 */
final class AiHttp
{
    /** @return array{0:int,1:array<string,string>,2:string} */
    public static function request(string $method, string $url, array $headers = [], mixed $body = null, int $timeout = 150): array
    {
        if (!preg_match('#^https?://#i', $url)) {
            throw new AiException('Adresse du fournisseur invalide.', 'config');
        }
        $ch = curl_init($url);
        $respHeaders = [];
        $h = [];
        foreach ($headers as $k => $v) {
            $h[] = $k . ': ' . $v;
        }
        if (is_array($body) && self::isJson($headers)) {
            $body = json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $h,
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS | CURLPROTO_HTTP,
            CURLOPT_NOPROXY => 'localhost,127.0.0.1',
            CURLOPT_USERAGENT => 'HO-CREATIVE-ERP/1.0',
            CURLOPT_HEADERFUNCTION => static function ($c, string $line) use (&$respHeaders): int {
                $p = strpos($line, ':');
                if ($p !== false) {
                    $respHeaders[strtolower(trim(substr($line, 0, $p)))] = trim(substr($line, $p + 1));
                }
                return strlen($line);
            },
        ]);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }
        $out = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        if ($out === false) {
            throw new AiException('Fournisseur injoignable : ' . ($err ?: 'erreur réseau') . '.', 'network');
        }
        return [$status, $respHeaders, (string) $out];
    }

    private static function isJson(array $headers): bool
    {
        foreach ($headers as $k => $v) {
            if (strtolower($k) === 'content-type' && str_contains(strtolower($v), 'json')) {
                return true;
            }
        }
        return false;
    }

    /** Décode une réponse JSON ; lève une erreur lisible pour les statuts 4xx / 5xx. */
    public static function json(array $resp, string $provider): array
    {
        [$status, , $body] = $resp;
        $data = json_decode($body, true);
        if ($status >= 400) {
            throw self::error($status, is_array($data) ? $data : [], $body, $provider);
        }
        if (!is_array($data)) {
            throw new AiException($provider . ' : réponse illisible.', 'bad_response', $status);
        }
        return $data;
    }

    public static function error(int $status, array $data, string $body, string $provider): AiException
    {
        $msg = $data['error']['message'] ?? $data['detail'] ?? $data['errors'][0]['detail'] ?? $data['errors'][0]['title'] ?? $data['message'] ?? $data['title'] ?? null;
        if (is_array($msg)) {
            $msg = json_encode($msg, JSON_UNESCAPED_UNICODE);
        }
        $msg = $msg ?: mb_substr(strip_tags($body), 0, 200);
        $code = match (true) {
            $status === 401, $status === 403 => 'auth',
            $status === 402 => 'billing',
            $status === 429 => 'rate_limit',
            $status === 400, $status === 422 => 'invalid_request',
            $status === 404, $status === 410 => 'not_found',
            $status >= 500 => 'provider_down',
            default => 'provider_error',
        };
        $hint = match ($code) {
            'auth' => ' Vérifiez la clé d\'API.',
            'billing' => ' Crédit épuisé chez le fournisseur.',
            'rate_limit' => ' Limite de débit atteinte : réessayez dans un instant.',
            'not_found' => ' Modèle ou service introuvable (retiré ?).',
            default => '',
        };
        return new AiException($provider . ' (HTTP ' . $status . ') : ' . AiCrypto::scrub((string) $msg) . $hint, $code, $status);
    }

    public static function dataUrl(string $path): string
    {
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($path) ?: 'image/png';
        return 'data:' . $mime . ';base64,' . base64_encode((string) file_get_contents($path));
    }
}
