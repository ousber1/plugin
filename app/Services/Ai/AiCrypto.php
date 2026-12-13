<?php
declare(strict_types=1);

namespace App\Services\Ai;

use App\Core\Config;

/**
 * Chiffrement des clés d'API (libsodium secretbox, clé dérivée de la clé de l'application).
 * Une clé chiffrée n'est jamais renvoyée au navigateur ; seul un indice (4 derniers caractères) l'est.
 */
final class AiCrypto
{
    private static function key(): string
    {
        $app = (string) Config::get('app.key', '');
        if ($app === '') {
            throw new AiException('Clé de l\'application absente (config.php › app.key) : impossible de protéger les clés d\'API.', 'config');
        }
        return hash('sha256', 'hoc-ai-keys|' . $app, true);
    }

    public static function encrypt(string $plain): string
    {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        return 'v1:' . base64_encode($nonce . sodium_crypto_secretbox($plain, $nonce, self::key()));
    }

    public static function decrypt(?string $stored): ?string
    {
        if ($stored === null || !str_starts_with($stored, 'v1:')) {
            return null;
        }
        $raw = base64_decode(substr($stored, 3), true);
        if ($raw === false || strlen($raw) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) {
            return null;
        }
        $plain = sodium_crypto_secretbox_open(substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), self::key());
        return $plain === false ? null : $plain;
    }

    public static function hint(string $plain): string
    {
        return '…' . substr($plain, -4);
    }

    /** Retire d'un message tout ce qui ressemble à une clé ou à un chemin du serveur. */
    public static function scrub(string $message, ?string $secret = null): string
    {
        if ($secret !== null && $secret !== '') {
            $message = str_replace($secret, '[clé]', $message);
        }
        $message = preg_replace('/\b(sk|r8|rk|key)[-_][A-Za-z0-9_\-]{8,}/', '[clé]', $message) ?? $message;
        $message = str_replace(BASE_PATH, '', $message);
        return mb_substr(trim($message), 0, 900);
    }
}
