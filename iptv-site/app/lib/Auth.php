<?php
declare(strict_types=1);

namespace App;

/** Session authentication with password_hash, login throttling and password reset. */
final class Auth
{
    private static ?array $user = null;

    public static function user(): ?array
    {
        if (self::$user === null && !empty($_SESSION['uid'])) {
            self::$user = DB::one('SELECT * FROM users WHERE id = ? AND status = "active"', [(int) $_SESSION['uid']]);
            if (!self::$user) {
                unset($_SESSION['uid']);
            }
        }
        return self::$user;
    }

    public static function id(): ?int
    {
        $u = self::user();
        return $u ? (int) $u['id'] : null;
    }

    public static function isAdmin(): bool
    {
        $u = self::user();
        return $u !== null && $u['role'] === 'admin';
    }

    public static function login(string $email, string $password): bool|string
    {
        $email = strtolower(trim($email));
        if (!RateLimit::hit('login', 8, 900) || !RateLimit::hit('login-acct', 8, 900, $email)) {
            return 'Too many attempts. Please wait 15 minutes.';
        }
        $u = DB::one('SELECT * FROM users WHERE email = ?', [$email]);
        if (!$u || !password_verify($password, $u['password_hash']) || $u['status'] !== 'active') {
            return 'The email or password is incorrect.';
        }
        if (password_needs_rehash($u['password_hash'], PASSWORD_DEFAULT)) {
            DB::update('users', ['password_hash' => password_hash($password, PASSWORD_DEFAULT)], 'id = ?', [$u['id']]);
        }
        self::start((int) $u['id']);
        return true;
    }

    public static function start(int $id): void
    {
        session_regenerate_id(true);
        $_SESSION['uid'] = $id;
        self::$user      = null;
        DB::update('users', ['last_login_at' => now()], 'id = ?', [$id]);
    }

    public static function logout(): void
    {
        $_SESSION = [];
        session_regenerate_id(true);
        self::$user = null;
    }

    /** @return int|string user id or error message */
    public static function register(string $name, string $email, string $password, string $refCode = ''): int|string
    {
        $email = strtolower(trim($email));
        if (!RateLimit::hit('register', 5, 3600)) {
            return 'Too many sign-ups from your network. Please try again later.';
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return 'Enter a valid email address.';
        }
        if (strlen($password) < 8) {
            return 'Use at least 8 characters for your password.';
        }
        if (DB::val('SELECT id FROM users WHERE email = ?', [$email])) {
            return 'An account with this email already exists. Sign in or reset your password.';
        }
        $referrer = null;
        if ($refCode !== '') {
            $referrer = DB::val('SELECT id FROM users WHERE ref_code = ?', [strtoupper($refCode)]);
        }
        do {
            $code = 'R' . random_code(8);
        } while (DB::val('SELECT id FROM users WHERE ref_code = ?', [$code]));
        return DB::insert('users', [
            'name'          => mb_substr(trim($name), 0, 80),
            'email'         => $email,
            'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            'role'          => 'customer',
            'status'        => 'active',
            'ref_code'      => $code,
            'referred_by'   => $referrer ?: null,
            'created_at'    => now(),
        ]);
    }

    public static function requireLogin(): array
    {
        $u = self::user();
        if (!$u) {
            redirect('login?next=' . rawurlencode($_SERVER['REQUEST_URI'] ?? '/account'));
        }
        return $u;
    }

    public static function requireAdmin(): array
    {
        $u = self::requireLogin();
        if ($u['role'] !== 'admin') {
            http_response_code(403);
            exit('Forbidden');
        }
        return $u;
    }

    /** Create a reset token and email it (always reports success to avoid account enumeration). */
    public static function sendReset(string $email): void
    {
        if (!RateLimit::hit('reset', 5, 3600)) {
            return;
        }
        $u = DB::one('SELECT id, name, email FROM users WHERE email = ?', [strtolower(trim($email))]);
        if (!$u) {
            return;
        }
        $token = bin2hex(random_bytes(32));
        DB::q('DELETE FROM password_resets WHERE user_id = ?', [$u['id']]);
        DB::insert('password_resets', ['user_id' => $u['id'], 'token_hash' => hash('sha256', $token), 'expires_at' => gmdate('Y-m-d H:i:s', time() + 3600)]);
        Mailer::send($u['email'], 'Reset your password', "Hi {$u['name']},\n\nUse this link within one hour to choose a new password:\n" . abs_url('reset?token=' . $token) . "\n\nIf you did not ask for this, ignore this email.");
    }

    public static function resetPassword(string $token, string $password): bool|string
    {
        if (strlen($password) < 8) {
            return 'Use at least 8 characters for your password.';
        }
        $row = DB::one('SELECT * FROM password_resets WHERE token_hash = ? AND expires_at > ?', [hash('sha256', $token), now()]);
        if (!$row) {
            return 'This link is invalid or expired. Request a new one.';
        }
        DB::update('users', ['password_hash' => password_hash($password, PASSWORD_DEFAULT)], 'id = ?', [$row['user_id']]);
        DB::q('DELETE FROM password_resets WHERE user_id = ?', [$row['user_id']]);
        return true;
    }

    /** Only same-site relative paths are accepted for ?next= redirects. */
    public static function safeNext(string $next, string $fallback): string
    {
        if ($next === '' || !str_starts_with($next, '/') || str_starts_with($next, '//') || str_contains($next, '\\')) {
            return $fallback;
        }
        return $next;
    }
}
