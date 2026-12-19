<?php
declare(strict_types=1);

namespace App;

/** Audit trail for sensitive actions (no secrets). */
final class Audit
{
    public static function log(string $action, string $target = '', array $ctx = [], ?int $userId = null): void
    {
        DB::insert('audit', [
            'user_id'    => $userId ?? (Auth::id() ?? 0),
            'action'     => substr($action, 0, 60),
            'target'     => substr($target, 0, 100),
            'context'    => Log::redact(json_encode($ctx, JSON_UNESCAPED_SLASHES) ?: '{}'),
            'ip'         => substr(client_ip(), 0, 45),
            'created_at' => now(),
        ]);
    }
}
