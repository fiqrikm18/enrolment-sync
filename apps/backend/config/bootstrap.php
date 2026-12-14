<?php

declare(strict_types=1);

use Dotenv\Dotenv;

$projectRoot = dirname(__DIR__);

foreach (getenv() as $key => $value) {
    if (!array_key_exists($key, $_ENV)) {
        $_ENV[$key] = $value;
    }
}

$dotenv = Dotenv::createImmutable($projectRoot);
$dotenv->safeLoad();

$config = [
    'app' => require __DIR__ . '/app.php',
    'database' => require __DIR__ . '/database.php',
    'import' => require __DIR__ . '/import.php',
    'logging' => require __DIR__ . '/logging.php',
];

date_default_timezone_set($config['app']['timezone']);

return $config;
