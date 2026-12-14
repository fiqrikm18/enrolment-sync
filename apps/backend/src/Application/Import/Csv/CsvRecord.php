<?php

declare(strict_types=1);

namespace App\Application\Import\Csv;

final readonly class CsvRecord
{
    /**
     * @param array<string, string>|null $values
     */
    public function __construct(
        public int $rowNumber,
        public ?array $values,
        public int $actualColumns,
        public int $expectedColumns,
    ) {
    }
}
