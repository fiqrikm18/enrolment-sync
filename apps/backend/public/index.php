<?php

declare(strict_types=1);

use App\Infrastructure\Database\ConnectionFactory;
use Slim\Factory\AppFactory;

require dirname(__DIR__) . '/vendor/autoload.php';

$config = require dirname(__DIR__) . '/config/bootstrap.php';

$pdo = ConnectionFactory::create($config);

$app = AppFactory::create();

$app->get('/health', function ($request, $response) use ($pdo) {
    $pdo->query('SELECT 1');

    $response->getBody()->write(
        json_encode(['status' => 'ok'])
    );

    return $response->withHeader(
        'Content-Type',
        'application/json'
    );
});

$app->run();
