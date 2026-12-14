<?php

declare(strict_types=1);

namespace App\Application\Import;

use App\Application\Import\Csv\StagedImportRow;

interface ImportPlanRepositoryInterface
{
    public function createBatch(string $filename, string $checksum): ImportBatch;

    public function markFailed(int $batchId, string $message): void;

    public function getBatch(int $batchId): ?ImportBatch;

    /**
     * @param iterable<StagedImportRow> $rows
     */
    public function buildPreview(int $batchId, iterable $rows): void;

    public function findRows(
        int $batchId,
        ImportRowFilter $filter,
        int $limit,
        int $offset,
    ): ImportRowPage;

    public function apply(int $batchId): ImportResult;
}
