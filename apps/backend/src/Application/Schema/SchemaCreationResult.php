<?php

declare(strict_types=1);

namespace App\Application\Schema;

final readonly class SchemaCreationResult
{
    /**
     * @param list<string> $output
     */
    public function __construct(
        public string $database,
        public bool $databaseCreated,
        public bool $schemaUpToDate,
        public array $output,
    ) {
    }
}
