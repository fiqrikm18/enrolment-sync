<?php

declare(strict_types=1);

namespace App\Tests\Feature;

use App\Application\Import\EnrolmentImportServiceInterface;
use App\Application\Import\ImportBatch;
use App\Application\Import\ImportResult;
use App\Application\Import\ImportRowFilter;
use App\Application\Import\ImportRowPage;
use App\Application\Import\ImportSource;
use App\Delivery\Http\Controller\HealthController;
use App\Delivery\Http\Controller\HomeController;
use App\Delivery\Http\Controller\ImportController;
use App\Delivery\Http\Response\ImportPresenter;
use App\Delivery\Http\Response\JsonResponseFactory;
use App\Delivery\Http\Routing\ApiRoutes;
use LogicException;
use PDO;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Slim\Factory\AppFactory as SlimAppFactory;
use Slim\Psr7\Factory\ServerRequestFactory;

final class ApiRoutesTest extends TestCase
{
    public function testRegistersHomeRoute(): void
    {
        $response = $this->handle('GET', '/api/v1');

        self::assertSame(200, $response->getStatusCode());
        self::assertJsonStringEqualsJsonString(
            '{"application":"Enrolment Sync","status":"running"}',
            (string) $response->getBody(),
        );
    }

    public function testRegistersHealthRoute(): void
    {
        $response = $this->handle('GET', '/api/v1/health');

        self::assertSame(200, $response->getStatusCode());
        self::assertJsonStringEqualsJsonString(
            '{"status":"ok","database":"connected"}',
            (string) $response->getBody(),
        );
    }

    private function handle(string $method, string $path): ResponseInterface
    {
        $app = SlimAppFactory::create();
        $app->addRoutingMiddleware();

        $responseFactory = new JsonResponseFactory($app->getResponseFactory());
        $routes = new ApiRoutes(
            new HomeController($responseFactory),
            new HealthController(new PDO('sqlite::memory:'), $responseFactory),
            new ImportController(
                $this->importService(),
                $responseFactory,
                new ImportPresenter(),
                1024,
            ),
        );
        $routes->register($app);

        $request = (new ServerRequestFactory())->createServerRequest($method, $path);

        return $app->handle($request);
    }

    private function importService(): EnrolmentImportServiceInterface
    {
        return new class implements EnrolmentImportServiceInterface {
            public function preview(ImportSource $source): ImportBatch
            {
                throw new LogicException('Not used by routing tests.');
            }

            public function getBatch(int $batchId): ImportBatch
            {
                throw new LogicException('Not used by routing tests.');
            }

            public function findRows(
                int $batchId,
                ImportRowFilter $filter,
                int $limit = 50,
                int $offset = 0,
            ): ImportRowPage {
                throw new LogicException('Not used by routing tests.');
            }

            public function apply(int $batchId): ImportResult
            {
                throw new LogicException('Not used by routing tests.');
            }
        };
    }
}
