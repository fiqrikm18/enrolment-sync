<?php

declare(strict_types=1);

namespace App\Application\Import\Csv;

final readonly class CsvHeader
{
    /**
     * @param array<string, int> $columns
     */
    public function __construct(
        public array $columns,
        public int $expectedColumnCount,
    ) {
    }
}
