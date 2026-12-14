<?php

declare(strict_types=1);

namespace App\Application\Import\Exception;

use RuntimeException;

final class ImportNotFoundException extends RuntimeException
{
    public static function withId(int $id): self
    {
        return new self(sprintf('Import batch %d was not found.', $id));
    }
}
