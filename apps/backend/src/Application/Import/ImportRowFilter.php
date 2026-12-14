<?php

declare(strict_types=1);

namespace App\Application\Import;

final readonly class ImportRowFilter
{
    public function __construct(
        public ?ImportAction $action = null,
        public ?string $reason = null,
    ) {
    }
}
