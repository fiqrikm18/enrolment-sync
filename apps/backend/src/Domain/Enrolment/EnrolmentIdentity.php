<?php

declare(strict_types=1);

namespace App\Domain\Enrolment;

use DateTimeImmutable;

final readonly class EnrolmentIdentity
{
    public function __construct(
        public string $email,
        public string $courseCode,
        public DateTimeImmutable $startsAt,
    ) {
    }
}
