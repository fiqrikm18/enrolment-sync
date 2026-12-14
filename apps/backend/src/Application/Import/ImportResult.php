<?php

declare(strict_types=1);

namespace App\Application\Import;

use DateTimeImmutable;

final readonly class ImportResult
{
    public function __construct(
        public int $batchId,
        public ImportStatus $status,
        public int $created,
        public int $updated,
        public int $deleted,
        public DateTimeImmutable $appliedAt,
    ) {
    }
}
