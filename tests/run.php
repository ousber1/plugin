<?php
declare(strict_types=1);

/**
 * HO CREATIVE — lanceur des tests automatisés (sans dépendance : PHP 8.2+, PDO MySQL, cURL).
 *
 *   php tests/run.php                       tous les tests
 *   php tests/run.php --suite=unit          unit | integration | http (plusieurs : --suite=unit,http)
 *   php tests/run.php --filter=Pos          tests dont la classe ou la méthode contient « Pos »
 *   php tests/run.php --db=moncompte_hoc_test   base de test (défaut : <base de config>_test)
 *   php tests/run.php --list                liste les tests sans les exécuter
 *
 * La base de test (nom terminé par « _test ») est VIDÉE puis reconstruite à chaque lancement
 * (schéma, données initiales, migrations, comptes de test). La base de production n'est jamais touchée.
 * Sur cPanel : créez d'abord la base « …_test » (MySQL® Databases) et donnez-y les droits à l'utilisateur.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Ligne de commande uniquement.\n");
}

define('BASE_PATH', dirname(__DIR__));
$started = microtime(true);

// ---------------------------------------------------------------- Options
$opts = ['suite' => 'unit,integration,http', 'filter' => '', 'db' => '', 'list' => false, 'verbose' => false];
foreach (array_slice($argv, 1) as $arg) {
    if (preg_match('/^--(suite|filter|db)=(.*)$/', $arg, $m)) {
        $opts[$m[1]] = $m[2];
    } elseif ($arg === '--list' || $arg === '--verbose' || $arg === '-v') {
        $opts[$arg === '-v' ? 'verbose' : ltrim($arg, '-')] = true;
    } elseif ($arg === '--help' || $arg === '-h') {
        echo preg_replace('/^ \* ?/m', '', (string) substr((string) file_get_contents(__FILE__), 30, 900)), "\n";
        exit(0);
    } else {
        fwrite(STDERR, "Option inconnue : {$arg} (voir --help)\n");
        exit(2);
    }
}
$suites = array_values(array_intersect(['unit', 'integration', 'http'], array_map('trim', explode(',', strtolower($opts['suite'])))));

$color = static function (string $text, string $c): string {
    static $on = null;
    $on ??= function_exists('posix_isatty') ? @posix_isatty(STDOUT) : false;
    $codes = ['green' => '32', 'red' => '31', 'yellow' => '33', 'grey' => '90', 'bold' => '1'];
    return $on ? "\033[" . $codes[$c] . 'm' . $text . "\033[0m" : $text;
};
$out = static fn(string $s) => fwrite(STDOUT, $s);

// ---------------------------------------------------------------- Configuration
$configFile = BASE_PATH . '/config/config.php';
if (!is_file($configFile) || !is_file(BASE_PATH . '/storage/installed.lock')) {
    fwrite(STDERR, "Application non installée : lancez d'abord l'assistant d'installation (config/config.php absent).\n");
    exit(2);
}
$config = require $configFile;
$dbName = $opts['db'] !== '' ? $opts['db'] : ((string) ($config['db']['name'] ?? 'hoc')) . '_test';
if (!preg_match('/^[A-Za-z0-9_]{1,59}_test$/', $dbName)) {
    fwrite(STDERR, "Nom de base de test refusé : « {$dbName} » (lettres, chiffres, _ ; doit finir par « _test »).\n");
    exit(2);
}
if ($dbName === ($config['db']['name'] ?? '')) {
    fwrite(STDERR, "La base de test doit être différente de la base de production.\n");
    exit(2);
}
putenv('HOC_TEST_DB=' . $dbName);
define('HOC_TESTING', true);

spl_autoload_register(static function (string $class): void {
    $map = ['App\\' => BASE_PATH . '/app/', 'Tests\\' => BASE_PATH . '/tests/'];
    foreach ($map as $prefix => $dir) {
        if (str_starts_with($class, $prefix)) {
            $rel = str_replace('\\', '/', substr($class, strlen($prefix)));
            foreach ([$dir . $rel . '.php', $dir . 'lib/' . basename($rel) . '.php'] as $file) {
                if (is_file($file)) {
                    require $file;
                    return;
                }
            }
        }
    }
});

// ---------------------------------------------------------------- Base de test
$out($color('HO CREATIVE — tests automatisés', 'bold') . "\nBase de test : {$dbName}\n");
if (!$opts['list']) {
    try {
        $cfg = $config['db'];
        $server = App\Core\Database::connect($cfg, false);
        try {
            $server->exec("CREATE DATABASE IF NOT EXISTS `{$dbName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        } catch (\PDOException) {
            // Hébergement mutualisé : la base doit être créée dans cPanel ; on tente simplement de s'y connecter
        }
        $pdo = App\Core\Database::connect(['name' => $dbName] + $cfg, true);
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        foreach ($pdo->query('SHOW FULL TABLES')->fetchAll(\PDO::FETCH_NUM) as [$table, $type]) {
            $pdo->exec(($type === 'VIEW' ? 'DROP VIEW' : 'DROP TABLE') . " IF EXISTS `{$table}`");
        }
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
        foreach (['schema.sql', 'seed.sql'] as $file) {
            foreach (App\Core\Migrator::split((string) file_get_contents(BASE_PATH . '/database/' . $file)) as $stmt) {
                $pdo->exec($stmt);
            }
        }
        @unlink(BASE_PATH . '/storage/cache/schema.test.version');
        $applied = App\Core\Migrator::migrate($pdo);
        $out($color('Schéma, données initiales et ' . count($applied) . " migration(s) appliqués.\n", 'grey'));
        $pdo = null;
        $server = null;
    } catch (\Throwable $e) {
        fwrite(STDERR, $color('Préparation de la base de test impossible : ', 'red') . $e->getMessage() . "\n"
            . "Créez la base « {$dbName} » et accordez tous les droits à l'utilisateur MySQL de l'application.\n");
        exit(2);
    }
}

// Journal technique dédié aux tests
$logDir = BASE_PATH . '/storage/logs/tests';
@mkdir($logDir, 0755, true);
foreach (glob($logDir . '/*.log') ?: [] as $f) {
    @unlink($f);
}

if ((require BASE_PATH . '/app/bootstrap.php') !== true) {
    fwrite(STDERR, "Amorçage de l'application impossible.\n");
    exit(2);
}
if (!$opts['list']) {
    Tests\Fixtures::createUsers();
    // Pas de serveur e-mail pendant les tests : les e-mails aux clients ne sont activés que par les tests qui les vérifient
    App\Core\Settings::set('customer_email_enabled', false, 'notifications', 'bool');
    App\Core\Settings::flush();
}

// ---------------------------------------------------------------- Découverte des tests
$tests = [];
foreach ($suites as $suite) {
    foreach (glob(BASE_PATH . '/tests/' . ucfirst($suite) . '/*Test.php') ?: [] as $file) {
        require_once $file;
        $class = 'Tests\\' . ucfirst($suite) . '\\' . basename($file, '.php');
        if (!class_exists($class)) {
            continue;
        }
        foreach ((new ReflectionClass($class))->getMethods(ReflectionMethod::IS_PUBLIC) as $m) {
            if (!str_starts_with($m->name, 'test')) {
                continue;
            }
            $label = substr(strrchr($class, '\\'), 1) . '::' . $m->name;
            if ($opts['filter'] !== '' && stripos($label, $opts['filter']) === false) {
                continue;
            }
            $tests[$class][] = $m->name;
        }
    }
}
if ($opts['list']) {
    foreach ($tests as $class => $methods) {
        foreach ($methods as $m) {
            $out($class . '::' . $m . "\n");
        }
    }
    exit(0);
}

// ---------------------------------------------------------------- Serveur HTTP de test
$serverProc = null;
$needsHttp = (bool) array_filter(array_keys($tests), static fn($c) => str_starts_with($c, 'Tests\\Http\\'));
if ($needsHttp && !function_exists('curl_init')) {
    $out($color("Extension PHP cURL absente : tests HTTP ignorés.\n", 'yellow'));
    $tests = array_filter($tests, static fn($c) => !str_starts_with($c, 'Tests\\Http\\'), ARRAY_FILTER_USE_KEY);
    $needsHttp = false;
}
if ($needsHttp) {
    $sock = @stream_socket_server('tcp://127.0.0.1:0');
    $port = $sock ? (int) substr(strrchr((string) stream_socket_get_name($sock, false), ':'), 1) : 8765;
    if ($sock) {
        fclose($sock);
    }
    $base = 'http://127.0.0.1:' . $port;
    $env = array_merge(getenv(), ['HOC_TEST_DB' => $dbName, 'HOC_TEST_URL' => $base, 'PHP_CLI_SERVER_WORKERS' => '6']);
    $serverProc = proc_open(
        [PHP_BINARY, '-d', 'variables_order=EGPCS', '-S', '127.0.0.1:' . $port, BASE_PATH . '/tests/server.php'],
        [0 => ['pipe', 'r'], 1 => ['file', $logDir . '/server.log', 'a'], 2 => ['file', $logDir . '/server.log', 'a']],
        $pipes, BASE_PATH, $env
    );
    for ($i = 0; $i < 100; $i++) {
        if (@fsockopen('127.0.0.1', $port, $errno, $errstr, 0.1)) {
            break;
        }
        usleep(100000);
    }
    Tests\Http::$base = $base;
    $out($color("Serveur de test : {$base}\n", 'grey'));
}
// Doublure des API d'IA (OpenAI, Anthropic, Replicate, remove.bg) pour les tests du module IA
$stubProc = null;
if (array_filter(array_keys($tests), static fn($c) => str_contains($c, '\\Ai') || str_contains($c, 'WhatsApp'))) {
    $sock = @stream_socket_server('tcp://127.0.0.1:0');
    $stubPort = $sock ? (int) substr(strrchr((string) stream_socket_get_name($sock, false), ':'), 1) : 8798;
    if ($sock) {
        fclose($sock);
    }
    $stubProc = proc_open([PHP_BINARY, '-S', '127.0.0.1:' . $stubPort, BASE_PATH . '/tests/lib/ai_stub.php'],
        [0 => ['pipe', 'r'], 1 => ['file', $logDir . '/ai_stub.log', 'a'], 2 => ['file', $logDir . '/ai_stub.log', 'a']], $stubPipes, BASE_PATH);
    for ($i = 0; $i < 100; $i++) {
        if (@fsockopen('127.0.0.1', $stubPort, $errno, $errstr, 0.1)) {
            break;
        }
        usleep(100000);
    }
    putenv('HOC_AI_STUB=http://127.0.0.1:' . $stubPort);
    register_shutdown_function(static function () use (&$stubProc): void {
        if (is_resource($stubProc)) {
            proc_terminate($stubProc);
            proc_close($stubProc);
        }
    });
}
$stopServer = static function () use (&$serverProc): void {
    if (is_resource($serverProc)) {
        proc_terminate($serverProc);
        proc_close($serverProc);
        $serverProc = null;
    }
};
register_shutdown_function($stopServer);

// ---------------------------------------------------------------- Exécution
$results = ['pass' => 0, 'fail' => 0, 'skip' => 0, 'assertions' => 0];
$failures = [];
$skips = [];
$out("\n");
foreach ($tests as $class => $methods) {
    $short = substr(strrchr($class, '\\'), 1);
    $instance = new $class();
    $out($color(str_pad($short, 34), 'bold'));
    $classError = null;
    try {
        Tests\Fixtures::actingAs('admin');
        $instance->setUpClass();
    } catch (\Throwable $e) {
        $classError = $e;
    }
    foreach ($methods as $method) {
        $t0 = microtime(true);
        try {
            if ($classError) {
                throw $classError;
            }
            Tests\Fixtures::actingAs('admin');
            App\Core\Settings::flush();
            $instance->setUp();
            $instance->{$method}();
            $results['pass']++;
            $out($color('.', 'green'));
        } catch (Tests\Skipped $e) {
            $results['skip']++;
            $skips[] = "{$short}::{$method} — " . $e->getMessage();
            $out($color('S', 'yellow'));
        } catch (\Throwable $e) {
            $results['fail']++;
            $where = $e instanceof Tests\AssertionFailed ? '' : ' [' . get_class($e) . ' — ' . str_replace(BASE_PATH . '/', '', $e->getFile()) . ':' . $e->getLine() . ']';
            $failures[] = "{$short}::{$method}\n    " . $e->getMessage() . $where;
            $out($color('F', 'red'));
        } finally {
            try {
                $instance->tearDown();
            } catch (\Throwable $e) {
                $failures[] = "{$short}::{$method} (tearDown)\n    " . $e->getMessage();
            }
            // Une transaction laissée ouverte par un test en échec ne doit pas contaminer les suivants
            $pdo = App\Core\Database::instance()->pdo();
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
        }
        if ($opts['verbose']) {
            $out(' ' . $method . ' (' . round((microtime(true) - $t0) * 1000) . " ms)\n" . str_repeat(' ', 34));
        }
    }
    $results['assertions'] += $instance->assertions;
    $out("\n");
}
$stopServer();

// Erreurs techniques journalisées pendant les tests (pages 500, exceptions non gérées…)
$logErrors = [];
foreach (glob($logDir . '/app-*.log') ?: [] as $f) {
    foreach (file($f) ?: [] as $line) {
        if (str_contains($line, '] ERROR:')) {
            $logErrors[] = trim($line);
        }
    }
}
if ($logErrors) {
    $results['fail']++;
    $failures[] = "Journal technique : " . count($logErrors) . " erreur(s) pendant les tests\n    " . implode("\n    ", array_slice($logErrors, 0, 10));
}

// ---------------------------------------------------------------- Rapport
$out("\n");
foreach ($skips as $s) {
    $out($color('Ignoré : ', 'yellow') . $s . "\n");
}
foreach ($failures as $i => $f) {
    $out($color(($i + 1) . ') ' . $f, 'red') . "\n\n");
}
$total = $results['pass'] + $results['fail'] + $results['skip'];
$summary = sprintf('%d test(s), %d assertion(s) : %d réussi(s), %d échec(s), %d ignoré(s) — %.1f s',
    $total, $results['assertions'], $results['pass'], $results['fail'], $results['skip'], microtime(true) - $started);
$out($color($summary, $results['fail'] ? 'red' : 'green') . "\n");
exit($results['fail'] ? 1 : 0);
