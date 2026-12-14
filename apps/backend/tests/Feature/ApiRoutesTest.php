<?php

declare(strict_types=1);

namespace App\Tests\Feature;

use App\Delivery\Http\Controller\HealthController;
use App\Delivery\Http\Controller\HomeController;
use App\Delivery\Http\Response\JsonResponseFactory;
use App\Delivery\Http\Routing\ApiRoutes;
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
        );
        $routes->register($app);

        $request = (new ServerRequestFactory())->createServerRequest($method, $path);

        return $app->handle($request);
    }
}
