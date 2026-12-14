<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Application\Import\Csv\EnrolmentCsvReader;
use App\Application\Import\Csv\EnrolmentRowNormalizer;
use App\Application\Import\Csv\UtcTimestampParser;
use App\Application\Import\EnrolmentImportService;
use App\Application\Import\Exception\ImportConflictException;
use App\Application\Import\Exception\InvalidImportException;
use App\Application\Import\ImportAction;
use App\Application\Import\ImportBatch;
use App\Application\Import\ImportReason;
use App\Application\Import\ImportRow;
use App\Application\Import\ImportRowFilter;
use App\Application\Import\ImportSource;
use App\Domain\Enrolment\Enrolment;
use App\Infrastructure\Database\Repository\PdoEnrolmentRepository;
use App\Infrastructure\Database\Repository\PdoImportPlanRepository;
use App\Tests\Support\EnrolmentFactory;
use App\Tests\Support\PostgresTestCase;
use DateTimeImmutable;
use DateTimeZone;

final class EnrolmentImportServiceTest extends PostgresTestCase
{
    private PdoEnrolmentRepository $enrolments;
    private EnrolmentImportService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enrolments = new PdoEnrolmentRepository($this->pdo);
        $this->service = new EnrolmentImportService(
            new PdoImportPlanRepository($this->pdo),
            new EnrolmentCsvReader(),
            new EnrolmentRowNormalizer(new UtcTimestampParser()),
        );
    }

    public function testPreviewClassifiesEveryRowWithoutTouchingEnrolments(): void
    {
        $this->seedMatrix();

        $before = $this->snapshot();
        $batch = $this->preview($this->csv([
            // row 2: stored, incoming newer, fields differ
            $this->row([
                'email' => 'alice@example.com',
                'first_name' => 'Alice New',
                'source_updated_at' => '2026-02-02T08:00:00',
            ]),
            // row 3: stored, incoming newer, only source differs
            $this->row([
                'email' => 'bob@example.com',
                'first_name' => 'Bob',
                'starts_at' => '2026-03-02T09:00:00',
                'ends_at' => '2026-11-02T17:00:00',
                'source_updated_at' => '2026-02-03T08:00:00',
            ]),
            // row 4: identical to stored
            $this->row(['email' => 'carol@example.com', 'first_name' => 'Carol']),
            // row 5: stored is newer
            $this->row([
                'email' => 'dave@example.com',
                'first_name' => 'Dave Old',
                'source_updated_at' => '2026-02-01T08:00:00',
            ]),
            // row 6: same source timestamp, different payload
            $this->row(['email' => 'erin@example.com', 'first_name' => 'Erin Other']),
            // row 7: new
            $this->row(['email' => 'grace@example.com', 'first_name' => 'Grace']),
            // row 8: invalid
            $this->row(['email' => 'bad@@example.com']),
            // row 9/10: identical duplicate pair
            $this->row(['email' => 'hana@example.com', 'course_code' => 'MAT100', 'starts_at' => '2026-03-05T09:00:00']),
            $this->row(['email' => 'hana@example.com', 'course_code' => 'MAT100', 'starts_at' => '2026-03-05T09:00:00']),
            // row 11/12: conflicting duplicate pair
            $this->row(['email' => 'ivan@example.com', 'course_code' => 'MAT200', 'starts_at' => '2026-03-06T09:00:00', 'first_name' => 'Ivan']),
            $this->row(['email' => 'ivan@example.com', 'course_code' => 'MAT200', 'starts_at' => '2026-03-06T09:00:00', 'first_name' => 'Ivan Two']),
        ]));

        self::assertSame($before, $this->snapshot());
        self::assertSame(ImportAction::Update, $this->rowAt($batch, 2)->action);
        self::assertSame(ImportReason::SourceNewer, $this->rowAt($batch, 2)->reason);
        self::assertSame('Alice Old', $this->rowAt($batch, 2)->before['first_name']);
        self::assertSame('Alice New', $this->rowAt($batch, 2)->after['first_name']);
        self::assertContains('first_name', $this->rowAt($batch, 2)->changedFields);
        self::assertContains('source_updated_at', $this->rowAt($batch, 2)->changedFields);
        self::assertSame(ImportAction::Update, $this->rowAt($batch, 3)->action);
        self::assertSame(ImportReason::SourceNewerOnly, $this->rowAt($batch, 3)->reason);
        self::assertSame(['source_updated_at'], $this->rowAt($batch, 3)->changedFields);
        self::assertSame(ImportAction::Unchanged, $this->rowAt($batch, 4)->action);
        self::assertSame(ImportReason::SameData, $this->rowAt($batch, 4)->reason);
        self::assertSame(ImportAction::Skip, $this->rowAt($batch, 5)->action);
        self::assertSame(ImportReason::StaleSource, $this->rowAt($batch, 5)->reason);
        self::assertSame(ImportAction::Conflict, $this->rowAt($batch, 6)->action);
        self::assertSame(ImportReason::SameSourceTimestamp, $this->rowAt($batch, 6)->reason);
        self::assertSame(ImportAction::Create, $this->rowAt($batch, 7)->action);
        self::assertSame(ImportReason::New, $this->rowAt($batch, 7)->reason);
        self::assertSame(ImportReason::InvalidRow, $this->rowAt($batch, 8)->reason);
        self::assertSame(ImportReason::New, $this->rowAt($batch, 9)->reason);
        self::assertSame(ImportAction::Skip, $this->rowAt($batch, 10)->action);
        self::assertSame(ImportReason::DuplicateInFile, $this->rowAt($batch, 10)->reason);
        self::assertSame(ImportAction::Conflict, $this->rowAt($batch, 11)->action);
        self::assertSame(ImportReason::DuplicateKeyInFile, $this->rowAt($batch, 11)->reason);
        self::assertSame(ImportAction::Conflict, $this->rowAt($batch, 12)->action);

        $delete = $this->deleteRow($batch);
        self::assertNotNull($delete);
        self::assertSame('frank@example.com', $delete->email);
        self::assertSame(ImportReason::MissingFromFile, $delete->reason);

        $result = $this->service->apply($batch->id);

        self::assertSame(2, $result->created);
        self::assertSame(2, $result->updated);
        self::assertSame(1, $result->deleted);
        self::assertSame(7, count($this->enrolments->findAll(100, 0)));

        self::assertSame('Alice New', $this->enrolments->find($this->idOf('alice@example.com'))?->firstName);
        self::assertNull($this->idOf('frank@example.com'));
        self::assertNotNull($this->idOf('grace@example.com'));
        self::assertNotNull($this->idOf('hana@example.com'));
        self::assertNull($this->idOf('ivan@example.com'));

        $dave = $this->enrolments->find($this->idOf('dave@example.com'));
        self::assertSame('Dave Newer', $dave?->firstName);

        $erin = $this->enrolments->find($this->idOf('erin@example.com'));
        self::assertSame('Erin', $erin?->firstName);

        $this->expectException(ImportConflictException::class);
        $this->service->apply($batch->id);
    }

    public function testSampleCsvProducesExpectedPreview(): void
    {
        $path = dirname(__DIR__, 4) . '/sample/enrolments_sample.csv';
        $stream = fopen($path, 'rb');

        self::assertIsResource($stream);

        try {
            $batch = $this->service->preview(new ImportSource('enrolments_sample.csv', $stream));
        } finally {
            fclose($stream);
        }

        self::assertSame(36, $batch->createCount + $batch->skipCount);
        self::assertSame(35, $batch->createCount);
        self::assertSame(1, $batch->skipCount);
        self::assertSame(0, $batch->deleteCount);

        $rows = $this->allRows($batch);

        self::assertSame(ImportAction::Skip, $rows[4]->action);
        self::assertSame(ImportReason::InvalidRow, $rows[4]->reason);
        self::assertSame('john@example.com@example.com', $rows[4]->email);

        self::assertSame(ImportAction::Create, $rows[9]->action);
        self::assertNull($rows[9]->after['last_name'] ?? null);

        self::assertSame('user15@example.com', $rows[14]->email);
        self::assertSame('2026-03-14T09:00:00Z', $rows[14]->after['starts_at']);
        self::assertSame('2026-03-11T09:00:00Z', $rows[15]->after['starts_at']);
    }

    public function testSameFileImportedTwiceWritesNothingTheSecondTime(): void
    {
        $csv = $this->csv([
            $this->row(['email' => 'one@example.com']),
            $this->row(['email' => 'two@example.com', 'course_code' => 'CS102', 'starts_at' => '2026-03-08T09:00:00']),
        ]);

        $first = $this->preview($csv);
        $firstResult = $this->service->apply($first->id);

        self::assertSame(2, $firstResult->created);
        $snapshot = $this->snapshot();

        $second = $this->preview($csv);

        self::assertSame(0, $second->createCount);
        self::assertSame(0, $second->updateCount);
        self::assertSame(0, $second->deleteCount);
        self::assertSame(2, $second->unchangedCount);

        $secondResult = $this->service->apply($second->id);

        self::assertSame(0, $secondResult->created);
        self::assertSame(0, $secondResult->updated);
        self::assertSame(0, $secondResult->deleted);
        self::assertSame($snapshot, $this->snapshot());
    }

    public function testApplyRechecksStaleSource(): void
    {
        $this->seed(EnrolmentFactory::make([
            'email' => 'stale@example.com',
            'firstName' => 'Stored',
            'courseCode' => 'CS101',
            'lastName' => 'Person',
            'startsAt' => $this->utc('2026-03-01 09:00:00'),
            'endsAt' => $this->utc('2026-11-01 17:00:00'),
            'sourceUpdatedAt' => $this->utc('2026-02-01 08:00:00'),
        ]));

        $batch = $this->preview($this->csv([
            $this->row([
                'email' => 'stale@example.com',
                'first_name' => 'Incoming',
                'source_updated_at' => '2026-02-02T08:00:00',
            ]),
        ]));

        self::assertSame(ImportAction::Update, $this->rowAt($batch, 2)->action);

        $stored = $this->enrolments->find($this->idOf('stale@example.com'));
        self::assertNotNull($stored);

        $this->enrolments->update($stored->withDetails(
            email: $stored->email,
            firstName: 'Even Newer',
            lastName: $stored->lastName,
            courseCode: $stored->courseCode,
            role: $stored->role,
            startsAt: $stored->startsAt,
            endsAt: $stored->endsAt,
            status: $stored->status,
            sourceUpdatedAt: $this->utc('2026-03-01 08:00:00'),
            notes: $stored->notes,
        ));

        $result = $this->service->apply($batch->id);

        self::assertSame(0, $result->updated);
        self::assertSame('Even Newer', $this->enrolments->find($stored->id)?->firstName);
    }

    public function testApplyRecomputesDeletesFromFileKeys(): void
    {
        $this->seed(EnrolmentFactory::make([
            'email' => 'returning@example.com',
        ]));

        $batch = $this->preview($this->csv([
            $this->row(['email' => 'someone-else@example.com']),
        ]));

        self::assertNotNull($this->deleteRow($batch));

        // The stored row changes after the preview; the file is still truth at apply time.
        $stored = $this->enrolments->find($this->idOf('returning@example.com'));
        self::assertNotNull($stored);
        $this->enrolments->update($stored->withDetails(
            email: $stored->email,
            firstName: 'Changed After Preview',
            lastName: $stored->lastName,
            courseCode: $stored->courseCode,
            role: $stored->role,
            startsAt: $stored->startsAt,
            endsAt: $stored->endsAt,
            status: $stored->status,
            sourceUpdatedAt: $this->utc('2026-05-01 08:00:00'),
            notes: $stored->notes,
        ));

        $result = $this->service->apply($batch->id);

        self::assertSame(1, $result->deleted);
        self::assertNull($this->idOf('returning@example.com'));
    }

    public function testHeaderOnlyFileIsRejectedWithoutCreatingBatch(): void
    {
        $this->expectException(InvalidImportException::class);

        try {
            $this->preview($this->csv([]));
        } finally {
            $count = (int) $this->pdo->query('SELECT count(*) FROM import_batches')->fetchColumn();
            self::assertSame(0, $count);
        }
    }

    public function testAllInvalidFileSkipsDeletes(): void
    {
        $this->seed(EnrolmentFactory::make());

        $batch = $this->preview($this->csv([
            $this->row(['email' => 'bad@@example.com']),
        ]));

        self::assertTrue($batch->deletionsSkipped);
        self::assertSame(0, $batch->deleteCount);
        self::assertSame(0, $this->service->apply($batch->id)->deleted);
        self::assertCount(1, $this->enrolments->findAll(10, 0));
    }

    public function testFindRowsPaginatesAndFilters(): void
    {
        $batch = $this->preview($this->csv([
            $this->row(['email' => 'a@example.com']),
            $this->row(['email' => 'b@example.com', 'course_code' => 'CS102', 'starts_at' => '2026-03-08T09:00:00']),
            $this->row(['email' => 'c@example.com', 'course_code' => 'CS103', 'starts_at' => '2026-03-09T09:00:00']),
        ]));

        $page = $this->service->findRows($batch->id, new ImportRowFilter(), 2, 1);

        self::assertSame(3, $page->total);
        self::assertCount(2, $page->rows);
        self::assertSame(3, $page->rows[0]->rowNumber);

        $filtered = $this->service->findRows(
            $batch->id,
            new ImportRowFilter(action: ImportAction::Create),
            50,
            0,
        );

        self::assertSame(3, $filtered->total);

        $unknown = $this->service->findRows(
            $batch->id,
            new ImportRowFilter(reason: 'not_a_reason'),
            50,
            0,
        );

        self::assertSame(0, $unknown->total);
    }

    private function seedMatrix(): void
    {
        $this->seed(EnrolmentFactory::make([
            'email' => 'alice@example.com',
            'firstName' => 'Alice Old',
            'courseCode' => 'CS101',
            'lastName' => 'Person',
            'startsAt' => $this->utc('2026-03-01 09:00:00'),
            'endsAt' => $this->utc('2026-11-01 17:00:00'),
            'sourceUpdatedAt' => $this->utc('2026-02-01 08:00:00'),
        ]));
        $this->seed(EnrolmentFactory::make([
            'email' => 'bob@example.com',
            'firstName' => 'Bob',
            'courseCode' => 'CS101',
            'lastName' => 'Person',
            'startsAt' => $this->utc('2026-03-02 09:00:00'),
            'endsAt' => $this->utc('2026-11-02 17:00:00'),
            'sourceUpdatedAt' => $this->utc('2026-02-01 08:00:00'),
        ]));
        $this->seed(EnrolmentFactory::make([
            'email' => 'carol@example.com',
            'firstName' => 'Carol',
            'courseCode' => 'CS101',
            'lastName' => 'Person',
            'startsAt' => $this->utc('2026-03-01 09:00:00'),
            'endsAt' => $this->utc('2026-11-01 17:00:00'),
            'sourceUpdatedAt' => $this->utc('2026-02-01 08:00:00'),
        ]));
        $this->seed(EnrolmentFactory::make([
            'email' => 'dave@example.com',
            'firstName' => 'Dave Newer',
            'courseCode' => 'CS101',
            'lastName' => 'Person',
            'startsAt' => $this->utc('2026-03-01 09:00:00'),
            'endsAt' => $this->utc('2026-11-01 17:00:00'),
            'sourceUpdatedAt' => $this->utc('2026-03-01 08:00:00'),
        ]));
        $this->seed(EnrolmentFactory::make([
            'email' => 'erin@example.com',
            'firstName' => 'Erin',
            'courseCode' => 'CS101',
            'lastName' => 'Person',
            'startsAt' => $this->utc('2026-03-01 09:00:00'),
            'endsAt' => $this->utc('2026-11-01 17:00:00'),
            'sourceUpdatedAt' => $this->utc('2026-02-01 08:00:00'),
        ]));
        $this->seed(EnrolmentFactory::make([
            'email' => 'frank@example.com',
            'firstName' => 'Frank',
            'courseCode' => 'CS101',
            'lastName' => 'Person',
            'startsAt' => $this->utc('2026-03-01 09:00:00'),
            'endsAt' => $this->utc('2026-11-01 17:00:00'),
            'sourceUpdatedAt' => $this->utc('2026-02-01 08:00:00'),
        ]));
    }

    private function seed(Enrolment $enrolment): Enrolment
    {
        return $this->enrolments->insert($enrolment);
    }

    /**
     * @param list<string> $rows
     */
    private function csv(array $rows): string
    {
        return "email,first_name,last_name,course_code,role,starts_at,ends_at,status,source_updated_at,notes\n"
            . implode("\n", $rows)
            . ($rows === [] ? '' : "\n");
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

    private function preview(string $csv): ImportBatch
    {
        $stream = fopen('php://temp', 'w+b');
        fwrite($stream, $csv);
        rewind($stream);

        return $this->service->preview(new ImportSource('enrolments.csv', $stream));
    }

    private function rowAt(ImportBatch $batch, int $rowNumber): ImportRow
    {
        foreach ($this->allRows($batch) as $row) {
            if ($row->rowNumber === $rowNumber) {
                return $row;
            }
        }

        self::fail(sprintf('Row %d was not found.', $rowNumber));
    }

    private function deleteRow(ImportBatch $batch): ?ImportRow
    {
        foreach ($this->allRows($batch) as $row) {
            if ($row->action === ImportAction::Delete) {
                return $row;
            }
        }

        return null;
    }

    /**
     * @return list<ImportRow>
     */
    private function allRows(ImportBatch $batch): array
    {
        return $this->service->findRows($batch->id, new ImportRowFilter(), 200, 0)->rows;
    }

    /**
     * @return array<string, string>
     */
    private function snapshot(): array
    {
        $statement = $this->pdo->query(
            'SELECT id, email, first_name, last_name, course_code, role, starts_at,
                    ends_at, status, source_updated_at, notes, updated_at
             FROM enrolments ORDER BY id',
        );

        return $statement->fetchAll(\PDO::FETCH_ASSOC);
    }

    private function idOf(string $email): ?int
    {
        $statement = $this->pdo->prepare('SELECT id FROM enrolments WHERE email = :email');
        $statement->execute(['email' => $email]);
        $id = $statement->fetchColumn();

        return $id === false ? null : (int) $id;
    }

    private function utc(string $value): DateTimeImmutable
    {
        return new DateTimeImmutable($value, new DateTimeZone('UTC'));
    }
}
