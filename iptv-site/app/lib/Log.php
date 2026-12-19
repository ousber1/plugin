<?php
declare(strict_types=1);

namespace App;

/** File log in storage/logs (never contains secrets; messages are redacted). */
final class Log
{
    public static function write(string $level, string $msg): void
    {
        $msg = self::redact($msg);
        @file_put_contents(APP_ROOT . '/storage/logs/app-' . gmdate('Y-m') . '.log', '[' . gmdate('c') . "] $level: $msg\n", FILE_APPEND | LOCK_EX);
    }

    public static function error(string $msg): void
    {
        self::write('ERROR', $msg);
    }

    public static function info(string $msg): void
    {
        self::write('INFO', $msg);
    }

    public static function redact(string $s): string
    {
        $s = (string) preg_replace('/((?:api_key|apikey|password|token|secret|username|x-api-key|authorization)["\']?\s*[:=]\s*["\']?)[^"\'&\s,}]+/i', '$1[redacted]', $s);
        return (string) preg_replace('#(https?://)[^/\s:@]+:[^/\s@]+@#i', '$1[redacted]@', $s);
    }
}
