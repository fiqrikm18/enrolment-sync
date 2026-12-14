<?php

declare(strict_types=1);

namespace App\Application\Import\Exception;

use RuntimeException;

final class ImportConflictException extends RuntimeException
{
    public static function alreadyApplied(int $id): self
    {
        return new self(sprintf('Import batch %d has already been applied.', $id));
    }

    public static function notPreviewed(int $id): self
    {
        return new self(sprintf('Import batch %d is not ready to apply.', $id));
    }
}
