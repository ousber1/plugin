<?php
// Test helper: php tests/cli.php '<php code using App\ classes>'
define('APP_ROOT', dirname(__DIR__));
define('APP', true);
$_SERVER['HTTP_HOST'] = '127.0.0.1:8090';
require APP_ROOT . '/app/bootstrap.php';
eval($argv[1]);
