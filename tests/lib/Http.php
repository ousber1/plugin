<?php
declare(strict_types=1);

namespace Tests;

/**
 * Client HTTP minimal (cURL) pour les tests de bout en bout sur le serveur de test :
 * cookies de session, jeton CSRF extrait des pages, requêtes AJAX JSON.
 */
final class Http
{
    public static string $base = '';

    public int $status = 0;
    public string $body = '';
    /** @var array<string, string> en-têtes de la dernière réponse (noms en minuscules) */
    public array $headers = [];
    public ?string $csrf = null;
    private string $jar;

    public function __construct()
    {
        $this->jar = tempnam(sys_get_temp_dir(), 'hoc-cookies-') ?: '/tmp/hoc-cookies-' . uniqid();
    }

    public function __destruct()
    {
        @unlink($this->jar);
    }

    public function get(string $path, array $headers = []): self
    {
        return $this->request('GET', $path, null, $headers);
    }

    /** POST de formulaire ; le jeton CSRF courant est ajouté sauf si $csrf = false. */
    public function post(string $path, array $data = [], bool $csrf = true, array $headers = []): self
    {
        if ($csrf && $this->csrf !== null && !isset($data['_csrf'])) {
            $data['_csrf'] = $this->csrf;
        }
        return $this->request('POST', $path, http_build_query($data), $headers + ['Content-Type' => 'application/x-www-form-urlencoded']);
    }

    /** POST d'un corps brut (webhooks) : ni session ni jeton CSRF ajoutés. */
    public function raw(string $path, string $body, array $headers = []): self
    {
        return $this->request('POST', $path, $body, $headers + ['Content-Type' => 'application/json']);
    }

    /** POST AJAX JSON (en-tête X-CSRF-Token). */
    public function json(string $path, array $payload, bool $csrf = true): self
    {
        $h = ['Content-Type' => 'application/json', 'Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest'];
        if ($csrf && $this->csrf !== null) {
            $h['X-CSRF-Token'] = $this->csrf;
        }
        return $this->request('POST', $path, (string) json_encode($payload), $h);
    }

    /**
     * Envoie plusieurs requêtes AJAX JSON en parallèle (une par client) : tests de concurrence.
     * @param array<int, array{0: Http, 1: string, 2: array}> $requests [client, chemin, données]
     * @return array<int, array{status: int, data: array}>
     */
    public static function parallel(array $requests): array
    {
        $mh = curl_multi_init();
        $handles = [];
        foreach ($requests as $i => [$client, $path, $payload]) {
            $ch = curl_init(rtrim(self::$base, '/') . '/' . ltrim($path, '/'));
            curl_setopt_array($ch, [
                CURLOPT_POST => true, CURLOPT_POSTFIELDS => (string) json_encode($payload), CURLOPT_RETURNTRANSFER => true,
                CURLOPT_COOKIEFILE => $client->jar, CURLOPT_TIMEOUT => 60, CURLOPT_NOPROXY => '*',
                CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json', 'X-Requested-With: XMLHttpRequest', 'X-CSRF-Token: ' . $client->csrf],
            ]);
            curl_multi_add_handle($mh, $ch);
            $handles[$i] = $ch;
        }
        do {
            $status = curl_multi_exec($mh, $running);
            if ($running) {
                curl_multi_select($mh, 0.2);
            }
        } while ($running && $status === CURLM_OK);
        $out = [];
        foreach ($handles as $i => $ch) {
            $body = (string) curl_multi_getcontent($ch);
            $out[$i] = ['status' => (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE), 'data' => json_decode($body, true) ?: ['raw' => mb_substr($body, 0, 300)]];
            curl_multi_remove_handle($mh, $ch);
            curl_close($ch);
        }
        curl_multi_close($mh);
        return $out;
    }

    public function login(string $username, string $password = Fixtures::PASSWORD): self
    {
        $this->get('login');
        return $this->post('login', ['identifier' => $username, 'password' => $password]);
    }

    /** Fichier de cookies de la session (requêtes simultanées construites par un test). */
    public function jarPath(): string
    {
        return $this->jar;
    }

    public function data(): array
    {
        $d = json_decode($this->body, true);
        return is_array($d) ? $d : [];
    }

    public function location(): string
    {
        return $this->headers['location'] ?? '';
    }

    /**
     * POST multipart (envoi de fichiers). $files : [champ => [chemin local, type MIME, nom d'origine]].
     */
    public function upload(string $path, array $data, array $files): self
    {
        if ($this->csrf !== null && !isset($data['_csrf'])) {
            $data['_csrf'] = $this->csrf;
        }
        foreach ($files as $field => [$file, $mime, $name]) {
            $data[$field] = new \CURLFile($file, $mime, $name);
        }
        return $this->request('POST', $path, $data, []);
    }

    private function request(string $method, string $path, string|array|null $body, array $headers): self
    {
        $url = str_starts_with($path, 'http') ? $path : rtrim(self::$base, '/') . '/' . ltrim($path, '/');
        $ch = curl_init($url);
        $h = [];
        foreach ($headers as $k => $v) {
            $h[] = $k . ': ' . $v;
        }
        $this->headers = [];
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_COOKIEJAR => $this->jar, CURLOPT_COOKIEFILE => $this->jar, CURLOPT_HTTPHEADER => $h,
            CURLOPT_TIMEOUT => 60, CURLOPT_NOPROXY => '*',
            CURLOPT_HEADERFUNCTION => function ($ch, string $line): int {
                $p = strpos($line, ':');
                if ($p !== false) {
                    $this->headers[strtolower(trim(substr($line, 0, $p)))] = trim(substr($line, $p + 1));
                }
                return strlen($line);
            },
        ]);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }
        $res = curl_exec($ch);
        if ($res === false) {
            throw new \RuntimeException('Requête HTTP impossible (' . $url . ') : ' . curl_error($ch));
        }
        $this->status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        $this->body = (string) $res;
        if (preg_match('/name="_csrf" value="([^"]+)"/', $this->body, $m) || preg_match('/name="csrf-token" content="([^"]+)"/', $this->body, $m)) {
            $this->csrf = html_entity_decode($m[1], ENT_QUOTES);
        }
        return $this;
    }
}
