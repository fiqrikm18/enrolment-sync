<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Delivery\Http\Error\ApiErrorHandler;
use App\Delivery\Http\Response\JsonResponseFactory;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;
use Slim\Exception\HttpMethodNotAllowedException;
use Slim\Exception\HttpNotFoundException;
use Slim\Psr7\Factory\ResponseFactory;
use Slim\Psr7\Factory\ServerRequestFactory;

use App\Application\Import\Exception\ImportConflictException;
use App\Application\Import\Exception\ImportFileTooLargeException;
use App\Application\Import\Exception\ImportNotFoundException;
use App\Application\Import\Exception\InvalidImportException;

final class ApiErrorHandlerTest extends TestCase
{
    public function testRendersNotFoundAsJson(): void
    {
        $request = (new ServerRequestFactory())->createServerRequest('GET', '/missing');

        $response = $this->handler()(
            $request,
            new HttpNotFoundException($request),
            false,
            true,
            true,
        );

        self::assertSame(404, $response->getStatusCode());
        self::assertSame('application/json', $response->getHeaderLine('Content-Type'));
        self::assertJsonStringEqualsJsonString(
            '{"error":"404 Not Found","message":"The requested resource could not be found. Please verify the URI and try again."}',
            (string) $response->getBody(),
        );
    }

    public function testAddsAllowHeaderForMethodNotAllowed(): void
    {
        $request = (new ServerRequestFactory())->createServerRequest('POST', '/api/v1/health');
        $exception = (new HttpMethodNotAllowedException($request))->setAllowedMethods(['GET']);

        $response = $this->handler()($request, $exception, false, true, true);

        self::assertSame(405, $response->getStatusCode());
        self::assertSame('GET', $response->getHeaderLine('Allow'));
    }

    public function testHidesInternalErrorDetailsWhenDebugIsOff(): void
    {
        $request = (new ServerRequestFactory())->createServerRequest('GET', '/api/v1/health');

        $response = $this->handler()(
            $request,
            new RuntimeException('secret database detail'),
            false,
            true,
            true,
        );

        self::assertSame(500, $response->getStatusCode());
        self::assertJsonStringEqualsJsonString(
            '{"error":"500 Internal Server Error","message":"An unexpected error occurred."}',
            (string) $response->getBody(),
        );
    }

    public function testShowsInternalErrorDetailsWhenDebugIsOn(): void
    {
        $request = (new ServerRequestFactory())->createServerRequest('GET', '/api/v1/health');

        $response = $this->handler()(
            $request,
            new RuntimeException('secret database detail'),
            true,
            true,
            true,
        );

        self::assertJsonStringEqualsJsonString(
            '{"error":"500 Internal Server Error","message":"secret database detail"}',
            (string) $response->getBody(),
        );
    }

    public function testRendersImportErrorsWithTheirStatusAndMessage(): void
    {
        $request = (new ServerRequestFactory())->createServerRequest('GET', '/api/v1/imports/1');

        $cases = [
            [new InvalidImportException('The limit is not valid.'), 422, '422 Unprocessable Entity'],
            [
                ImportFileTooLargeException::forLimit(1024),
                413,
                '413 Payload Too Large',
            ],
            [ImportNotFoundException::withId(1), 404, '404 Not Found'],
            [ImportConflictException::alreadyApplied(1), 409, '409 Conflict'],
        ];

        foreach ($cases as [$exception, $status, $error]) {
            $response = $this->handler()($request, $exception, false, true, true);

            self::assertSame($status, $response->getStatusCode());
            self::assertSame(
                ['error' => $error, 'message' => $exception->getMessage()],
                json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR),
            );
        }
    }

    private function handler(): ApiErrorHandler
    {
        return new ApiErrorHandler(
            new JsonResponseFactory(new ResponseFactory()),
            new NullLogger(),
        );
    }
}
