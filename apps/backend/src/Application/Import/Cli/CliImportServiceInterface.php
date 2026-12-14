<?php

declare(strict_types=1);

namespace App\Application\Import\Cli;

use App\Application\Import\ImportSource;

interface CliImportServiceInterface
{
    /**
     * @return iterable<CliImportRow>
     */
    public function dryRun(ImportSource $source): iterable;

    /**
     * @return iterable<CliImportRow>
     */
    public function import(ImportSource $source): iterable;
}
