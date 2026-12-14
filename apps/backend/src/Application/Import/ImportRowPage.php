<?php

declare(strict_types=1);

namespace App\Application\Import;

final readonly class ImportRowPage
{
    /**
     * @param list<ImportRow> $rows
     */
    public function __construct(
        public int $batchId,
        public int $total,
        public int $limit,
        public int $offset,
        public array $rows,
    ) {
    }
}
