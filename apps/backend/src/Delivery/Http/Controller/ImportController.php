<?php

declare(strict_types=1);

namespace App\Delivery\Http\Controller;

use App\Application\Import\EnrolmentImportServiceInterface;
use App\Application\Import\Exception\ImportFileTooLargeException;
use App\Application\Import\Exception\InvalidImportException;
use App\Application\Import\ImportAction;
use App\Application\Import\ImportRowFilter;
use App\Application\Import\ImportSource;
use App\Delivery\Http\Response\ImportPresenter;
use App\Delivery\Http\Response\JsonResponseFactory;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\UploadedFileInterface;
use RuntimeException;

final readonly class ImportController
{
    public function __construct(
        private EnrolmentImportServiceInterface $service,
        private JsonResponseFactory $responseFactory,
        private ImportPresenter $presenter,
        private int $maxFileSize,
    ) {}

    public function preview(ServerRequestInterface $request): ResponseInterface
    {
        $upload = $request->getUploadedFiles()['file'] ?? null;

        if (!$upload instanceof UploadedFileInterface) {
            throw new InvalidImportException('The request must include a file upload named "file".');
        }

        if ($upload->getError() !== UPLOAD_ERR_OK) {
            throw new InvalidImportException('The file upload failed. Please try again.');
        }

        $size = $upload->getSize();

        if ($size !== null && $size > $this->maxFileSize) {
            throw ImportFileTooLargeException::forLimit($this->maxFileSize);
        }

        $temporary = tmpfile();

        if ($temporary === false) {
            throw new RuntimeException('Could not create a temporary import file.');
        }

        try {
            $stream = $upload->getStream();
            $copied = 0;

            while (!$stream->eof()) {
                $chunk = $stream->read(8192);

                if ($chunk === '') {
                    break;
                }

                $copied += strlen($chunk);

                if ($copied > $this->maxFileSize) {
                    throw ImportFileTooLargeException::forLimit($this->maxFileSize);
                }

                if (fwrite($temporary, $chunk) === false) {
                    throw new RuntimeException('Could not spool the import file.');
                }
            }

            rewind($temporary);

            $batch = $this->service->preview(new ImportSource(
                $upload->getClientFilename() ?: 'upload.csv',
                $temporary,
            ));

            return $this->responseFactory->create($this->presenter->batch($batch), 201);
        } finally {
            fclose($temporary);
        }
    }

    public function show(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        $batch = $this->service->getBatch($this->batchId($args));

        return $this->responseFactory->create($this->presenter->batch($batch));
    }

    public function rows(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        $query = $request->getQueryParams();

        $action = null;

        if (array_key_exists('action', $query)) {
            $action = ImportAction::tryFrom($this->stringParameter($query, 'action'))
                ?? throw new InvalidImportException('The action filter is not recognised.');
        }

        $reason = array_key_exists('reason', $query)
            ? $this->stringParameter($query, 'reason')
            : null;

        $page = $this->service->findRows(
            $this->batchId($args),
            new ImportRowFilter(
                action: $action,
                reason: $reason === '' ? null : $reason,
            ),
            $this->pagination($query, 'limit', 50, 1, 200),
            $this->pagination($query, 'offset', 0, 0, PHP_INT_MAX),
        );

        return $this->responseFactory->create($this->presenter->page($page));
    }

    public function apply(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        $result = $this->service->apply($this->batchId($args));

        return $this->responseFactory->create($this->presenter->result($result));
    }

    /**
     * @param array<string, string> $args
     */
    private function batchId(array $args): int
    {
        return (int) ($args['id'] ?? 0);
    }

    /**
     * @param array<string, mixed> $query
     */
    private function stringParameter(array $query, string $name): string
    {
        $value = $query[$name] ?? null;

        if (!is_string($value)) {
            throw new InvalidImportException(sprintf('%s must be a single value.', $name));
        }

        return $value;
    }

    /**
     * @param array<string, mixed> $query
     */
    private function pagination(
        array $query,
        string $name,
        int $default,
        int $minimum,
        int $maximum,
    ): int {
        if (!array_key_exists($name, $query)) {
            return $default;
        }

        $value = $this->stringParameter($query, $name);

        if ($value === '' || !ctype_digit($value)) {
            throw new InvalidImportException(sprintf('%s must be a positive integer.', $name));
        }

        $number = (int) $value;

        if ($number < $minimum || $number > $maximum) {
            throw new InvalidImportException(sprintf(
                '%s must be between %d and %d.',
                $name,
                $minimum,
                $maximum,
            ));
        }

        return $number;
    }
}
