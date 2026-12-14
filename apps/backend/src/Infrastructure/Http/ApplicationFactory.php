<?php

declare(strict_types=1);

namespace App\Infrastructure\Http;

use App\Application\Import\Csv\EnrolmentCsvReader;
use App\Application\Import\Csv\EnrolmentRowNormalizer;
use App\Application\Import\Csv\UtcTimestampParser;
use App\Application\Import\EnrolmentImportService;
use App\Delivery\Http\Controller\HealthController;
use App\Delivery\Http\Controller\HomeController;
use App\Delivery\Http\Controller\ImportController;
use App\Delivery\Http\Error\ApiErrorHandler;
use App\Delivery\Http\Response\ImportPresenter;
use App\Delivery\Http\Response\JsonResponseFactory;
use App\Delivery\Http\Routing\ApiRoutes;
use App\Infrastructure\Database\Repository\PdoImportPlanRepository;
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

        $importConfig = $config['import'] ?? [
            'max_file_size' => 134_217_728,
            'batch_size' => 500,
        ];

        $importService = new EnrolmentImportService(
            new PdoImportPlanRepository($pdo, (int) $importConfig['batch_size']),
            new EnrolmentCsvReader(),
            new EnrolmentRowNormalizer(new UtcTimestampParser()),
        );

        $routes = new ApiRoutes(
            new HomeController($responseFactory),
            new HealthController($pdo, $responseFactory),
            new ImportController(
                $importService,
                $responseFactory,
                new ImportPresenter(),
                (int) $importConfig['max_file_size'],
            ),
        );
        $routes->register($app);

        return $app;
    }
}
