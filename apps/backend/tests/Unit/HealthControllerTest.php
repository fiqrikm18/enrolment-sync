<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Delivery\Http\Controller\HealthController;
use App\Delivery\Http\Response\JsonResponseFactory;
use PDO;
use PDOException;
use PDOStatement;
use PHPUnit\Framework\TestCase;
use Slim\Psr7\Factory\ResponseFactory;
use Slim\Psr7\Factory\ServerRequestFactory;

final class HealthControllerTest extends TestCase
{
    public function testReportsDatabaseConnection(): void
    {
        $controller = new HealthController(
            new PDO('sqlite::memory:'),
            new JsonResponseFactory(new ResponseFactory()),
        );
        $request = (new ServerRequestFactory())->createServerRequest('GET', '/api/v1/health');

        $response = $controller($request);

        self::assertSame(200, $response->getStatusCode());
        self::assertJsonStringEqualsJsonString(
            '{"status":"ok","database":"connected"}',
            (string) $response->getBody(),
        );
    }

    public function testDatabaseFailureBubblesUp(): void
    {
        $pdo = new class extends PDO {
            public function __construct() {}

            public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
            {
                throw new PDOException('database unavailable');
            }
        };

        $controller = new HealthController(
            $pdo,
            new JsonResponseFactory(new ResponseFactory()),
        );
        $request = (new ServerRequestFactory())->createServerRequest('GET', '/api/v1/health');

        $this->expectException(PDOException::class);
        $controller($request);
    }
}
