<?php
/**
 * Front controller. Every request (except static assets) is routed here by .htaccess.
 */
declare(strict_types=1);

define('APP_ROOT', __DIR__);
define('APP', true);

if (!is_file(APP_ROOT . '/app/config.php')) {
    header('Location: ' . rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? '/'), '/') . '/install/');
    exit;
}

require APP_ROOT . '/app/bootstrap.php';
try {
    App\Migrate::maybe();
} catch (Throwable $e) {
    App\Log::error('Migration failed: ' . $e->getMessage());
}
App\Router::dispatch(require APP_ROOT . '/app/routes.php');
