<?php

namespace App\Support;

/**
 * Self-healing for the "speed up" caches (config/routes/events).
 * After new files are uploaded, cached routes/config from the previous version
 * would break pages ("Route [...] not defined"). We fingerprint the source files
 * when caching and drop the caches whenever the fingerprint no longer matches.
 */
class CacheGuard
{
    private const CACHES = ['config.php', 'routes-v7.php', 'events.php'];

    public static function fingerprint(string $base): string
    {
        $files = array_merge(
            [$base.'/routes/web.php', $base.'/routes/console.php', $base.'/bootstrap/app.php', $base.'/composer.lock'],
            glob($base.'/config/*.php') ?: []
        );
        $parts = [];
        foreach ($files as $f) {
            $parts[] = is_file($f) ? md5_file($f) : '-';
        }

        return md5(implode('|', $parts));
    }

    /** Called on every request before the app boots; cheap when nothing is cached. */
    public static function check(string $base): void
    {
        self::checkDeployment($base);
        $dir = $base.'/bootstrap/cache';
        $present = array_filter(self::CACHES, fn ($f) => is_file($dir.'/'.$f));
        if (! $present) {
            return;
        }
        $stamp = @file_get_contents($dir.'/academy-cache.stamp');
        if ($stamp !== false && trim($stamp) === self::fingerprint($base)) {
            return;
        }
        foreach ($present as $f) {
            @unlink($dir.'/'.$f);
        }
        @unlink($dir.'/academy-cache.stamp');
        if (function_exists('opcache_reset')) {
            @opcache_reset();
        }
    }

    /**
     * A new upload ships a new VERSION file. Archive extraction keeps the files' original
     * (older) dates, so Laravel would keep serving pages compiled from the previous version;
     * when VERSION changes we drop compiled views and all caches once.
     */
    public static function checkDeployment(string $base): void
    {
        $version = @file_get_contents($base.'/VERSION');
        if ($version === false || ($version = trim($version)) === '') {
            return;
        }
        $marker = $base.'/storage/framework/deployed-version';
        $seen = @file_get_contents($marker);
        if ($seen !== false && trim($seen) === $version) {
            return;
        }
        foreach (glob($base.'/storage/framework/views/*.php') ?: [] as $f) {
            @unlink($f);
        }
        foreach (array_merge(self::CACHES, ['academy-cache.stamp']) as $f) {
            @unlink($base.'/bootstrap/cache/'.$f);
        }
        if (function_exists('opcache_reset')) {
            @opcache_reset();
        }
        @file_put_contents($marker, $version);
    }

    /** Record that the current caches match the current files. */
    public static function stamp(string $base): void
    {
        @file_put_contents($base.'/bootstrap/cache/academy-cache.stamp', self::fingerprint($base));
    }
}
