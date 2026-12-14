<?php

declare(strict_types=1);

namespace App\Application\Import;

use DateTimeImmutable;

final readonly class ImportBatch
{
    public function __construct(
        public int $id,
        public string $filename,
        public string $checksum,
        public ImportStatus $status,
        public int $createCount,
        public int $updateCount,
        public int $unchangedCount,
        public int $skipCount,
        public int $conflictCount,
        public int $deleteCount,
        public int $appliedCreated,
        public int $appliedUpdated,
        public int $appliedDeleted,
        public bool $deletionsSkipped,
        public ?string $errorMessage,
        public DateTimeImmutable $createdAt,
        public ?DateTimeImmutable $appliedAt,
    ) {
    }
}
