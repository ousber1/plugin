<?php
declare(strict_types=1);

namespace App\Services\Qr;

/**
 * Contenus QR : définition des champs par type, validation et encodage normalisé.
 *
 * Chaque type produit la chaîne exacte écrite dans le QR. Les formats suivent les usages
 * reconnus par les lecteurs (iOS, Android, Google Lens) :
 *  - Wi-Fi : WIFI:T:WPA;S:…;P:…;H:true;;  (échappement \ ; , : ")
 *  - vCard 3.0 (RFC 2426), événement iCalendar VEVENT (RFC 5545)
 *  - WhatsApp : https://wa.me/<numéro international>?text=…
 *  - SMS : SMSTO:<numéro>:<message>, téléphone : tel:, e-mail : mailto:
 *  - Paiement : EPC069-12 (virement SEPA, « GiroCode ») — seul format de paiement normalisé pris en charge.
 *
 * build() renvoie ['payload' => string, 'errors' => [champ => code], 'summary' => string, 'data' => données nettoyées].
 * Les codes d'erreur sont traduits par la vue via t('qr.err.<code>').
 */
final class QrPayload
{
    /** type => [icône, champs, champs obligatoires (au moins un groupe), dynamique possible] */
    public const TYPES = [
        'url'      => ['icon' => 'bi-link-45deg', 'fields' => ['url'], 'dynamic' => true],
        'whatsapp' => ['icon' => 'bi-whatsapp', 'fields' => ['phone', 'message'], 'dynamic' => true],
        'vcard'    => ['icon' => 'bi-person-vcard', 'fields' => ['first_name', 'last_name', 'org', 'job_title', 'phone', 'mobile', 'email', 'website', 'address', 'city', 'country', 'note'], 'dynamic' => false],
        'wifi'     => ['icon' => 'bi-wifi', 'fields' => ['ssid', 'auth', 'password', 'hidden'], 'dynamic' => false],
        'email'    => ['icon' => 'bi-envelope', 'fields' => ['to', 'subject', 'body'], 'dynamic' => false],
        'phone'    => ['icon' => 'bi-telephone', 'fields' => ['phone'], 'dynamic' => false],
        'sms'      => ['icon' => 'bi-chat-dots', 'fields' => ['phone', 'message'], 'dynamic' => false],
        'text'     => ['icon' => 'bi-fonts', 'fields' => ['text'], 'dynamic' => false],
        'geo'      => ['icon' => 'bi-geo-alt', 'fields' => ['lat', 'lng'], 'dynamic' => false],
        'maps'     => ['icon' => 'bi-map', 'fields' => ['url', 'query', 'lat', 'lng'], 'dynamic' => true],
        'document' => ['icon' => 'bi-file-earmark-pdf', 'fields' => ['url', 'asset_id'], 'dynamic' => true],
        'product'  => ['icon' => 'bi-box-seam', 'fields' => ['product_id', 'name', 'sku', 'price', 'description', 'url'], 'dynamic' => true],
        'menu'     => ['icon' => 'bi-journal-richtext', 'fields' => ['url', 'restaurant'], 'dynamic' => true],
        'social'   => ['icon' => 'bi-share', 'fields' => ['network', 'handle', 'url'], 'dynamic' => true],
        'event'    => ['icon' => 'bi-calendar-event', 'fields' => ['title', 'start', 'end', 'location', 'description', 'url'], 'dynamic' => false],
        'payment'  => ['icon' => 'bi-bank', 'fields' => ['scheme', 'name', 'iban', 'bic', 'amount', 'reference', 'remittance'], 'dynamic' => false],
    ];

    public const NETWORKS = [
        'facebook' => 'https://www.facebook.com/', 'instagram' => 'https://www.instagram.com/', 'tiktok' => 'https://www.tiktok.com/@',
        'linkedin' => 'https://www.linkedin.com/in/', 'x' => 'https://x.com/', 'youtube' => 'https://www.youtube.com/@',
        'snapchat' => 'https://www.snapchat.com/add/', 'pinterest' => 'https://www.pinterest.com/', 'threads' => 'https://www.threads.net/@',
    ];

    public const WIFI_AUTH = ['WPA', 'WEP', 'nopass'];

    /** Types qui produisent une URL web : seuls ceux-là peuvent passer par une redirection dynamique. */
    public static function isWebType(string $type, array $data = []): bool
    {
        return in_array($type, ['url', 'whatsapp', 'maps', 'document', 'menu', 'social'], true)
            || ($type === 'product' && trim((string) ($data['url'] ?? '')) !== '');
    }

    public static function types(): array
    {
        return array_keys(self::TYPES);
    }

    /**
     * @param array $data valeurs saisies ; $ctx : ['product' => ligne POS facultative, 'asset_url' => URL publique du document]
     */
    public static function build(string $type, array $data, array $ctx = []): array
    {
        if (!isset(self::TYPES[$type])) {
            return ['payload' => '', 'errors' => ['type' => 'type'], 'summary' => '', 'data' => []];
        }
        $d = [];
        foreach (self::TYPES[$type]['fields'] as $f) {
            $v = $data[$f] ?? '';
            $d[$f] = is_string($v) ? trim(str_replace("\0", '', $v)) : (is_scalar($v) ? trim((string) $v) : '');
        }
        $e = [];
        $payload = '';
        $summary = '';
        switch ($type) {
            case 'url':
                $u = self::url($d['url'], $e, 'url');
                $payload = $summary = $u;
                break;

            case 'whatsapp':
                $p = self::phone($d['phone'], $e, 'phone');
                if (mb_strlen($d['message']) > 1000) {
                    $e['message'] = 'too_long';
                }
                $payload = 'https://wa.me/' . $p . ($d['message'] !== '' ? '?text=' . rawurlencode($d['message']) : '');
                $summary = '+' . $p . ($d['message'] !== '' ? ' — « ' . mb_strimwidth($d['message'], 0, 60, '…') . ' »' : '');
                break;

            case 'vcard':
                if ($d['first_name'] === '' && $d['last_name'] === '' && $d['org'] === '') {
                    $e['first_name'] = 'vcard_name';
                }
                if ($d['phone'] === '' && $d['mobile'] === '' && $d['email'] === '' && $d['website'] === '') {
                    $e['phone'] = 'vcard_contact';
                }
                foreach (['phone', 'mobile'] as $f) {
                    if ($d[$f] !== '' && !preg_match('/^\+?[0-9 ().-]{6,20}$/', $d[$f])) {
                        $e[$f] = 'phone';
                    }
                }
                if ($d['email'] !== '' && !filter_var($d['email'], FILTER_VALIDATE_EMAIL)) {
                    $e['email'] = 'email';
                }
                if ($d['website'] !== '') {
                    $d['website'] = self::url($d['website'], $e, 'website');
                }
                $esc = static fn(string $s): string => str_replace(["\\", "\r\n", "\n", ',', ';'], ['\\\\', '\\n', '\\n', '\\,', '\\;'], $s);
                $full = trim($d['first_name'] . ' ' . $d['last_name']) ?: $d['org'];
                $l = ['BEGIN:VCARD', 'VERSION:3.0', 'N:' . $esc($d['last_name']) . ';' . $esc($d['first_name']) . ';;;', 'FN:' . $esc($full)];
                if ($d['org'] !== '') {
                    $l[] = 'ORG:' . $esc($d['org']);
                }
                if ($d['job_title'] !== '') {
                    $l[] = 'TITLE:' . $esc($d['job_title']);
                }
                if ($d['phone'] !== '') {
                    $l[] = 'TEL;TYPE=WORK,VOICE:' . preg_replace('/[^0-9+]/', '', $d['phone']);
                }
                if ($d['mobile'] !== '') {
                    $l[] = 'TEL;TYPE=CELL:' . preg_replace('/[^0-9+]/', '', $d['mobile']);
                }
                if ($d['email'] !== '') {
                    $l[] = 'EMAIL;TYPE=INTERNET:' . $d['email'];
                }
                if ($d['website'] !== '') {
                    $l[] = 'URL:' . $d['website'];
                }
                if ($d['address'] !== '' || $d['city'] !== '' || $d['country'] !== '') {
                    $l[] = 'ADR;TYPE=WORK:;;' . $esc($d['address']) . ';' . $esc($d['city']) . ';;;' . $esc($d['country']);
                }
                if ($d['note'] !== '') {
                    $l[] = 'NOTE:' . $esc($d['note']);
                }
                $l[] = 'END:VCARD';
                $payload = implode("\r\n", $l);
                $summary = $full . ($d['org'] !== '' && $full !== $d['org'] ? ' — ' . $d['org'] : '');
                break;

            case 'wifi':
                $auth = in_array($d['auth'], self::WIFI_AUTH, true) ? $d['auth'] : 'WPA';
                $d['auth'] = $auth;
                $d['hidden'] = in_array(strtolower($d['hidden']), ['1', 'true', 'on', 'yes'], true) ? '1' : '';
                if ($d['ssid'] === '') {
                    $e['ssid'] = 'required';
                } elseif (strlen($d['ssid']) > 32) {
                    $e['ssid'] = 'ssid_long';
                }
                if ($auth === 'WPA' && (strlen($d['password']) < 8 || strlen($d['password']) > 63)) {
                    $e['password'] = 'wpa_password';
                } elseif ($auth === 'WEP' && !in_array(strlen($d['password']), [5, 13, 10, 26], true)) {
                    $e['password'] = 'wep_password';
                } elseif ($auth === 'nopass') {
                    $d['password'] = '';
                }
                $esc = static fn(string $s): string => preg_replace('/([\\\\;,:"])/', '\\\\$1', $s);
                $payload = 'WIFI:T:' . $auth . ';S:' . $esc($d['ssid']) . ';' . ($auth !== 'nopass' ? 'P:' . $esc($d['password']) . ';' : '')
                    . ($d['hidden'] ? 'H:true;' : '') . ';';
                $summary = $d['ssid'] . ' (' . $auth . ')';
                break;

            case 'email':
                if (!filter_var($d['to'], FILTER_VALIDATE_EMAIL)) {
                    $e['to'] = $d['to'] === '' ? 'required' : 'email';
                }
                $q = [];
                if ($d['subject'] !== '') {
                    $q[] = 'subject=' . rawurlencode($d['subject']);
                }
                if ($d['body'] !== '') {
                    $q[] = 'body=' . rawurlencode($d['body']);
                }
                $payload = 'mailto:' . $d['to'] . ($q ? '?' . implode('&', $q) : '');
                $summary = $d['to'] . ($d['subject'] !== '' ? ' — ' . $d['subject'] : '');
                break;

            case 'phone':
                $p = self::phone($d['phone'], $e, 'phone');
                $payload = 'tel:+' . $p;
                $summary = '+' . $p;
                break;

            case 'sms':
                $p = self::phone($d['phone'], $e, 'phone');
                if (mb_strlen($d['message']) > 500) {
                    $e['message'] = 'too_long';
                }
                $payload = 'SMSTO:+' . $p . ':' . $d['message'];
                $summary = '+' . $p;
                break;

            case 'text':
                if ($d['text'] === '') {
                    $e['text'] = 'required';
                }
                $payload = $d['text'];
                $summary = mb_strimwidth(preg_replace('/\s+/', ' ', $d['text']), 0, 80, '…');
                break;

            case 'geo':
                [$lat, $lng] = self::coords($d, $e);
                $payload = 'geo:' . $lat . ',' . $lng;
                $summary = $lat . ', ' . $lng;
                break;

            case 'maps':
                if ($d['url'] !== '') {
                    $u = self::url($d['url'], $e, 'url');
                    $host = strtolower((string) parse_url($u, PHP_URL_HOST));
                    if ($u !== '' && !preg_match('/(^|\.)(google\.[a-z.]+|goo\.gl|maps\.app\.goo\.gl)$/', $host)) {
                        $e['url'] = 'maps_url';
                    }
                    $payload = $summary = $u;
                } elseif ($d['lat'] !== '' || $d['lng'] !== '') {
                    [$lat, $lng] = self::coords($d, $e);
                    $payload = 'https://www.google.com/maps/search/?api=1&query=' . $lat . ',' . $lng;
                    $summary = $lat . ', ' . $lng;
                } elseif ($d['query'] !== '') {
                    $payload = 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode($d['query']);
                    $summary = $d['query'];
                } else {
                    $e['url'] = 'maps_required';
                }
                break;

            case 'document':
                if ((int) $d['asset_id'] > 0 && !empty($ctx['asset_url'])) {
                    $payload = (string) $ctx['asset_url'];
                    $summary = (string) ($ctx['asset_name'] ?? $payload);
                } else {
                    $payload = $summary = self::url($d['url'], $e, 'url');
                }
                break;

            case 'product':
                $prod = $ctx['product'] ?? null;
                if ($prod) {
                    $d['name'] = $d['name'] !== '' ? $d['name'] : (string) $prod['name'];
                    $d['sku'] = $d['sku'] !== '' ? $d['sku'] : (string) ($prod['sku'] ?? '');
                    $d['price'] = $d['price'] !== '' ? $d['price'] : (string) ($prod['sale_price'] ?? '');
                }
                if ($d['url'] !== '') {
                    $payload = self::url($d['url'], $e, 'url');
                } else {
                    if ($d['name'] === '') {
                        $e['name'] = 'required';
                    }
                    if ($d['price'] !== '' && !is_numeric(str_replace(',', '.', $d['price']))) {
                        $e['price'] = 'number';
                    }
                    $l = [$d['name']];
                    if ($d['sku'] !== '') {
                        $l[] = 'Réf. : ' . $d['sku'];
                    }
                    if ($d['price'] !== '') {
                        $l[] = 'Prix : ' . number_format((float) str_replace(',', '.', $d['price']), 2, ',', ' ') . ' DH';
                    }
                    if ($d['description'] !== '') {
                        $l[] = $d['description'];
                    }
                    $payload = implode("\n", $l);
                }
                $summary = $d['name'] !== '' ? $d['name'] . ($d['sku'] !== '' ? ' (' . $d['sku'] . ')' : '') : $payload;
                break;

            case 'menu':
                $payload = self::url($d['url'], $e, 'url');
                $summary = ($d['restaurant'] !== '' ? $d['restaurant'] . ' — ' : '') . $payload;
                break;

            case 'social':
                if ($d['url'] !== '') {
                    $payload = self::url($d['url'], $e, 'url');
                } elseif (isset(self::NETWORKS[$d['network']]) && $d['handle'] !== '') {
                    $h = ltrim($d['handle'], '@/ ');
                    if (!preg_match('/^[A-Za-z0-9._-]{1,80}$/', $h)) {
                        $e['handle'] = 'handle';
                    }
                    $payload = self::NETWORKS[$d['network']] . $h;
                } else {
                    $e['handle'] = 'social_required';
                }
                $summary = ($d['network'] !== '' ? ucfirst($d['network']) . ' — ' : '') . $payload;
                break;

            case 'event':
                if ($d['title'] === '') {
                    $e['title'] = 'required';
                }
                $start = self::dt($d['start']);
                $end = self::dt($d['end']);
                if (!$start) {
                    $e['start'] = 'datetime';
                }
                if ($d['end'] !== '' && !$end) {
                    $e['end'] = 'datetime';
                } elseif ($start && $end && $end <= $start) {
                    $e['end'] = 'end_before_start';
                }
                if ($d['url'] !== '') {
                    $d['url'] = self::url($d['url'], $e, 'url');
                }
                $esc = static fn(string $s): string => str_replace(["\\", "\r\n", "\n", ',', ';'], ['\\\\', '\\n', '\\n', '\\,', '\\;'], $s);
                $l = ['BEGIN:VEVENT', 'SUMMARY:' . $esc($d['title'])];
                if ($start) {
                    $l[] = 'DTSTART:' . $start->format('Ymd\THis');
                }
                if ($end) {
                    $l[] = 'DTEND:' . $end->format('Ymd\THis');
                }
                if ($d['location'] !== '') {
                    $l[] = 'LOCATION:' . $esc($d['location']);
                }
                if ($d['description'] !== '') {
                    $l[] = 'DESCRIPTION:' . $esc($d['description']);
                }
                if ($d['url'] !== '') {
                    $l[] = 'URL:' . $d['url'];
                }
                $l[] = 'END:VEVENT';
                $payload = implode("\r\n", $l);
                $summary = $d['title'] . ($start ? ' — ' . $start->format('d/m/Y H:i') : '');
                break;

            case 'payment':
                $d['scheme'] = 'epc';
                $iban = strtoupper(preg_replace('/\s+/', '', $d['iban']));
                $bic = strtoupper(preg_replace('/\s+/', '', $d['bic']));
                $d['iban'] = $iban;
                $d['bic'] = $bic;
                if ($d['name'] === '' || mb_strlen($d['name']) > 70) {
                    $e['name'] = $d['name'] === '' ? 'required' : 'too_long';
                }
                if (!self::ibanValid($iban)) {
                    $e['iban'] = 'iban';
                }
                if ($bic !== '' && !preg_match('/^[A-Z]{6}[A-Z0-9]{2}([A-Z0-9]{3})?$/', $bic)) {
                    $e['bic'] = 'bic';
                }
                $amount = '';
                if ($d['amount'] !== '') {
                    $a = (float) str_replace(',', '.', $d['amount']);
                    if (!is_numeric(str_replace(',', '.', $d['amount'])) || $a < 0.01 || $a > 999999999.99) {
                        $e['amount'] = 'amount';
                    } else {
                        $amount = 'EUR' . number_format($a, 2, '.', '');
                    }
                }
                if (mb_strlen($d['reference']) > 35 || mb_strlen($d['remittance']) > 140) {
                    $e['reference'] = 'too_long';
                }
                // EPC069-12 v002 : la référence structurée et le texte libre sont exclusifs.
                $payload = implode("\n", ['BCD', '002', '1', 'SCT', $bic, $d['name'], $iban, $amount, '',
                    $d['reference'], $d['reference'] === '' ? $d['remittance'] : '']);
                $summary = $d['name'] . ' — ' . $iban . ($amount !== '' ? ' — ' . substr($amount, 3) . ' €' : '');
                break;
        }
        if ($payload === '' && !$e) {
            $e['_'] = 'empty';
        }
        if (strlen($payload) > 2900) {
            $e['_'] = 'payload_too_long';
        }
        return ['payload' => $payload, 'errors' => $e, 'summary' => $summary, 'data' => $d];
    }

    /** URL http(s) absolue, sans identifiants ni schéma dangereux. Ajoute https:// si l'utilisateur l'a oublié. */
    public static function url(string $u, array &$e, string $field): string
    {
        $u = trim($u);
        if ($u === '') {
            $e[$field] = 'required';
            return '';
        }
        if (!preg_match('#^[a-z][a-z0-9+.-]*:#i', $u)) {
            $u = 'https://' . $u;
        }
        $parts = parse_url($u);
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = (string) ($parts['host'] ?? '');
        if (!in_array($scheme, ['http', 'https'], true) || $host === '' || !filter_var($u, FILTER_VALIDATE_URL)
            || (!str_contains($host, '.') && $host !== 'localhost') || isset($parts['user']) || isset($parts['pass']) || strlen($u) > 2000) {
            $e[$field] = 'url';
            return $u;
        }
        return $u;
    }

    /**
     * Numéro international sans « + » (E.164, 8 à 15 chiffres). Les numéros marocains saisis
     * en 06 / 07 / 05 sont convertis en 2126… / 2127… / 2125….
     */
    public static function phone(string $p, array &$e, string $field): string
    {
        $raw = preg_replace('/[\s().-]/', '', $p);
        if ($raw === '') {
            $e[$field] = 'required';
            return '';
        }
        if (str_starts_with($raw, '00')) {
            $raw = '+' . substr($raw, 2);
        }
        if (preg_match('/^0([5-7]\d{8})$/', $raw, $m)) {
            $raw = '212' . $m[1];
        }
        $digits = ltrim($raw, '+');
        if (!ctype_digit($digits) || strlen($digits) < 8 || strlen($digits) > 15 || $digits[0] === '0') {
            $e[$field] = 'phone';
        }
        return $digits;
    }

    private static function coords(array $d, array &$e): array
    {
        $lat = str_replace(',', '.', $d['lat']);
        $lng = str_replace(',', '.', $d['lng']);
        if (!is_numeric($lat) || abs((float) $lat) > 90) {
            $e['lat'] = 'lat';
        }
        if (!is_numeric($lng) || abs((float) $lng) > 180) {
            $e['lng'] = 'lng';
        }
        $f = static fn(string $v): string => is_numeric($v) ? rtrim(rtrim(number_format((float) $v, 6, '.', ''), '0'), '.') : $v;
        return [$f($lat), $f($lng)];
    }

    private static function dt(string $v): ?\DateTimeImmutable
    {
        if ($v === '') {
            return null;
        }
        foreach (['Y-m-d\TH:i', 'Y-m-d H:i', 'Y-m-d\TH:i:s', 'Y-m-d H:i:s', 'd/m/Y H:i', 'Y-m-d'] as $f) {
            $d = \DateTimeImmutable::createFromFormat('!' . $f, $v);
            if ($d && $d->format($f) === $v) {
                return $d;
            }
        }
        return null;
    }

    /** Contrôle ISO 13616 (modulo 97). */
    public static function ibanValid(string $iban): bool
    {
        if (!preg_match('/^[A-Z]{2}\d{2}[A-Z0-9]{10,30}$/', $iban)) {
            return false;
        }
        $r = substr($iban, 4) . substr($iban, 0, 4);
        $num = '';
        foreach (str_split($r) as $c) {
            $num .= ctype_alpha($c) ? (string) (ord($c) - 55) : $c;
        }
        $mod = 0;
        foreach (str_split($num, 7) as $chunk) {
            $mod = (int) (($mod . $chunk) % 97);
        }
        return $mod === 1;
    }
}
