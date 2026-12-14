<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Application\Import\Csv\EnrolmentCsvReader;
use App\Application\Import\Csv\EnrolmentRowNormalizer;
use App\Application\Import\Csv\UtcTimestampParser;
use App\Application\Import\Cli\CliImportReason;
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

/**
 * Pins the contract the CLI promises: a fixed set of actions and a fixed set of reasons.
 */
final class CliImportContractTest extends TestCase
{
    private const ALLOWED_ACTIONS = [
        'create',
        'update',
        'unchanged',
        'skip',
        'conflict',
    ];

    private const ALLOWED_REASONS = [
        'ok',
        'invalid_email',
        'missing_field',
        'bad_date',
        'ends_before_start',
        'role_conflict_in_file',
        'stale_source',
        'duplicate_in_file',
    ];

    public function testTheReasonVocabularyIsFixed(): void
    {
        self::assertSame(self::ALLOWED_REASONS, CliImportReason::values());
    }

    public function testEveryOutcomeUsesAnAllowedActionAndReason(): void
    {
        $repository = new InMemoryEnrolmentRepository();
        $storedTimestamp = new DateTimeImmutable('2026-02-01 08:00:00', new DateTimeZone('UTC'));

        foreach (['stored@example.com', 'newer@example.com', 'older@example.com'] as $email) {
            $repository->insert($this->stored($email, $storedTimestamp));
        }

        $service = new CliImportService(
            new EnrolmentCsvReader(),
            new EnrolmentRowNormalizer(new UtcTimestampParser()),
            $repository,
            new InMemoryEnrolmentBatchWriter(),
            new ImmediateTransactionManager(),
        );

        $outcomes = [];

        foreach ($service->dryRun($this->source([
            $this->row(['email' => 'new@example.com']),
            $this->row(['email' => 'stored@example.com']),
            $this->row(['email' => 'newer@example.com', 'source_updated_at' => '2026-04-01T08:00:00']),
            $this->row(['email' => 'older@example.com', 'source_updated_at' => '2026-01-01T08:00:00']),
            $this->row(['email' => 'bad@@example.com']),
            $this->row(['email' => 'missing@example.com', 'first_name' => '']),
            $this->row(['email' => 'date@example.com', 'starts_at' => 'not-a-date']),
            $this->row([
                'email' => 'range@example.com',
                'starts_at' => '2026-03-02T09:00:00',
                'ends_at' => '2026-03-01T09:00:00',
            ]),
            $this->row(['email' => 'role@example.com', 'role' => 'student']),
            $this->row(['email' => 'role@example.com', 'role' => 'teacher']),
        ])) as $row) {
            $outcomes[] = $row;
        }

        self::assertNotSame([], $outcomes);

        foreach ($outcomes as $outcome) {
            self::assertContains($outcome->action->value, self::ALLOWED_ACTIONS);
            self::assertContains($outcome->reason->value, self::ALLOWED_REASONS);
        }

        self::assertSame([
            ['create', 'ok'],
            ['unchanged', 'ok'],
            ['update', 'ok'],
            ['skip', 'stale_source'],
            ['skip', 'invalid_email'],
            ['skip', 'missing_field'],
            ['skip', 'bad_date'],
            ['skip', 'ends_before_start'],
            ['conflict', 'role_conflict_in_file'],
            ['conflict', 'role_conflict_in_file'],
        ], array_map(
            static fn ($outcome): array => [$outcome->action->value, $outcome->reason->value],
            $outcomes,
        ));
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

    private function stored(string $email, DateTimeImmutable $sourceUpdatedAt): Enrolment
    {
        $utc = new DateTimeZone('UTC');

        return new Enrolment(
            id: null,
            email: $email,
            firstName: 'Doe',
            lastName: 'Person',
            courseCode: 'CS101',
            role: EnrolmentRole::Student,
            startsAt: new DateTimeImmutable('2026-03-01 09:00:00', $utc),
            endsAt: new DateTimeImmutable('2026-11-01 17:00:00', $utc),
            status: EnrolmentStatus::Active,
            sourceUpdatedAt: $sourceUpdatedAt,
            notes: null,
        );
    }
}
