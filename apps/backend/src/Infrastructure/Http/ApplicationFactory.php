<?php

declare(strict_types=1);

namespace App\Infrastructure\Http;

use App\Delivery\Http\Controller\HealthController;
use App\Delivery\Http\Controller\HomeController;
use App\Delivery\Http\Error\ApiErrorHandler;
use App\Delivery\Http\Response\JsonResponseFactory;
use App\Delivery\Http\Routing\ApiRoutes;
use PDO;
use Psr\Log\LoggerInterface;
use Slim\App;
use Slim\Factory\AppFactory;

final class ApplicationFactory
{
    public static function create(
        array $config,
        PDO $pdo,
        LoggerInterface $logger,
    ): App {
        $app = AppFactory::create();

        $responseFactory = new JsonResponseFactory($app->getResponseFactory());

        $app->addRoutingMiddleware();
        $app->addErrorMiddleware(
            $config['app']['debug'],
            true,
            true,
            $logger,
        )->setDefaultErrorHandler(
            new ApiErrorHandler($responseFactory, $logger),
        );

        $routes = new ApiRoutes(
            new HomeController($responseFactory),
            new HealthController($pdo, $responseFactory),
        );
        $routes->register($app);

        return $app;
    }
}
