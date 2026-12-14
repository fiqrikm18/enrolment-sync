<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Application\Import\Csv\EnrolmentCsvReader;
use App\Application\Import\Csv\EnrolmentRowNormalizer;
use App\Application\Import\Csv\UtcTimestampParser;
use App\Application\Import\Cli\CliImportService;
use App\Application\Import\ImportSource;
use App\Infrastructure\Database\PdoTransactionManager;
use App\Infrastructure\Database\Repository\PdoEnrolmentBatchWriter;
use App\Infrastructure\Database\Repository\PdoEnrolmentRepository;
use App\Tests\Support\PostgresTestCase;

final class CliImportServiceTest extends PostgresTestCase
{
    private CliImportService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = new CliImportService(
            new EnrolmentCsvReader(),
            new EnrolmentRowNormalizer(new UtcTimestampParser()),
            new PdoEnrolmentRepository($this->pdo),
            new PdoEnrolmentBatchWriter($this->pdo),
            new PdoTransactionManager($this->pdo),
        );
    }

    public function testDryRunDoesNotTouchTheDatabase(): void
    {
        $report = $this->rows($this->service->dryRun($this->source([
            $this->row(['email' => 'one@example.com']),
            $this->row(['email' => 'bad@@example.com']),
        ])));

        self::assertSame('create', $report[0]['action']);
        self::assertSame('skip', $report[1]['action']);
        self::assertSame(0, $this->enrolmentCount());
        self::assertSame(0, $this->importBatchCount());
    }

    public function testImportWritesValidRowsOnly(): void
    {
        $report = $this->rows($this->service->import($this->source([
            $this->row(['email' => 'one@example.com']),
            $this->row(['email' => 'two@example.com', 'course_code' => 'CS102']),
            $this->row(['email' => 'bad@@example.com']),
        ])));

        self::assertSame('create', $report[0]['action']);
        self::assertSame('skip', $report[2]['action']);
        self::assertSame(2, $this->enrolmentCount());

        $statement = $this->pdo->query(
            'SELECT email, first_name, source_updated_at FROM enrolments ORDER BY email',
        );
        $rows = $statement->fetchAll(\PDO::FETCH_ASSOC);

        self::assertSame('one@example.com', $rows[0]['email']);
        self::assertSame('2026-02-01 08:00:00', $rows[0]['source_updated_at']);
        self::assertSame('two@example.com', $rows[1]['email']);
    }

    public function testImportingTheSameFileTwiceChangesNothingTheSecondTime(): void
    {
        $csv = [
            $this->row(['email' => 'one@example.com']),
            $this->row(['email' => 'two@example.com', 'course_code' => 'CS102']),
        ];

        $this->rows($this->service->import($this->source($csv)));
        $before = $this->snapshot();

        $report = $this->rows($this->service->import($this->source($csv)));

        self::assertSame('unchanged', $report[0]['action']);
        self::assertSame('unchanged', $report[1]['action']);
        self::assertSame($before, $this->snapshot());
    }

    public function testNewerRowsUpdateAndOlderRowsAreSkipped(): void
    {
        $this->rows($this->service->import($this->source([
            $this->row([
                'email' => 'one@example.com',
                'source_updated_at' => '2026-02-01T08:00:00',
            ]),
            $this->row([
                'email' => 'two@example.com',
                'source_updated_at' => '2026-03-01T08:00:00',
            ]),
        ])));

        $report = $this->rows($this->service->import($this->source([
            $this->row([
                'email' => 'one@example.com',
                'first_name' => 'Newer',
                'source_updated_at' => '2026-03-01T08:00:00',
            ]),
            $this->row([
                'email' => 'two@example.com',
                'source_updated_at' => '2026-01-01T08:00:00',
            ]),
        ])));

        self::assertSame('update', $report[0]['action']);
        self::assertSame('ok', $report[0]['reason']);
        self::assertSame('skip', $report[1]['action']);
        self::assertSame('stale_source', $report[1]['reason']);

        $stored = $this->pdo->query(
            "SELECT first_name FROM enrolments WHERE email = 'one@example.com'",
        )->fetchColumn();

        self::assertSame('Newer', $stored);
    }

    public function testRoleConflictsAreNeverWritten(): void
    {
        $report = $this->rows($this->service->import($this->source([
            $this->row(['email' => 'one@example.com', 'role' => 'student']),
            $this->row(['email' => 'one@example.com', 'role' => 'teacher']),
        ])));

        self::assertSame('conflict', $report[0]['action']);
        self::assertSame('role_conflict_in_file', $report[0]['reason']);
        self::assertSame('conflict', $report[1]['action']);
        self::assertSame(0, $this->enrolmentCount());
    }

    public function testFractionalSecondsDoNotMakeTheSameRowLookNewer(): void
    {
        $this->rows($this->service->import($this->source([
            $this->row([
                'email' => 'one@example.com',
                'source_updated_at' => '2026-02-01T08:00:00.123Z',
            ]),
        ])));

        $report = $this->rows($this->service->import($this->source([
            $this->row([
                'email' => 'one@example.com',
                'source_updated_at' => '2026-02-01T08:00:00.123Z',
            ]),
        ])));

        self::assertSame('unchanged', $report[0]['action']);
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

    private function enrolmentCount(): int
    {
        return (int) $this->pdo->query('SELECT count(*) FROM enrolments')->fetchColumn();
    }

    private function importBatchCount(): int
    {
        return (int) $this->pdo->query('SELECT count(*) FROM import_batches')->fetchColumn();
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(): array
    {
        return $this->pdo->query(
            'SELECT id, email, first_name, last_name, course_code, role, starts_at,
                    ends_at, status, source_updated_at, notes, updated_at
             FROM enrolments ORDER BY id',
        )->fetchAll(\PDO::FETCH_ASSOC);
    }
}
