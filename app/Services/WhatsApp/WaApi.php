<?php
declare(strict_types=1);

namespace App\Services\WhatsApp;

use App\Services\Ai\AiException;
use App\Services\Ai\AiHttp;

/**
 * Client de l'API WhatsApp Cloud (Graph API de Meta). Exécuté uniquement côté serveur :
 * le jeton d'accès ne quitte jamais PHP. $acc = ligne wa_accounts déchiffrée (WaAccounts::forApi).
 */
final class WaApi
{
    public function __construct(private readonly array $acc)
    {
        if (($acc['token'] ?? '') === '') {
            throw new WaException('Jeton d\'accès WhatsApp non configuré.', 'config');
        }
    }

    private function base(): string
    {
        return rtrim((string) $this->acc['graph_base_url'], '/') . '/' . $this->acc['api_version'];
    }

    /** @return array<string,mixed> */
    private function call(string $method, string $url, mixed $body = null, bool $json = true, int $timeout = 30): array
    {
        $headers = ['Authorization' => 'Bearer ' . $this->acc['token']];
        if ($json && $body !== null) {
            $headers['Content-Type'] = 'application/json';
        }
        try {
            [$status, , $raw] = AiHttp::request($method, $url, $headers, $body, $timeout);
        } catch (AiException $e) {
            throw new WaException('WhatsApp injoignable : ' . $e->getMessage(), 'network');
        }
        $data = json_decode($raw, true);
        if ($status >= 400 || isset($data['error'])) {
            $err = is_array($data['error'] ?? null) ? $data['error'] : [];
            $code = (string) ($err['code'] ?? $status);
            $msg = (string) ($err['error_data']['details'] ?? $err['message'] ?? ('HTTP ' . $status));
            throw new WaException(self::explain($code, $msg), $code, $status);
        }
        return is_array($data) ? $data : [];
    }

    /** Messages d'erreur Meta fréquents, traduits. */
    public static function explain(string $code, string $msg): string
    {
        $known = [
            '190' => 'Jeton d\'accès expiré ou invalide : générez un jeton permanent (utilisateur système) dans Meta Business.',
            '10' => 'Permission refusée par Meta (whatsapp_business_messaging requis).',
            '100' => 'Paramètre refusé par Meta',
            '131047' => 'Plus de 24 h depuis le dernier message du client : seul un modèle approuvé peut être envoyé.',
            '131026' => 'Message non distribuable (numéro sans WhatsApp ou version trop ancienne).',
            '131051' => 'Type de message non pris en charge.',
            '131052' => 'Le média du client n\'a pas pu être téléchargé.',
            '131053' => 'Le média n\'a pas pu être envoyé (format ou taille refusés).',
            '132000' => 'Nombre de variables du modèle incorrect.',
            '132001' => 'Modèle inexistant ou non approuvé dans cette langue.',
            '130429' => 'Limite de débit de Meta atteinte : nouvel essai automatique.',
            '131056' => 'Trop de messages vers ce client en peu de temps : nouvel essai automatique.',
            '133010' => 'Numéro non enregistré auprès de l\'API Cloud.',
        ];
        $txt = $known[$code] ?? '';
        return trim(($txt !== '' ? $txt . ' ' : '') . '(' . $code . ($msg !== '' && !str_contains($txt, $msg) ? ' — ' . mb_substr($msg, 0, 200) : '') . ')');
    }

    /** Envoi d'un message ; retourne le wamid. */
    public function send(array $payload): string
    {
        $payload = ['messaging_product' => 'whatsapp', 'recipient_type' => 'individual'] + $payload;
        $r = $this->call('POST', $this->base() . '/' . $this->acc['phone_number_id'] . '/messages', $payload);
        $id = (string) ($r['messages'][0]['id'] ?? '');
        if ($id === '') {
            throw new WaException('Réponse de Meta sans identifiant de message.', 'bad_response');
        }
        return $id;
    }

    public function markRead(string $wamid): void
    {
        $this->call('POST', $this->base() . '/' . $this->acc['phone_number_id'] . '/messages',
            ['messaging_product' => 'whatsapp', 'status' => 'read', 'message_id' => $wamid], true, 10);
    }

    /** Téléverse un fichier local ; retourne l'identifiant média. */
    public function uploadMedia(string $path, string $mime, string $filename): string
    {
        $r = $this->call('POST', $this->base() . '/' . $this->acc['phone_number_id'] . '/media', [
            'messaging_product' => 'whatsapp', 'type' => $mime, 'file' => new \CURLFile($path, $mime, $filename),
        ], false, 120);
        $id = (string) ($r['id'] ?? '');
        if ($id === '') {
            throw new WaException('Téléversement refusé par Meta.', 'bad_response');
        }
        return $id;
    }

    /** @return array{url:string,mime_type:string,file_size:int,sha256:string} */
    public function mediaInfo(string $mediaId): array
    {
        $r = $this->call('GET', $this->base() . '/' . rawurlencode($mediaId));
        return ['url' => (string) ($r['url'] ?? ''), 'mime_type' => (string) ($r['mime_type'] ?? ''), 'file_size' => (int) ($r['file_size'] ?? 0), 'sha256' => (string) ($r['sha256'] ?? '')];
    }

    /** Télécharge le contenu d'un média (URL temporaire signée renvoyée par mediaInfo). */
    public function download(string $url, int $maxBytes): string
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $graphHost = strtolower((string) parse_url((string) $this->acc['graph_base_url'], PHP_URL_HOST));
        $allowed = $host === $graphHost || preg_match('/(^|\.)(fbsbx\.com|facebook\.com|whatsapp\.net|fbcdn\.net)$/', $host);
        if (!$allowed) {
            throw new WaException('Adresse de média inattendue (' . $host . ').', 'security');
        }
        try {
            [$status, , $raw] = AiHttp::request('GET', $url, ['Authorization' => 'Bearer ' . $this->acc['token']], null, 120);
        } catch (AiException $e) {
            throw new WaException('Téléchargement du média impossible : ' . $e->getMessage(), 'network');
        }
        if ($status >= 400) {
            throw new WaException('Téléchargement du média refusé (HTTP ' . $status . ').', (string) $status, $status);
        }
        if (strlen($raw) > $maxBytes) {
            throw new WaException('Média trop volumineux.', 'too_large');
        }
        return $raw;
    }

    /** Modèles de messages du compte WhatsApp Business (toutes pages). */
    public function templates(): array
    {
        $out = [];
        $url = $this->base() . '/' . $this->acc['waba_id'] . '/message_templates?limit=100&fields=id,name,language,status,category,components';
        for ($i = 0; $i < 20 && $url; $i++) {
            $r = $this->call('GET', $url);
            array_push($out, ...($r['data'] ?? []));
            $url = (string) ($r['paging']['next'] ?? '');
        }
        return $out;
    }

    /** Test de connexion : informations du numéro. */
    public function phoneInfo(): array
    {
        return $this->call('GET', $this->base() . '/' . $this->acc['phone_number_id'] . '?fields=display_phone_number,verified_name,quality_rating');
    }
}
