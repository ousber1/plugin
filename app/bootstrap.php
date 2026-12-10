<?php
declare(strict_types=1);

/**
 * Amorçage de l'application HO CREATIVE.
 * Retourne true si l'application est installée et initialisée.
 */

use App\Core\Config;
use App\Core\Logger;
use App\Core\Response;
use App\Core\Session;
use App\Core\Settings;

if (!defined('BASE_PATH')) {
    define('BASE_PATH', dirname(__DIR__));
}
const APP_VERSION = '1.0.0';
const MIN_PHP_VERSION = '8.2.0';

if (version_compare(PHP_VERSION, MIN_PHP_VERSION, '<')) {
    http_response_code(500);
    exit('HO CREATIVE nécessite PHP ' . MIN_PHP_VERSION . ' ou supérieur (version actuelle : ' . PHP_VERSION . ').');
}

// Autoloader PSR-4 : App\Core\Auth => app/Core/Auth.php
spl_autoload_register(static function (string $class): void {
    if (!str_starts_with($class, 'App\\')) {
        return;
    }
    $file = BASE_PATH . '/app/' . str_replace('\\', '/', substr($class, 4)) . '.php';
    if (is_file($file)) {
        require $file;
    }
});

require BASE_PATH . '/app/helpers.php';

mb_internal_encoding('UTF-8');

/** L'application est installée si la config ET le verrou existent. */
function app_is_installed(): bool
{
    return is_file(BASE_PATH . '/config/config.php') && is_file(BASE_PATH . '/storage/installed.lock');
}

if (!app_is_installed()) {
    return false;
}

Config::load(BASE_PATH . '/config/config.php');

// Tests automatisés (tests/run.php) : base dédiée dont le nom finit par « _test ».
// Uniquement en ligne de commande / serveur intégré PHP : sans effet sur Apache, LiteSpeed ou PHP-FPM.
if (in_array(PHP_SAPI, ['cli', 'cli-server'], true)) {
    $testDb = getenv('HOC_TEST_DB');
    if (is_string($testDb) && preg_match('/^[A-Za-z0-9_]{1,59}_test$/', $testDb)) {
        Config::set('db.name', $testDb);
        if (is_string($testUrl = getenv('HOC_TEST_URL')) && preg_match('#^http://127\.0\.0\.1:\d+$#', $testUrl)) {
            Config::set('app.url', $testUrl);
        }
        defined('HOC_TESTING') || define('HOC_TESTING', true);
    }
    unset($testDb, $testUrl);
}
date_default_timezone_set((string) Config::get('app.timezone', 'Africa/Casablanca'));

// Gestion des erreurs : jamais d'affichage en production
$debug = (bool) Config::get('app.debug', false);
error_reporting(E_ALL);
ini_set('display_errors', $debug ? '1' : '0');
ini_set('log_errors', '1');
ini_set('error_log', BASE_PATH . '/storage/logs/php-errors.log');

set_exception_handler(static function (\Throwable $e) use ($debug): void {
    // Référence courte affichée à l'utilisateur et écrite dans le journal : retrouve l'erreur en une recherche
    $ref = strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));
    Logger::error('[' . $ref . '] ' . get_class($e) . ' : ' . $e->getMessage(), ['file' => $e->getFile(), 'line' => $e->getLine(),
        'route' => (string) ($_GET['route'] ?? parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH))]);
    if (!headers_sent()) {
        http_response_code(500);
    }
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, '[' . $ref . '] ' . $e->getMessage() . ' (' . $e->getFile() . ':' . $e->getLine() . ")\n");
        exit(1);
    }
    if (\App\Core\Request::isAjax()) {
        Response::json(['success' => false, 'message' => $debug ? $e->getMessage() : 'Une erreur interne est survenue.'], 500);
    }
    // Détail technique visible en mode debug, ou par un administrateur connecté (permission settings.manage)
    $showDetail = $debug;
    if (!$showDetail) {
        try {
            $showDetail = session_status() === PHP_SESSION_ACTIVE && \App\Core\Auth::check() && \App\Core\Auth::can('settings.manage');
        } catch (\Throwable) {
            $showDetail = false;
        }
    }
    $base = BASE_PATH . DIRECTORY_SEPARATOR;
    $message = $showDetail ? $e->getMessage() . ' (' . str_replace($base, '', $e->getFile()) . ':' . $e->getLine() . ')' : null;
    try {
        echo \App\Core\View::render('errors/500', ['debugMessage' => $message, 'errorRef' => $ref], 'auth');
    } catch (\Throwable) {
        echo 'Une erreur interne est survenue.';
    }
});

set_error_handler(static function (int $severity, string $message, string $file, int $line) use ($debug): bool {
    if (!(error_reporting() & $severity)) {
        return false;
    }
    // Avis d'obsolescence (nouvelles versions de PHP chez l'hébergeur) : journalisés, jamais bloquants
    if (in_array($severity, [E_DEPRECATED, E_USER_DEPRECATED], true)) {
        Logger::warning('Obsolète : ' . $message, ['file' => $file, 'line' => $line]);
        return true;
    }
    // En production, un avertissement (clé absente…) est journalisé sans casser la page ; en debug il reste bloquant
    if (!$debug && in_array($severity, [E_WARNING, E_NOTICE, E_USER_WARNING, E_USER_NOTICE], true)) {
        Logger::warning($message, ['file' => $file, 'line' => $line]);
        return true;
    }
    throw new \ErrorException($message, 0, $severity, $file, $line);
});

// Mise à jour automatique du schéma après remplacement des fichiers (sans effet si la base est à jour)
\App\Core\Migrator::autoMigrate();

// Ligne de commande (cron.php) : ni en-têtes HTTP ni session
if (PHP_SAPI === 'cli') {
    return true;
}

Response::securityHeaders();
Session::start((int) Settings::get('session_lifetime_minutes', 120));
Session::rotateOldInput();

return true;
