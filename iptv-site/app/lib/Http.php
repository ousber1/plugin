<?php
declare(strict_types=1);

namespace App;

/** Outbound HTTPS client (cURL) with host allowlist, no redirects, response cap. */
final class Http
{
    public static function isHttps(): bool
    {
        return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
            || (($_SERVER['SERVER_PORT'] ?? '') === '443');
    }

    /**
     * @return array{code:int, body:string, json:?array, error:string, errno:int}
     */
    public static function request(string $method, string $url, array $headers = [], ?string $body = null, int $timeout = 20, int $maxBytes = 2097152): array
    {
        $p     = parse_url($url);
        $host  = strtolower((string) ($p['host'] ?? ''));
        $https = strtolower((string) ($p['scheme'] ?? '')) === 'https';
        $extra = (array) (CONFIG['http_test_hosts'] ?? []); // Test-only override, never set in production.
        if ((!$https && !in_array($host, $extra, true)) || $host === '' || isset($p['user'])) {
            return ['code' => 0, 'body' => '', 'json' => null, 'error' => 'Refused: only plain HTTPS URLs are allowed.', 'errno' => -1];
        }
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HTTPHEADER     => array_merge(self::hasHeader($headers, 'Accept') ? [] : ['Accept: application/json'], ['User-Agent: StreamSite/1.0'], $headers),
            CURLOPT_PROTOCOLS      => CURLPROTO_HTTPS | (in_array($host, $extra, true) ? CURLPROTO_HTTP : 0),
            CURLOPT_MAXFILESIZE    => $maxBytes,
        ]);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }
        $resp  = curl_exec($ch);
        $errno = curl_errno($ch);
        $err   = curl_error($ch);
        $code  = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        $text = is_string($resp) ? $resp : '';
        $json = json_decode($text, true);
        return ['code' => $code, 'body' => $text, 'json' => is_array($json) ? $json : null, 'error' => $err, 'errno' => $errno];
    }

    private static function hasHeader(array $headers, string $name): bool
    {
        foreach ($headers as $h) {
            if (stripos((string) $h, $name . ':') === 0) {
                return true;
            }
        }
        return false;
    }

    /** cURL errors where the request never reached the server (safe to retry). */
    public static function notSent(int $errno): bool
    {
        return in_array($errno, [-1, 6, 7, 35, 60], true);
    }
}
