<?php

declare(strict_types=1);

namespace App\Application\Import;

use DateTimeImmutable;

final readonly class ImportRow
{
    /**
     * @param array<string, mixed>|null $before
     * @param array<string, mixed>|null $after
     * @param list<string> $changedFields
     * @param list<array{field: string, message: string}> $errors
     */
    public function __construct(
        public ?int $rowNumber,
        public ?ImportAction $action,
        public ?ImportReason $reason,
        public ?string $email,
        public ?string $courseCode,
        public ?DateTimeImmutable $startsAt,
        public ?array $before,
        public ?array $after,
        public array $changedFields,
        public array $errors,
    ) {
    }
}
