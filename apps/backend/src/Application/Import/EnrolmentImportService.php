<?php

declare(strict_types=1);

namespace App\Application\Import;

use App\Application\Import\Csv\CsvHeader;
use App\Application\Import\Csv\EnrolmentCsvReader;
use App\Application\Import\Csv\EnrolmentRowNormalizer;
use App\Application\Import\Csv\StagedImportRow;
use App\Application\Import\Exception\ImportNotFoundException;
use App\Application\Import\Exception\InvalidImportException;
use Generator;
use RuntimeException;
use Throwable;

final readonly class EnrolmentImportService implements EnrolmentImportServiceInterface
{
    public function __construct(
        private ImportPlanRepositoryInterface $repository,
        private EnrolmentCsvReader $reader,
        private EnrolmentRowNormalizer $normalizer,
    ) {
    }

    public function preview(ImportSource $source): ImportBatch
    {
        $temporary = tmpfile();

        if ($temporary === false) {
            throw new RuntimeException('Could not create a temporary import file.');
        }

        try {
            $hash = hash_init('sha256');
            $stream = $source->stream();

            while (!feof($stream)) {
                $chunk = fread($stream, 8192);

                if ($chunk === false) {
                    throw new InvalidImportException('Could not read the import file.');
                }

                if ($chunk === '') {
                    break;
                }

                hash_update($hash, $chunk);

                if (fwrite($temporary, $chunk) === false) {
                    throw new RuntimeException('Could not spool the import file.');
                }
            }

            rewind($temporary);

            $header = $this->reader->readHeader($temporary);
            $this->assertHasDataRows($temporary, $header);

            $filename = basename($source->filename);
            $batch = $this->repository->createBatch(
                $filename === '' ? 'import.csv' : $filename,
                hash_final($hash),
            );

            try {
                $this->repository->buildPreview(
                    $batch->id,
                    $this->stagedRows($temporary, $header),
                );
            } catch (Throwable $exception) {
                $this->repository->markFailed($batch->id, $exception->getMessage());

                throw $exception;
            }

            return $this->getBatch($batch->id);
        } finally {
            fclose($temporary);
        }
    }

    public function getBatch(int $batchId): ImportBatch
    {
        return $this->repository->getBatch($batchId)
            ?? throw ImportNotFoundException::withId($batchId);
    }

    public function findRows(
        int $batchId,
        ImportRowFilter $filter,
        int $limit = 50,
        int $offset = 0,
    ): ImportRowPage {
        $this->getBatch($batchId);

        if ($limit < 1 || $limit > 200) {
            throw new InvalidImportException('Limit must be between 1 and 200.');
        }

        if ($offset < 0) {
            throw new InvalidImportException('Offset must not be negative.');
        }

        return $this->repository->findRows($batchId, $filter, $limit, $offset);
    }

    public function apply(int $batchId): ImportResult
    {
        return $this->repository->apply($batchId);
    }

    /**
     * @return Generator<StagedImportRow>
     */
    private function stagedRows($stream, CsvHeader $header): Generator
    {
        $records = 0;

        foreach ($this->reader->records($stream, $header) as $record) {
            $records++;

            yield $this->normalizer->normalise($record);
        }

        if ($records === 0) {
            throw new InvalidImportException('The import file contains no data rows.');
        }
    }

    /**
     * @param resource $stream
     */
    private function assertHasDataRows($stream, CsvHeader $header): void
    {
        $position = ftell($stream);

        if ($position === false) {
            throw new InvalidImportException('Could not inspect the import file.');
        }

        $hasRows = false;

        foreach ($this->reader->records($stream, $header) as $record) {
            $hasRows = true;
            break;
        }

        if (fseek($stream, $position) !== 0) {
            throw new InvalidImportException('Could not rewind the import file.');
        }

        if (!$hasRows) {
            throw new InvalidImportException('The import file contains no data rows.');
        }
    }
}
