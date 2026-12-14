<?php

declare(strict_types=1);

namespace App\Application\Import\Cli;

use App\Application\Import\ImportAction;

final readonly class CliImportRow
{
    public function __construct(
        public int $line,
        public ImportAction $action,
        public CliImportReason $reason,
    ) {
    }
}
