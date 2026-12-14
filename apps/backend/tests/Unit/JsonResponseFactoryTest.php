<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Delivery\Http\Response\JsonResponseFactory;
use PHPUnit\Framework\TestCase;
use Slim\Psr7\Factory\ResponseFactory;

final class JsonResponseFactoryTest extends TestCase
{
    public function testCreatesJsonResponse(): void
    {
        $factory = new JsonResponseFactory(new ResponseFactory());

        $response = $factory->create(['status' => 'ok'], 201);

        self::assertSame(201, $response->getStatusCode());
        self::assertSame('application/json', $response->getHeaderLine('Content-Type'));
        self::assertSame('{"status":"ok"}', (string) $response->getBody());
    }
}
