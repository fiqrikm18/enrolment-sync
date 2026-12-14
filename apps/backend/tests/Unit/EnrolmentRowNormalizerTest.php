<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Application\Import\Csv\CsvRecord;
use App\Application\Import\Csv\EnrolmentRowNormalizer;
use App\Application\Import\Csv\UtcTimestampParser;
use App\Application\Import\RowValidationReason;
use PHPUnit\Framework\TestCase;

final class EnrolmentRowNormalizerTest extends TestCase
{
    private EnrolmentRowNormalizer $normalizer;

    protected function setUp(): void
    {
        $this->normalizer = new EnrolmentRowNormalizer(new UtcTimestampParser());
    }

    public function testNormalisesValidRow(): void
    {
        $row = $this->normalizer->normalise($this->record([
            'email' => '  USER1@Example.COM ',
            'first_name' => " Linh \t  Mei ",
            'last_name' => ' Nakamura ',
            'course_code' => ' PHY210 ',
            'role' => 'student',
            'starts_at' => '2026-03-11T09:00:00',
            'ends_at' => '2026-11-11T17:00:00',
            'status' => 'active',
            'source_updated_at' => '2026-02-11T08:00:00',
            'notes' => '  keep me  ',
        ]));

        self::assertSame([], $row->errors);
        self::assertSame('user1@example.com', $row->email);
        self::assertSame('Linh Mei', $row->firstName);
        self::assertSame('Nakamura', $row->lastName);
        self::assertSame('PHY210', $row->courseCode);
        self::assertSame('student', $row->role);
        self::assertSame('active', $row->status);
        self::assertSame('2026-03-11 09:00:00', $row->startsAt?->format('Y-m-d H:i:s'));
        self::assertSame('2026-11-11 17:00:00', $row->endsAt?->format('Y-m-d H:i:s'));
        self::assertSame('2026-02-11 08:00:00', $row->sourceUpdatedAt?->format('Y-m-d H:i:s'));
        self::assertSame('keep me', $row->notes);
    }

    public function testReportsInvalidEmail(): void
    {
        $row = $this->normalizer->normalise($this->record([
            'email' => 'john@example.com@example.com',
        ]));

        self::assertSame('john@example.com@example.com', $row->email);
        self::assertSame(
            [['field' => 'email', 'message' => 'email must be a valid email address.']],
            $row->errors,
        );
    }

    public function testBlankLastNameBecomesNull(): void
    {
        $row = $this->normalizer->normalise($this->record(['last_name' => '   ']));

        self::assertSame([], $row->errors);
        self::assertNull($row->failureReason);
        self::assertNull($row->lastName);
    }

    public function testConvertsTimezonesToUtc(): void
    {
        $row = $this->normalizer->normalise($this->record([
            'starts_at' => '2026-03-11T09:00:00+07:00',
            'ends_at' => '2026-11-11T17:00:00+07:00',
            'source_updated_at' => '2026-02-11T08:00:00.123Z',
        ]));

        self::assertSame([], $row->errors);
        self::assertSame('2026-03-11 02:00:00', $row->startsAt?->format('Y-m-d H:i:s'));
        self::assertSame('2026-11-11 10:00:00', $row->endsAt?->format('Y-m-d H:i:s'));
        self::assertSame('2026-02-11 08:00:00', $row->sourceUpdatedAt?->format('Y-m-d H:i:s'));
    }

    public function testRejectsInvalidRoleAndStatus(): void
    {
        $row = $this->normalizer->normalise($this->record([
            'role' => 'admin',
            'status' => 'pending',
        ]));

        self::assertSame(
            [
                ['field' => 'role', 'message' => 'role must be one of: student, assistant, teacher.'],
                ['field' => 'status', 'message' => 'status must be one of: active, suspended.'],
            ],
            $row->errors,
        );
    }

    public function testRejectsInvalidTimestamps(): void
    {
        $row = $this->normalizer->normalise($this->record([
            'starts_at' => 'not-a-date',
            'ends_at' => '',
        ]));

        self::assertSame(
            [
                ['field' => 'starts_at', 'message' => 'starts_at must be a valid ISO 8601 timestamp.'],
                ['field' => 'ends_at', 'message' => 'ends_at is required.'],
            ],
            $row->errors,
        );
    }

    public function testRejectsEndBeforeStart(): void
    {
        $row = $this->normalizer->normalise($this->record([
            'starts_at' => '2026-03-12T09:00:00',
            'ends_at' => '2026-03-10T09:00:00',
        ]));

        self::assertSame(
            [['field' => 'ends_at', 'message' => 'ends_at must not be before starts_at.']],
            $row->errors,
        );
    }

    public function testAccumulatesErrorsForOneRow(): void
    {
        $row = $this->normalizer->normalise($this->record([
            'email' => 'nope',
            'first_name' => ' ',
            'course_code' => str_repeat('a', 33),
            'role' => '',
            'status' => '',
            'starts_at' => '',
        ]));

        self::assertCount(6, $row->errors);
        self::assertSame('email', $row->errors[0]['field']);
        self::assertSame('first_name', $row->errors[1]['field']);
        self::assertSame('course_code', $row->errors[2]['field']);
        self::assertSame('role', $row->errors[3]['field']);
        self::assertSame('starts_at', $row->errors[4]['field']);
        self::assertSame('status', $row->errors[5]['field']);
    }

    public function testWrongColumnCountProducesRowError(): void
    {
        $record = new CsvRecord(9, null, 3, 10);

        $row = $this->normalizer->normalise($record);

        self::assertSame(
            [['field' => 'row', 'message' => 'Expected 10 columns, got 3.']],
            $row->errors,
        );
        self::assertNull($row->email);
    }

    /**
     * @param array<string, string> $overrides
     */
    private function record(array $overrides = []): CsvRecord
    {
        $values = array_merge([
            'email' => 'user1@example.com',
            'first_name' => 'Linh',
            'last_name' => 'Nakamura',
            'course_code' => 'PHY210',
            'role' => 'student',
            'starts_at' => '2026-03-11T09:00:00',
            'ends_at' => '2026-11-11T17:00:00',
            'status' => 'active',
            'source_updated_at' => '2026-02-11T08:00:00',
            'notes' => '',
        ], $overrides);

        return new CsvRecord(2, $values, 10, 10);
    }
}
