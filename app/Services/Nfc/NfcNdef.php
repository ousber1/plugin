<?php
declare(strict_types=1);

namespace App\Services\Nfc;

/**
 * NDEF / NTAG21x — logique pure, identique à celle du pont local (tools/nfc-bridge/ntag.py).
 *
 * - Enregistrement NDEF URI (NFC Forum URI RTD) : en-tête MB|ME|SR + TNF 0x01, type « U », payload = code de
 *   préfixe + reste de l'URI en UTF-8, encapsulé dans un TLV 0x03 et terminé par 0xFE, écrit à partir de la page 4.
 * - Le conteneur de capacité (page 3) identifie la puce : E1 10 12 → NTAG213 (144 o), E1 10 3E → NTAG215 (496 o),
 *   E1 10 6D → NTAG216 (872 o). Le dernier octet donne l'accès en écriture (0x00 = libre).
 * - Les octets de verrouillage statiques (page 2, octets 2-3) doivent être nuls : une puce verrouillée est refusée.
 * Le serveur ne fait jamais confiance au verdict du pont : il re-décode lui-même les octets relus.
 */
final class NfcNdef
{
    /** Préfixes URI (code → texte), du plus long au plus court pour l'encodage. */
    public const PREFIXES = [0x02 => 'https://www.', 0x01 => 'http://www.', 0x04 => 'https://', 0x03 => 'http://', 0x05 => 'tel:', 0x06 => 'mailto:'];

    /** Octet de taille du conteneur de capacité → modèle et taille de la zone de données (octets). */
    public const CC_MODELS = [0x12 => ['ntag213', 144], 0x3E => ['ntag215', 496], 0x6D => ['ntag216', 872]];

    /** Octet « stockage » de GET_VERSION (octet 6) → modèle. */
    public const VERSION_MODELS = [0x0F => 'ntag213', 0x11 => 'ntag215', 0x13 => 'ntag216'];

    /** Encode une URI en octets à écrire à partir de la page 4 (TLV + terminateur, complété à 4 octets). */
    public static function encodeUri(string $uri): array
    {
        $code = 0x00;
        $rest = $uri;
        foreach (self::PREFIXES as $c => $p) {
            if (str_starts_with($uri, $p)) {
                $code = $c;
                $rest = substr($uri, strlen($p));
                break;
            }
        }
        $payload = chr($code) . $rest;
        $pl = strlen($payload);
        $record = $pl < 256
            ? chr(0xD1) . chr(0x01) . chr($pl) . 'U' . $payload               // MB ME SR, TNF bien connu
            : chr(0xC1) . chr(0x01) . pack('N', $pl) . 'U' . $payload;          // MB ME, longueur sur 4 octets
        $rl = strlen($record);
        $tlv = $rl < 0xFF ? chr(0x03) . chr($rl) . $record : chr(0x03) . chr(0xFF) . pack('n', $rl) . $record;
        $bytes = $tlv . chr(0xFE);
        $bytes .= str_repeat("\x00", (4 - strlen($bytes) % 4) % 4);
        return ['bytes' => $bytes, 'hex' => strtoupper(bin2hex($bytes)), 'length' => strlen($bytes), 'prefix' => $code, 'payload' => $rest,
            'pages' => intdiv(strlen($bytes), 4), 'sha256' => hash('sha256', $bytes)];
    }

    /**
     * Décode la première URI NDEF des octets lus à partir de la page 4.
     * @return array{uri: ?string, error: ?string}
     */
    public static function decodeUri(string $bytes): array
    {
        $n = strlen($bytes);
        $i = 0;
        while ($i < $n) {
            $t = ord($bytes[$i]);
            if ($t === 0x00) {           // TLV NULL
                $i++;
                continue;
            }
            if ($t === 0xFE) {
                return ['uri' => null, 'error' => 'no_ndef'];
            }
            if ($i + 1 >= $n) {
                return ['uri' => null, 'error' => 'truncated'];
            }
            $len = ord($bytes[$i + 1]);
            $off = $i + 2;
            if ($len === 0xFF) {
                if ($i + 3 >= $n) {
                    return ['uri' => null, 'error' => 'truncated'];
                }
                $len = unpack('n', substr($bytes, $i + 2, 2))[1];
                $off = $i + 4;
            }
            if ($t !== 0x03) {           // autre TLV (verrous, mémoire) : on saute
                $i = $off + $len;
                continue;
            }
            if ($off + $len > $n || $len < 4) {
                return ['uri' => null, 'error' => 'truncated'];
            }
            $rec = substr($bytes, $off, $len);
            $h = ord($rec[0]);
            if (($h & 0x07) !== 0x01) {
                return ['uri' => null, 'error' => 'not_well_known'];
            }
            $typeLen = ord($rec[1]);
            $sr = ($h & 0x10) !== 0;
            $il = ($h & 0x08) !== 0;
            $p = 2;
            if ($sr) {
                $plen = ord($rec[$p]);
                $p++;
            } else {
                if (strlen($rec) < 6) {
                    return ['uri' => null, 'error' => 'truncated'];
                }
                $plen = unpack('N', substr($rec, $p, 4))[1];
                $p += 4;
            }
            $idLen = 0;
            if ($il) {
                $idLen = ord($rec[$p]);
                $p++;
            }
            $type = substr($rec, $p, $typeLen);
            $p += $typeLen + $idLen;
            if ($type !== 'U') {
                return ['uri' => null, 'error' => 'not_uri'];
            }
            $payload = substr($rec, $p, $plen);
            if (strlen($payload) !== $plen || $plen < 1) {
                return ['uri' => null, 'error' => 'truncated'];
            }
            $code = ord($payload[0]);
            $prefix = self::PREFIXES[$code] ?? ($code === 0 ? '' : null);
            if ($prefix === null) {
                return ['uri' => null, 'error' => 'unsupported_prefix'];
            }
            $uri = $prefix . substr($payload, 1);
            if (!mb_check_encoding($uri, 'UTF-8')) {
                return ['uri' => null, 'error' => 'encoding'];
            }
            return ['uri' => $uri, 'error' => null];
        }
        return ['uri' => null, 'error' => 'no_ndef'];
    }

    /**
     * Analyse le conteneur de capacité (page 3, 4 octets).
     * @return array{model: ?string, data_bytes: int, writable: bool, ndef: bool}
     */
    public static function parseCc(string $cc): array
    {
        if (strlen($cc) !== 4) {
            return ['model' => null, 'data_bytes' => 0, 'writable' => false, 'ndef' => false];
        }
        $magic = ord($cc[0]) === 0xE1;
        $size = ord($cc[2]);
        $m = self::CC_MODELS[$size] ?? null;
        return ['model' => $m[0] ?? null, 'data_bytes' => $m[1] ?? $size * 8, 'writable' => $magic && (ord($cc[3]) & 0x0F) === 0x00, 'ndef' => $magic && (ord($cc[1]) >> 4) === 1];
    }

    /** Modèle d'après la réponse GET_VERSION (8 octets) — NXP, type NTAG. */
    public static function modelFromVersion(string $v): ?string
    {
        if (strlen($v) !== 8 || ord($v[1]) !== 0x04 || ord($v[2]) !== 0x04) {
            return null;
        }
        return self::VERSION_MODELS[ord($v[6])] ?? null;
    }

    /** Verrous statiques (page 2, octets 2 et 3) : vrai si une page utilisateur est verrouillée. */
    public static function staticLocked(string $page2): bool
    {
        return strlen($page2) === 4 && (ord($page2[2]) !== 0 || ord($page2[3]) !== 0);
    }

    public static function normalizeUid(string $uid): ?string
    {
        $u = strtoupper(preg_replace('/[^0-9A-Fa-f]/', '', $uid) ?? '');
        return in_array(strlen($u), [8, 14, 20], true) ? $u : null;   // 4, 7 ou 10 octets
    }

    /** Hex → binaire strict (null si invalide). */
    public static function bin(?string $hex): ?string
    {
        $h = preg_replace('/\s+/', '', (string) $hex) ?? '';
        if ($h === '' || strlen($h) % 2 || !ctype_xdigit($h)) {
            return null;
        }
        return (string) hex2bin($h);
    }
}
