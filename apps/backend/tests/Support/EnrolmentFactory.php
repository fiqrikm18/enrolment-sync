<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Domain\Enrolment\Enrolment;
use App\Domain\Enrolment\EnrolmentRole;
use App\Domain\Enrolment\EnrolmentStatus;
use DateTimeImmutable;
use DateTimeZone;

final class EnrolmentFactory
{
    /**
     * @param array<string, mixed> $overrides
     */
    public static function make(array $overrides = []): Enrolment
    {
        $defaults = [
            'id' => null,
            'email' => 'user1@example.com',
            'firstName' => 'Linh',
            'lastName' => 'Nakamura',
            'courseCode' => 'PHY210',
            'role' => EnrolmentRole::Student,
            'startsAt' => new DateTimeImmutable('2026-03-11 09:00:00', new DateTimeZone('UTC')),
            'endsAt' => new DateTimeImmutable('2026-11-11 17:00:00', new DateTimeZone('UTC')),
            'status' => EnrolmentStatus::Active,
            'sourceUpdatedAt' => new DateTimeImmutable('2026-02-11 08:00:00', new DateTimeZone('UTC')),
            'notes' => null,
            'createdAt' => null,
            'updatedAt' => null,
        ];

        return new Enrolment(...array_merge($defaults, $overrides));
    }
}
