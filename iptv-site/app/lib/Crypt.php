<?php
declare(strict_types=1);

namespace App;

/** Authenticated encryption for secrets (API keys, player passwords) with the app key from config.php. */
final class Crypt
{
    private static function key(): string
    {
        $k = base64_decode((string) (CONFIG['app_key'] ?? ''), true);
        if ($k === false || strlen($k) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES) {
            throw new \RuntimeException('Invalid app_key in config.php');
        }
        return $k;
    }

    public static function encrypt(string $plain): string
    {
        if ($plain === '') {
            return '';
        }
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        return 'enc1:' . base64_encode($nonce . sodium_crypto_secretbox($plain, $nonce, self::key()));
    }

    public static function decrypt(string $stored): string
    {
        if (!str_starts_with($stored, 'enc1:')) {
            return '';
        }
        $raw = base64_decode(substr($stored, 5), true);
        if ($raw === false || strlen($raw) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) {
            return '';
        }
        $p = sodium_crypto_secretbox_open(substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), self::key());
        return $p === false ? '' : $p;
    }

    public static function mask(string $v): string
    {
        return $v === '' ? '' : (strlen($v) <= 4 ? '••••' : '••••••' . substr($v, -4));
    }
}
