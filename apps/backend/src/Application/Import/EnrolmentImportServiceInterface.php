<?php

declare(strict_types=1);

namespace App\Application\Import;

interface EnrolmentImportServiceInterface
{
    public function preview(ImportSource $source): ImportBatch;

    public function getBatch(int $batchId): ImportBatch;

    public function findRows(
        int $batchId,
        ImportRowFilter $filter,
        int $limit = 50,
        int $offset = 0,
    ): ImportRowPage;

    public function apply(int $batchId): ImportResult;
}
