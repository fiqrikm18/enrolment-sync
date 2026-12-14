<?php

declare(strict_types=1);

use Dotenv\Dotenv;
use Slim\Factory\AppFactory;

require dirname(__DIR__) . '/vendor/autoload.php';

$env = Dotenv::createUnsafeImmutable(
    dirname(__DIR__, 1)
);

$env->safeLoad();

$app = AppFactory::create();

$app->addBodyParsingMiddleware();

$app->get('/health', function ($request, $response) {
    $response->getBody()->write(
        json_encode([
            'status' => 'ok',
            'application' => 'enrolment-sync',
        ], JSON_THROW_ON_ERROR)
    );

    return $response->withHeader(
        'Content-Type',
        'application/json'
    );
});

$app->run();
