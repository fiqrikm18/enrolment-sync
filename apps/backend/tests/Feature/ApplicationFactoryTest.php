<?php

declare(strict_types=1);

namespace App\Tests\Feature;

use App\Infrastructure\Http\ApplicationFactory;
use PDO;
use PDOException;
use PDOStatement;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\NullLogger;
use Slim\App;
use Slim\Psr7\Factory\ServerRequestFactory;

final class ApplicationFactoryTest extends TestCase
{
    public function testServesHomeRoute(): void
    {
        $response = $this->createApp()->handle($this->request('GET', '/api/v1'));

        self::assertSame(200, $response->getStatusCode());
        self::assertJsonStringEqualsJsonString(
            '{"application":"Enrolment Sync","status":"running"}',
            (string) $response->getBody(),
        );
    }

    public function testServesHealthRoute(): void
    {
        $response = $this->createApp()->handle($this->request('GET', '/api/v1/health'));

        self::assertSame(200, $response->getStatusCode());
        self::assertJsonStringEqualsJsonString(
            '{"status":"ok","database":"connected"}',
            (string) $response->getBody(),
        );
    }

    public function testReturnsJsonNotFound(): void
    {
        $response = $this->createApp()->handle($this->request('GET', '/does-not-exist'));

        self::assertSame(404, $response->getStatusCode());
        self::assertSame('application/json', $response->getHeaderLine('Content-Type'));
        self::assertJsonStringEqualsJsonString(
            '{"error":"404 Not Found","message":"The requested resource could not be found. Please verify the URI and try again."}',
            (string) $response->getBody(),
        );
    }

    public function testReturnsJsonMethodNotAllowed(): void
    {
        $response = $this->createApp()->handle($this->request('POST', '/api/v1/health'));

        self::assertSame(405, $response->getStatusCode());
        self::assertSame('GET', $response->getHeaderLine('Allow'));
    }

    public function testReturnsJsonServerErrorWithoutDetails(): void
    {
        $pdo = new class extends PDO {
            public function __construct() {}

            public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
            {
                throw new PDOException('database down');
            }
        };

        $response = $this->createApp(false, $pdo)->handle($this->request('GET', '/api/v1/health'));

        self::assertSame(500, $response->getStatusCode());
        self::assertSame('application/json', $response->getHeaderLine('Content-Type'));
        self::assertJsonStringEqualsJsonString(
            '{"error":"500 Internal Server Error","message":"An unexpected error occurred."}',
            (string) $response->getBody(),
        );
    }

    private function createApp(bool $debug = false, ?PDO $pdo = null): App
    {
        return ApplicationFactory::create(
            ['app' => ['debug' => $debug]],
            $pdo ?? new PDO('sqlite::memory:'),
            new NullLogger(),
        );
    }

    private function request(string $method, string $path): ServerRequestInterface
    {
        return (new ServerRequestFactory())->createServerRequest($method, $path);
    }
}
