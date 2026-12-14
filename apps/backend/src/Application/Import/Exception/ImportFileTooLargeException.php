<?php

declare(strict_types=1);

namespace App\Application\Import\Exception;

use RuntimeException;

final class ImportFileTooLargeException extends RuntimeException
{
    public static function forLimit(int $bytes): self
    {
        return new self(sprintf('The import file exceeds the %d byte upload limit.', $bytes));
    }
}
