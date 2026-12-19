<?php
/**
 * Global helpers used by views and controllers.
 */
declare(strict_types=1);

defined('APP') || exit;

/** Escape for HTML. */
function e(mixed $v): string
{
    return htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Path prefix when installed in a sub-folder (e.g. /shop). */
function base_path(): string
{
    $configured = (string) (CONFIG['base_url'] ?? '');
    if ($configured !== '') {
        $p = parse_url($configured, PHP_URL_PATH);
        return rtrim((string) $p, '/');
    }
    return rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
}

/** Absolute site URL for a path (canonical links, emails, webhooks). */
function abs_url(string $path = '/'): string
{
    $base = rtrim((string) (CONFIG['base_url'] ?? ''), '/');
    if ($base === '') {
        $scheme = App\Http::isHttps() ? 'https' : 'http';
        $base   = $scheme . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . base_path();
    }
    return $base . '/' . ltrim($path, '/');
}

/** Relative URL for links. */
function url(string $path = '/'): string
{
    return base_path() . '/' . ltrim($path, '/');
}

function asset(string $path): string
{
    $file = APP_ROOT . '/assets/' . ltrim($path, '/');
    $v    = is_file($file) ? (string) filemtime($file) : '1';
    return url('assets/' . ltrim($path, '/')) . '?v=' . $v;
}

function setting(string $key, mixed $default = null): mixed
{
    return App\Settings::get($key, $default);
}

function money(float|string $amount, ?string $currency = null): string
{
    $currency = strtoupper($currency ?? (string) setting('currency', 'USD'));
    $symbols  = ['USD' => '$', 'EUR' => '€', 'GBP' => '£', 'CAD' => 'CA$', 'AUD' => 'A$', 'MAD' => 'MAD '];
    $sym      = $symbols[$currency] ?? ($currency . ' ');
    return $sym . number_format((float) $amount, 2);
}

function now(): string
{
    return gmdate('Y-m-d H:i:s');
}

function fmt_date(?string $utc, bool $time = false): string
{
    if (!$utc) {
        return '—';
    }
    $ts = strtotime($utc . ' UTC');
    return $ts ? gmdate($time ? 'M j, Y H:i' : 'M j, Y', $ts) : '—';
}

function redirect(string $path, int $code = 302): never
{
    header('Location: ' . (preg_match('#^https?://#', $path) ? $path : url($path)), true, $code);
    exit;
}

function flash(?string $type = null, ?string $message = null): ?array
{
    if ($type !== null) {
        $_SESSION['flash'] = ['type' => $type, 'message' => $message];
        return null;
    }
    $f = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $f;
}

function post(string $key, string $default = ''): string
{
    $v = $_POST[$key] ?? $default;
    return is_string($v) ? trim($v) : $default;
}

function query(string $key, string $default = ''): string
{
    $v = $_GET[$key] ?? $default;
    return is_string($v) ? trim($v) : $default;
}

function random_code(int $len = 10): string
{
    $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $out      = '';
    for ($i = 0; $i < $len; $i++) {
        $out .= $alphabet[random_int(0, strlen($alphabet) - 1)];
    }
    return $out;
}

function client_ip(): string
{
    return (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
}

/** Minimal **bold** markup for admin-written text; everything else escaped. */
function rich(string $text): string
{
    return (string) preg_replace('/\*\*(.+?)\*\*/u', '<strong>$1</strong>', e($text));
}

function purpose_label(string $p, bool $short = false): string
{
    return ['new' => $short ? 'New' : 'New account', 'renew' => 'Renewal', 'gift' => 'Gift'][$p] ?? ucfirst($p);
}
