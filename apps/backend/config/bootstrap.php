<?php

declare(strict_types=1);

use Dotenv\Dotenv;

$projectRoot = dirname(__DIR__);

$dotenv = Dotenv::createImmutable($projectRoot);
$dotenv->safeLoad();

$config = [
    'app' => require __DIR__ . '/app.php',
    'database' => require __DIR__ . '/database.php',
    'import' => require __DIR__ . '/import.php',
];

date_default_timezone_set($config['app']['timezone']);

return $config;
