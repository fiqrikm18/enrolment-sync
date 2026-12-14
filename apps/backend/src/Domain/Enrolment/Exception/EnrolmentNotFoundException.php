<?php

declare(strict_types=1);

namespace App\Domain\Enrolment\Exception;

use RuntimeException;

final class EnrolmentNotFoundException extends RuntimeException
{
    public static function withId(int $id): self
    {
        return new self(sprintf('Enrolment %d was not found.', $id));
    }
}
