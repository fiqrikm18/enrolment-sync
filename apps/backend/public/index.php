<?php

declare(strict_types=1);

use App\Infrastructure\Database\ConnectionFactory;
use App\Infrastructure\Http\ApplicationFactory;
use App\Infrastructure\Logging\LoggerFactory;

require dirname(__DIR__) . '/vendor/autoload.php';

$config = require dirname(__DIR__) . '/config/bootstrap.php';

$connectionFactory = new ConnectionFactory();
$pdo = $connectionFactory->create($config);
$logger = LoggerFactory::create($config);

ApplicationFactory::create($config, $pdo, $logger)->run();
