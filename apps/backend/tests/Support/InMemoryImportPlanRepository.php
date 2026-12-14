<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Application\Import\Csv\StagedImportRow;
use App\Application\Import\ImportBatch;
use App\Application\Import\ImportPlanRepositoryInterface;
use App\Application\Import\ImportResult;
use App\Application\Import\ImportRowFilter;
use App\Application\Import\ImportRowPage;
use App\Application\Import\ImportStatus;
use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;

final class InMemoryImportPlanRepository implements ImportPlanRepositoryInterface
{
    public int $createBatchCalls = 0;

    public bool $failed = false;

    public ?string $failureMessage = null;

    /** @var list<StagedImportRow> */
    public array $stagedRows = [];

    public ?\Throwable $failure = null;

    public ?ImportResult $result = null;

    private ?ImportBatch $batch = null;

    private ?ImportBatch $previewedBatch = null;

    public function createBatch(string $filename, string $checksum): ImportBatch
    {
        $this->createBatchCalls++;

        $this->batch = new ImportBatch(
            id: 1,
            filename: $filename,
            checksum: $checksum,
            status: ImportStatus::Staged,
            createCount: 0,
            updateCount: 0,
            unchangedCount: 0,
            skipCount: 0,
            conflictCount: 0,
            deleteCount: 0,
            appliedCreated: 0,
            appliedUpdated: 0,
            appliedDeleted: 0,
            deletionsSkipped: false,
            errorMessage: null,
            createdAt: new DateTimeImmutable('2026-12-14 09:00:00', new DateTimeZone('UTC')),
            appliedAt: null,
        );

        return $this->batch;
    }

    public function markFailed(int $batchId, string $message): void
    {
        $this->failed = true;
        $this->failureMessage = $message;
    }

    public function getBatch(int $batchId): ?ImportBatch
    {
        if ($batchId !== 1) {
            return null;
        }

        if ($this->batch === null) {
            $this->batch = new ImportBatch(
                id: 1,
                filename: 'enrolments.csv',
                checksum: str_repeat('a', 64),
                status: ImportStatus::Staged,
                createCount: 0,
                updateCount: 0,
                unchangedCount: 0,
                skipCount: 0,
                conflictCount: 0,
                deleteCount: 0,
                appliedCreated: 0,
                appliedUpdated: 0,
                appliedDeleted: 0,
                deletionsSkipped: false,
                errorMessage: null,
                createdAt: new DateTimeImmutable('2026-12-14 09:00:00', new DateTimeZone('UTC')),
                appliedAt: null,
            );
        }

        return $this->previewedBatch ?? $this->batch;
    }

    public function buildPreview(int $batchId, iterable $rows): void
    {
        if ($this->failure !== null) {
            throw $this->failure;
        }

        $valid = 0;
        $invalid = 0;

        foreach ($rows as $row) {
            $this->stagedRows[] = $row;
            $row->errors === [] ? $valid++ : $invalid++;
        }

        $this->previewedBatch = new ImportBatch(
            id: 1,
            filename: $this->batch?->filename ?? 'enrolments.csv',
            checksum: $this->batch?->checksum ?? str_repeat('a', 64),
            status: ImportStatus::Previewed,
            createCount: $valid,
            updateCount: 0,
            unchangedCount: 0,
            skipCount: $invalid,
            conflictCount: 0,
            deleteCount: 0,
            appliedCreated: 0,
            appliedUpdated: 0,
            appliedDeleted: 0,
            deletionsSkipped: false,
            errorMessage: null,
            createdAt: $this->batch?->createdAt
                ?? new DateTimeImmutable('2026-12-14 09:00:00', new DateTimeZone('UTC')),
            appliedAt: null,
        );
    }

    public function findRows(
        int $batchId,
        ImportRowFilter $filter,
        int $limit,
        int $offset,
    ): ImportRowPage {
        return new ImportRowPage($batchId, 0, $limit, $offset, []);
    }

    public function apply(int $batchId): ImportResult
    {
        return $this->result ?? throw new RuntimeException('No apply result configured.');
    }
}
