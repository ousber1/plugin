<?php
/**
 * Routeur du serveur intégré PHP pour les tests HTTP (imite le .htaccess) :
 *   HOC_TEST_DB=xxx_test php -S 127.0.0.1:8765 tests/server.php
 * Lancé automatiquement par tests/run.php.
 */
$root = dirname(__DIR__);
$path = (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
if (preg_match('#^/(app|config|database|storage|docs|tests|install/[^/]+\.php$|vendor)(/|$)#', $path) && !preg_match('#^/install/(index\.php)?$#', $path)) {
    http_response_code(403);
    echo 'Forbidden';
    return true;
}
if (preg_match('#^/cron\.php$#', $path)) {
    $_SERVER['SCRIPT_NAME'] = '/cron.php';
    require $root . '/cron.php';
    return true;
}
if ($path !== '/' && is_file($root . $path) && !str_ends_with($path, '.php')) {
    return false; // fichiers statiques (assets)
}
$_GET['route'] = $_GET['route'] ?? ltrim($path, '/');
$_SERVER['SCRIPT_NAME'] = '/index.php';
require $root . '/index.php';
