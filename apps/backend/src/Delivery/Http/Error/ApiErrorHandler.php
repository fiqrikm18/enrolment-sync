<?php

declare(strict_types=1);

namespace App\Delivery\Http\Error;

use App\Application\Import\Exception\ImportConflictException;
use App\Application\Import\Exception\ImportFileTooLargeException;
use App\Application\Import\Exception\ImportNotFoundException;
use App\Application\Import\Exception\InvalidImportException;
use App\Delivery\Http\Response\JsonResponseFactory;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use Slim\Exception\HttpException;
use Slim\Exception\HttpMethodNotAllowedException;
use Slim\Interfaces\ErrorHandlerInterface;
use Throwable;

final readonly class ApiErrorHandler implements ErrorHandlerInterface
{
    public function __construct(
        private JsonResponseFactory $responseFactory,
        private LoggerInterface $logger,
    ) {}

    public function __invoke(
        ServerRequestInterface $request,
        Throwable $exception,
        bool $displayErrorDetails,
        bool $logErrors,
        bool $logErrorDetails,
    ): ResponseInterface {
        $importStatus = match (true) {
            $exception instanceof ImportFileTooLargeException => 413,
            $exception instanceof InvalidImportException => 422,
            $exception instanceof ImportNotFoundException => 404,
            $exception instanceof ImportConflictException => 409,
            default => null,
        };

        if ($importStatus !== null) {
            $status = $importStatus;
            $error = match ($status) {
                413 => '413 Payload Too Large',
                422 => '422 Unprocessable Entity',
                404 => '404 Not Found',
                409 => '409 Conflict',
            };
            $message = $exception->getMessage();
        } else {
            $isHttpException = $exception instanceof HttpException;
            $status = $isHttpException ? $exception->getCode() : 500;

            $error = $isHttpException
                ? $exception->getTitle()
                : '500 Internal Server Error';

            $message = $isHttpException
                ? $exception->getDescription()
                : ($displayErrorDetails ? $exception->getMessage() : 'An unexpected error occurred.');
        }

        if ($logErrors && $status >= 500) {
            $this->logger->error('Unhandled HTTP error', [
                'exception' => $exception,
                'method' => $request->getMethod(),
                'path' => $request->getUri()->getPath(),
            ]);
        }

        $response = $this->responseFactory->create([
            'error' => $error,
            'message' => $message,
        ], $status);

        if ($exception instanceof HttpMethodNotAllowedException) {
            $response = $response->withHeader(
                'Allow',
                implode(', ', $exception->getAllowedMethods()),
            );
        }

        return $response;
    }
}
