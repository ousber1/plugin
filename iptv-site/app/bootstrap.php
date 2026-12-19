<?php
/**
 * Bootstrap: config, autoloader, error handling, secure session.
 */
declare(strict_types=1);

defined('APP') || exit;

$config = require APP_ROOT . '/app/config.php';
define('CONFIG', $config);
define('DEBUG', !empty($config['debug']));

spl_autoload_register(static function (string $class): void {
    if (strncmp($class, 'App\\', 4) !== 0) {
        return;
    }
    $rel = substr($class, 4);
    $map = [
        'Controllers\\' => '/app/controllers/',
        'Payments\\'    => '/app/lib/payments/',
    ];
    foreach ($map as $prefix => $dir) {
        if (strncmp($rel, $prefix, strlen($prefix)) === 0) {
            $file = APP_ROOT . $dir . substr($rel, strlen($prefix)) . '.php';
            if (is_file($file)) {
                require $file;
            }
            return;
        }
    }
    $file = APP_ROOT . '/app/lib/' . $rel . '.php';
    if (is_file($file)) {
        require $file;
    }
});

require APP_ROOT . '/app/lib/helpers.php';
require APP_ROOT . '/app/views/partials/icon.php';

error_reporting(E_ALL);
ini_set('display_errors', DEBUG ? '1' : '0');
ini_set('log_errors', '1');
ini_set('error_log', APP_ROOT . '/storage/logs/php-error.log');
date_default_timezone_set('UTC');

set_exception_handler(static function (Throwable $e): void {
    App\Log::error('Uncaught: ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, $e . "\n");
        exit(1);
    }
    http_response_code(500);
    echo DEBUG ? '<pre>' . htmlspecialchars((string) $e) . '</pre>' : 'Something went wrong. Please try again later.';
});

if (PHP_SAPI !== 'cli') {
    $secure = App\Http::isHttps();
    session_name('sid');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => base_path() . '/',
        'secure'   => $secure,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    ini_set('session.use_strict_mode', '1');
    session_start();
    header_remove('X-Powered-By');
}
