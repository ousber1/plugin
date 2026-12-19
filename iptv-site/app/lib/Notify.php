<?php
declare(strict_types=1);

namespace App;

/** In-dashboard notifications + email (never includes player credentials). */
final class Notify
{
    public static function user(int $userId, string $title, string $body, ?string $dedupe = null, bool $email = true): void
    {
        $n = DB::q('INSERT IGNORE INTO notifications (user_id, title, body, dedupe, created_at) VALUES (?,?,?,?,?)', [$userId, $title, $body, $dedupe, now()])->rowCount();
        if ($n === 1 && $email) {
            $u = DB::one('SELECT email, name FROM users WHERE id = ?', [$userId]);
            if ($u) {
                Mailer::send($u['email'], $title, "Hi {$u['name']},\n\n$body\n\nOpen your dashboard: " . abs_url('account') . "\n\n— " . setting('site_name'));
            }
        }
    }
}
