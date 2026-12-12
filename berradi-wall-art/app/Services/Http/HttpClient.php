<?php

declare(strict_types=1);

namespace App\Services\Http;

/**
 * Small JSON HTTP client (cURL) for provider APIs (YouCan Pay, YouCan Ship).
 * Tests can replace the transport with fake(): every call then goes to the given closure.
 */
final class HttpClient
{
    /** @var (\Closure(string,string,array<string,string>,?array<string,mixed>):array{status:int,json:mixed,body:string})|null */
    private static ?\Closure $fake = null;

    /** Tests only. */
    public static function fake(?\Closure $handler): void
    {
        self::$fake = $handler;
    }

    /**
     * @param array<string,string>      $headers
     * @param array<string,mixed>|null  $json    request body sent as JSON (null = no body)
     * @return array{status:int,json:mixed,body:string}
     * @throws HttpException on network failure (no answer at all)
     */
    public static function request(string $method, string $url, array $headers = [], ?array $json = null, int $timeout = 20): array
    {
        if (self::$fake !== null) {
            return (self::$fake)($method, $url, $headers, $json);
        }
        $lines = ['Accept: application/json'];
        foreach ($headers as $k => $v) {
            $lines[] = $k . ': ' . $v;
        }
        $ch = curl_init($url);
        $opts = [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_USERAGENT => 'BerradiWallArt/' . (string) \App\Core\Config::get('app.version', '1'),
        ];
        if ($json !== null) {
            $opts[CURLOPT_POSTFIELDS] = (string) json_encode($json, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $lines[] = 'Content-Type: application/json';
        }
        $opts[CURLOPT_HTTPHEADER] = $lines;
        curl_setopt_array($ch, $opts);
        $out = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        if ($out === false) {
            throw new HttpException('network: ' . $err);
        }
        return ['status' => $status, 'json' => json_decode((string) $out, true), 'body' => mb_substr((string) $out, 0, 2000)];
    }
}
