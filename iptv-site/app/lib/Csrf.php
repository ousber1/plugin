<?php
declare(strict_types=1);

namespace App;

/** Per-session CSRF token. */
final class Csrf
{
    public static function token(): string
    {
        if (empty($_SESSION['csrf'])) {
            $_SESSION['csrf'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf'];
    }

    public static function field(): string
    {
        return '<input type="hidden" name="_csrf" value="' . e(self::token()) . '">';
    }

    public static function check(): void
    {
        $sent = (string) ($_POST['_csrf'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
        if ($sent === '' || !hash_equals(self::token(), $sent)) {
            http_response_code(419);
            if (isset($_SERVER['HTTP_X_CSRF_TOKEN']) || str_contains((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json')
                || str_contains((string) ($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json')) {
                header('Content-Type: application/json');
                exit(json_encode(['error' => 'Your session expired. Please refresh the page.']));
            }
            flash('error', 'Your session expired. Please try again.');
            redirect($_SERVER['HTTP_REFERER'] ?? '/', 303);
        }
    }
}
