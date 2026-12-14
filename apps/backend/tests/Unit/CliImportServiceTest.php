<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Application\Import\Csv\EnrolmentCsvReader;
use App\Application\Import\Csv\EnrolmentRowNormalizer;
use App\Application\Import\Csv\UtcTimestampParser;
use App\Application\Import\Cli\CliImportService;
use App\Application\Import\ImportSource;
use App\Domain\Enrolment\Enrolment;
use App\Domain\Enrolment\EnrolmentRole;
use App\Domain\Enrolment\EnrolmentStatus;
use App\Tests\Support\ImmediateTransactionManager;
use App\Tests\Support\InMemoryEnrolmentBatchWriter;
use App\Tests\Support\InMemoryEnrolmentRepository;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;

final class CliImportServiceTest extends TestCase
{
    private InMemoryEnrolmentRepository $repository;
    private InMemoryEnrolmentBatchWriter $writer;
    private ImmediateTransactionManager $transactions;
    private CliImportService $service;

    protected function setUp(): void
    {
        $this->repository = new InMemoryEnrolmentRepository();
        $this->writer = new InMemoryEnrolmentBatchWriter();
        $this->transactions = new ImmediateTransactionManager();
        $this->service = new CliImportService(
            new EnrolmentCsvReader(),
            new EnrolmentRowNormalizer(new UtcTimestampParser()),
            $this->repository,
            $this->writer,
            $this->transactions,
        );
    }

    public function testValidRowsAreCreatedWithLineNumbersStartingAtOne(): void
    {
        $report = $this->rows($this->service->dryRun($this->source([
            $this->row(['email' => 'one@example.com']),
            $this->row(['email' => 'two@example.com', 'course_code' => 'CS102']),
        ])));

        self::assertSame([
            ['line' => 1, 'action' => 'create', 'reason' => 'ok'],
            ['line' => 2, 'action' => 'create', 'reason' => 'ok'],
        ], $report);
        self::assertSame([], $this->writer->written);
        self::assertSame(0, $this->transactions->calls);
    }

    public function testValidationFailuresAreSkippedWithTheirReason(): void
    {
        $report = $this->rows($this->service->dryRun($this->source([
            $this->row(['email' => 'bad@@example.com']),
            $this->row(['first_name' => '']),
            $this->row(['starts_at' => 'not-a-date']),
            $this->row([
                'starts_at' => '2026-03-02T09:00:00',
                'ends_at' => '2026-03-01T09:00:00',
            ]),
        ])));

        self::assertSame([
            ['line' => 1, 'action' => 'skip', 'reason' => 'invalid_email'],
            ['line' => 2, 'action' => 'skip', 'reason' => 'missing_field'],
            ['line' => 3, 'action' => 'skip', 'reason' => 'bad_date'],
            ['line' => 4, 'action' => 'skip', 'reason' => 'ends_before_start'],
        ], $report);
    }

    public function testLaterDuplicateKeepsTheFirstOccurrence(): void
    {
        $report = $this->rows($this->service->dryRun($this->source([
            $this->row(['email' => 'same@example.com']),
            $this->row(['email' => 'same@example.com']),
        ])));

        self::assertSame([
            ['line' => 1, 'action' => 'create', 'reason' => 'ok'],
            ['line' => 2, 'action' => 'skip', 'reason' => 'duplicate_in_file'],
        ], $report);
    }

    public function testLaterDuplicateWithOlderSourceIsStale(): void
    {
        $report = $this->rows($this->service->dryRun($this->source([
            $this->row([
                'email' => 'same@example.com',
                'source_updated_at' => '2026-02-02T08:00:00',
            ]),
            $this->row([
                'email' => 'same@example.com',
                'source_updated_at' => '2026-02-01T08:00:00',
            ]),
        ])));

        self::assertSame([
            ['line' => 1, 'action' => 'create', 'reason' => 'ok'],
            ['line' => 2, 'action' => 'skip', 'reason' => 'stale_source'],
        ], $report);
    }

    public function testRowsSharingEmailAndCourseWithDifferentRolesAllConflict(): void
    {
        $report = $this->rows($this->service->dryRun($this->source([
            $this->row(['email' => 'same@example.com', 'role' => 'student']),
            $this->row(['email' => 'same@example.com', 'role' => 'teacher']),
        ])));

        self::assertSame([
            ['line' => 1, 'action' => 'conflict', 'reason' => 'role_conflict_in_file'],
            ['line' => 2, 'action' => 'conflict', 'reason' => 'role_conflict_in_file'],
        ], $report);
    }

    public function testEveryRowOfAConflictingGroupConflicts(): void
    {
        $report = $this->rows($this->service->dryRun($this->source([
            $this->row(['email' => 'same@example.com', 'role' => 'student']),
            $this->row(['email' => 'same@example.com', 'role' => 'student']),
            $this->row(['email' => 'same@example.com', 'role' => 'teacher']),
        ])));

        self::assertSame([
            ['line' => 1, 'action' => 'conflict', 'reason' => 'role_conflict_in_file'],
            ['line' => 2, 'action' => 'conflict', 'reason' => 'role_conflict_in_file'],
            ['line' => 3, 'action' => 'conflict', 'reason' => 'role_conflict_in_file'],
        ], $report);
    }

    public function testValidationFailuresDoNotTakePartInFileChecks(): void
    {
        $report = $this->rows($this->service->dryRun($this->source([
            $this->row(['email' => 'same@example.com', 'role' => 'student']),
            $this->row(['email' => 'same@example.com', 'role' => 'teacher', 'first_name' => '']),
        ])));

        self::assertSame([
            ['line' => 1, 'action' => 'create', 'reason' => 'ok'],
            ['line' => 2, 'action' => 'skip', 'reason' => 'missing_field'],
        ], $report);
    }

    public function testDryRunReportsStoredRowsWithoutWriting(): void
    {
        $this->repository->insert($this->stored([
            'email' => 'stored@example.com',
            'sourceUpdatedAt' => new DateTimeImmutable('2026-02-01 08:00:00', new DateTimeZone('UTC')),
        ]));

        $report = $this->rows($this->service->dryRun($this->source([
            $this->row([
                'email' => 'stored@example.com',
                'source_updated_at' => '2026-02-02T08:00:00',
            ]),
        ])));

        self::assertSame([
            ['line' => 1, 'action' => 'update', 'reason' => 'ok'],
        ], $report);
        self::assertSame([], $this->writer->written);
    }

    public function testImportWritesCreatedAndUpdatedRowsOnly(): void
    {
        $this->repository->insert($this->stored([
            'email' => 'stored@example.com',
            'sourceUpdatedAt' => new DateTimeImmutable('2026-02-01 08:00:00', new DateTimeZone('UTC')),
        ]));

        $report = $this->rows($this->service->import($this->source([
            $this->row(['email' => 'new@example.com']),
            $this->row([
                'email' => 'stored@example.com',
                'first_name' => 'Changed',
                'source_updated_at' => '2026-02-02T08:00:00',
            ]),
            $this->row(['email' => 'bad@@example.com']),
        ])));

        self::assertSame([
            ['line' => 1, 'action' => 'create', 'reason' => 'ok'],
            ['line' => 2, 'action' => 'update', 'reason' => 'ok'],
            ['line' => 3, 'action' => 'skip', 'reason' => 'invalid_email'],
        ], $report);
        self::assertCount(2, $this->writer->written);
        self::assertSame('new@example.com', $this->writer->written[0]->email);
        self::assertSame('Changed', $this->writer->written[1]->firstName);
        self::assertSame(1, $this->transactions->calls);
    }

    public function testUnchangedAndStaleRowsAreNotWritten(): void
    {
        $this->repository->insert($this->stored([
            'email' => 'same@example.com',
            'sourceUpdatedAt' => new DateTimeImmutable('2026-02-01 08:00:00', new DateTimeZone('UTC')),
        ]));
        $this->repository->insert($this->stored([
            'email' => 'newer@example.com',
            'sourceUpdatedAt' => new DateTimeImmutable('2026-03-01 08:00:00', new DateTimeZone('UTC')),
        ]));

        $report = $this->rows($this->service->import($this->source([
            $this->row([
                'email' => 'same@example.com',
                'source_updated_at' => '2026-02-01T08:00:00',
            ]),
            $this->row([
                'email' => 'newer@example.com',
                'source_updated_at' => '2026-02-01T08:00:00',
            ]),
        ])));

        self::assertSame([
            ['line' => 1, 'action' => 'unchanged', 'reason' => 'ok'],
            ['line' => 2, 'action' => 'skip', 'reason' => 'stale_source'],
        ], $report);
        self::assertSame([], $this->writer->written);
    }

    public function testRowsWithTheSameTimestampAndDifferentContentConflict(): void
    {
        $this->repository->insert($this->stored([
            'email' => 'same@example.com',
            'firstName' => 'Doe',
            'sourceUpdatedAt' => new DateTimeImmutable('2026-02-01 08:00:00', new DateTimeZone('UTC')),
        ]));

        $report = $this->rows($this->service->dryRun($this->source([
            $this->row([
                'email' => 'same@example.com',
                'first_name' => 'Changed',
                'source_updated_at' => '2026-02-01T08:00:00',
            ]),
        ])));

        self::assertSame([
            ['line' => 1, 'action' => 'conflict', 'reason' => 'duplicate_in_file'],
        ], $report);
    }

    /**
     * @param iterable<\App\Application\Import\Cli\CliImportRow> $rows
     * @return list<array{line: int, action: string, reason: string}>
     */
    private function rows(iterable $rows): array
    {
        $result = [];

        foreach ($rows as $row) {
            $result[] = [
                'line' => $row->line,
                'action' => $row->action->value,
                'reason' => $row->reason->value,
            ];
        }

        return $result;
    }

    /**
     * @param list<string> $rows
     */
    private function source(array $rows): ImportSource
    {
        $csv = "email,first_name,last_name,course_code,role,starts_at,ends_at,status,source_updated_at,notes\n"
            . implode("\n", $rows)
            . "\n";

        $stream = fopen('php://temp', 'w+b');
        fwrite($stream, $csv);
        rewind($stream);

        return new ImportSource('enrolments.csv', $stream);
    }

    /**
     * @param array<string, string> $overrides
     */
    private function row(array $overrides = []): string
    {
        $values = array_merge([
            'email' => 'user@example.com',
            'first_name' => 'Doe',
            'last_name' => 'Person',
            'course_code' => 'CS101',
            'role' => 'student',
            'starts_at' => '2026-03-01T09:00:00',
            'ends_at' => '2026-11-01T17:00:00',
            'status' => 'active',
            'source_updated_at' => '2026-02-01T08:00:00',
            'notes' => '',
        ], $overrides);

        return implode(',', array_map(
            static fn (string $value): string => str_contains($value, ',')
                ? '"' . str_replace('"', '""', $value) . '"'
                : $value,
            array_values($values),
        ));
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private function stored(array $overrides = []): Enrolment
    {
        $utc = new DateTimeZone('UTC');

        return new Enrolment(
            id: null,
            email: $overrides['email'] ?? 'stored@example.com',
            firstName: $overrides['firstName'] ?? 'Doe',
            lastName: 'Person',
            courseCode: 'CS101',
            role: EnrolmentRole::Student,
            startsAt: new DateTimeImmutable('2026-03-01 09:00:00', $utc),
            endsAt: new DateTimeImmutable('2026-11-01 17:00:00', $utc),
            status: EnrolmentStatus::Active,
            sourceUpdatedAt: $overrides['sourceUpdatedAt']
                ?? new DateTimeImmutable('2026-02-01 08:00:00', $utc),
            notes: null,
        );
    }
}
