<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Application\Import\EnrolmentImportServiceInterface;
use App\Application\Import\ImportBatch;
use App\Application\Import\ImportResult;
use App\Application\Import\ImportRowFilter;
use App\Application\Import\ImportRowPage;
use App\Application\Import\ImportSource;
use LogicException;
use Throwable;

final class FakeEnrolmentImportService implements EnrolmentImportServiceInterface
{
    public ?ImportBatch $batch = null;

    public ?ImportResult $result = null;

    public ?Throwable $previewFailure = null;

    public ?Throwable $applyFailure = null;

    public ?string $previewedFilename = null;

    public function preview(ImportSource $source): ImportBatch
    {
        if ($this->previewFailure !== null) {
            throw $this->previewFailure;
        }

        $this->previewedFilename = $source->filename;

        return $this->batch ?? throw new LogicException('No preview batch configured.');
    }

    public function getBatch(int $batchId): ImportBatch
    {
        throw new LogicException('Not used by command tests.');
    }

    public function findRows(
        int $batchId,
        ImportRowFilter $filter,
        int $limit = 50,
        int $offset = 0,
    ): ImportRowPage {
        throw new LogicException('Not used by command tests.');
    }

    public function apply(int $batchId): ImportResult
    {
        if ($this->applyFailure !== null) {
            throw $this->applyFailure;
        }

        return $this->result ?? throw new LogicException('No apply result configured.');
    }
}
