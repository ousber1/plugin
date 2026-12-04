<?php

declare(strict_types=1);

namespace App\Services\System;

use App\Core\Database;
use App\Core\Logger;
use App\Core\Migrator;

/**
 * After new files are uploaded (cPanel), the database update runs by itself on the first visit, so the shop never
 * shows a server error because a new table or column is missing. A backup of the database is taken first.
 * Same steps as Maintenance → Update (migrations only add tables / columns, seeders never overwrite your data).
 *
 * Cost on a normal request: reading one small file in storage/cache.
 */
final class AutoUpdate
{
    private const MARKER = 'cache/schema_version';
    private const LOCK = 'cache/auto_update.lock';
    private const RETRY_AFTER = 600; // after a failure, try again 10 minutes later (never on every request)

    public static function signature(): string
    {
        $files = glob(base_path('database/migrations') . '/*.php') ?: [];
        return (string) config('app.version', '') . '|' . count($files) . '|' . (string) (count($files) ? basename((string) max($files)) : '');
    }

    /** Called at the start of every request once the shop is installed. */
    public static function ensure(): void
    {
        $marker = storage_path(self::MARKER);
        $sig = self::signature();
        $current = is_file($marker) ? (string) file_get_contents($marker) : '';
        if ($current === $sig) {
            return;
        }
        if (str_starts_with($current, 'failed|') && (int) substr($current, 7, 10) > time() - self::RETRY_AFTER) {
            return;
        }
        $fh = @fopen(storage_path(self::LOCK), 'c');
        if ($fh === false) {
            return;
        }
        try {
            if (!flock($fh, LOCK_EX)) { // another visitor is updating: wait for it
                return;
            }
            clearstatcache();
            if (is_file($marker) && (string) file_get_contents($marker) === $sig) {
                return;
            }
            self::run($marker, $sig);
        } finally {
            flock($fh, LOCK_UN);
            fclose($fh);
        }
    }

    private static function run(string $marker, string $sig): void
    {
        try {
            $m = new Migrator(Database::instance(), base_path('database/migrations'), base_path('database/seeders'));
            $pending = $m->pending();
            if ($pending !== []) {
                try {
                    BackupService::create('auto-update');
                } catch (\Throwable $e) {
                    Logger::warning('Automatic update: backup not possible (' . $e->getMessage() . '), update continues');
                }
                $m->migrate();
            }
            $m->seed();
            \App\Services\SettingsService::flush();
            if (function_exists('opcache_reset') && filter_var(ini_get('opcache.enable'), FILTER_VALIDATE_BOOL)) {
                @opcache_reset();
            }
            @file_put_contents($marker, $sig);
            if ($pending !== []) {
                Logger::info('Automatic update to ' . config('app.version') . ': ' . implode(', ', $pending));
                \App\Services\ActivityLogger::log('system.auto_updated', null, null, implode(', ', $pending));
            }
        } catch (\Throwable $e) {
            Logger::error('Automatic update failed: ' . $e->getMessage());
            @file_put_contents($marker, 'failed|' . time());
        }
    }
}
