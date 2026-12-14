<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Application\Import\Csv\StagedImportRow;
use DateTimeImmutable;
use DateTimeZone;

final class StagedRowFactory
{
    /**
     * @param array<string, mixed> $overrides
     */
    public static function make(array $overrides = []): StagedImportRow
    {
        $utc = new DateTimeZone('UTC');
        $defaults = [
            'rowNumber' => 2,
            'email' => 'user1@example.com',
            'firstName' => 'Linh',
            'lastName' => 'Nakamura',
            'courseCode' => 'PHY210',
            'role' => 'student',
            'status' => 'active',
            'startsAt' => new DateTimeImmutable('2026-03-11 09:00:00', $utc),
            'endsAt' => new DateTimeImmutable('2026-11-11 17:00:00', $utc),
            'sourceUpdatedAt' => new DateTimeImmutable('2026-02-11 08:00:00', $utc),
            'notes' => null,
            'errors' => [],
        ];

        return new StagedImportRow(...array_merge($defaults, $overrides));
    }
}
