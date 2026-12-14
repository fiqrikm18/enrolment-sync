<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Delivery\Http\Controller\HomeController;
use App\Delivery\Http\Response\JsonResponseFactory;
use PHPUnit\Framework\TestCase;
use Slim\Psr7\Factory\ResponseFactory;
use Slim\Psr7\Factory\ServerRequestFactory;

final class HomeControllerTest extends TestCase
{
    public function testReturnsApplicationStatus(): void
    {
        $controller = new HomeController(new JsonResponseFactory(new ResponseFactory()));
        $request = (new ServerRequestFactory())->createServerRequest('GET', '/api/v1');

        $response = $controller($request);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('application/json', $response->getHeaderLine('Content-Type'));
        self::assertJsonStringEqualsJsonString(
            '{"application":"Enrolment Sync","status":"running"}',
            (string) $response->getBody(),
        );
    }
}
