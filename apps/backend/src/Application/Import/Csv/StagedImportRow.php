<?php

declare(strict_types=1);

namespace App\Application\Import\Csv;

use App\Application\Import\RowValidationReason;
use DateTimeImmutable;

final readonly class StagedImportRow
{
    /**
     * @param list<array{field: string, message: string}> $errors
     */
    public function __construct(
        public int $rowNumber,
        public ?string $email,
        public ?string $firstName,
        public ?string $lastName,
        public ?string $courseCode,
        public ?string $role,
        public ?string $status,
        public ?DateTimeImmutable $startsAt,
        public ?DateTimeImmutable $endsAt,
        public ?DateTimeImmutable $sourceUpdatedAt,
        public ?string $notes,
        public array $errors = [],
        public ?RowValidationReason $failureReason = null,
    ) {
    }
}
