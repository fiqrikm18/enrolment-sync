<?php

declare(strict_types=1);

use App\Infrastructure\Database\ConnectionFactory;
use Slim\Factory\AppFactory;

require dirname(__DIR__) . '/vendor/autoload.php';

$config = require dirname(__DIR__) . '/config/bootstrap.php';

$pdo = ConnectionFactory::create($config);

$app = AppFactory::create();

$app->addRoutingMiddleware();
$app->addErrorMiddleware(
    $config['app']['debug'],
    true,
    true,
);

$app->get('/', function ($request, $response) {
    $payload = [
        'application' => 'Enrolment Sync',
        'status' => 'running',
    ];

    $response->getBody()->write(
        json_encode($payload, JSON_THROW_ON_ERROR)
    );

    return $response->withHeader('Content-Type', 'application/json');
});

$app->get('/health', function ($request, $response) use ($pdo) {
    $pdo->query('SELECT 1');

    $response->getBody()->write(
        json_encode([
            'status' => 'ok',
            'database' => 'connected',
        ], JSON_THROW_ON_ERROR)
    );

    return $response->withHeader('Content-Type', 'application/json');
});

$app->run();
