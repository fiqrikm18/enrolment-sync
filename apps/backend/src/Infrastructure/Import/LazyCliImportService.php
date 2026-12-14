<?php

declare(strict_types=1);

namespace App\Infrastructure\Import;

use App\Application\Import\Cli\CliImportRow;
use App\Application\Import\Cli\CliImportServiceInterface;
use App\Application\Import\ImportSource;
use Closure;

final readonly class LazyCliImportService implements CliImportServiceInterface
{
    /**
     * @param Closure(): CliImportServiceInterface $factory
     */
    public function __construct(
        private Closure $factory,
    ) {
    }

    public function dryRun(ImportSource $source): iterable
    {
        return ($this->factory)()->dryRun($source);
    }

    public function import(ImportSource $source): iterable
    {
        return ($this->factory)()->import($source);
    }
}
