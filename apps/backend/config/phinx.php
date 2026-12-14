<?php

declare(strict_types=1);

$config = require __DIR__ . '/bootstrap.php';

$rootPath = dirname(__DIR__);

return [
    'paths' => [
        'migrations' => $rootPath . '/database/migrations',
        'seeds' => $rootPath . '/database/seeds',
    ],

    'environments' => [
        'default_migration_table' => 'phinxlog',
        'default_environment' => 'development',

        'development' => [
            'adapter' => 'pgsql',
            'host' => $config['database']['host'],
            'name' => $config['database']['database'],
            'user' => $config['database']['username'],
            'pass' => $config['database']['password'],
            'port' => $config['database']['port'],
            'charset' => $config['database']['charset'],
            'schema' => 'public',
        ],
    ],

    'version_order' => 'creation',
];
