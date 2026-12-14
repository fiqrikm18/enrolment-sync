<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Application\Import\Csv\EnrolmentCsvReader;
use App\Application\Import\Csv\EnrolmentRowNormalizer;
use App\Application\Import\Csv\UtcTimestampParser;
use App\Application\Import\EnrolmentImportService;
use App\Application\Import\Exception\ImportNotFoundException;
use App\Application\Import\Exception\InvalidImportException;
use App\Application\Import\ImportResult;
use App\Application\Import\ImportRowFilter;
use App\Application\Import\ImportSource;
use App\Application\Import\ImportStatus;
use App\Tests\Support\InMemoryImportPlanRepository;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class EnrolmentImportServiceTest extends TestCase
{
    private InMemoryImportPlanRepository $repository;
    private EnrolmentImportService $service;

    protected function setUp(): void
    {
        $this->repository = new InMemoryImportPlanRepository();
        $this->service = new EnrolmentImportService(
            $this->repository,
            new EnrolmentCsvReader(),
            new EnrolmentRowNormalizer(new UtcTimestampParser()),
        );
    }

    public function testPreviewNormalisesAndStagesRows(): void
    {
        $batch = $this->service->preview($this->source(
            $this->csv([
                'USER1@Example.com,Linh,Nakamura,PHY210,student,2026-03-11T09:00:00,2026-11-11T17:00:00,active,2026-02-11T08:00:00,',
                'john@example.com@example.com,Mei,Doe,MATH200,assistant,2026-03-27T09:00:00,2026-11-27T17:00:00,active,2026-02-27T08:00:00,',
            ]),
        ));

        self::assertSame(ImportStatus::Previewed, $batch->status);
        self::assertSame(1, $batch->createCount);
        self::assertSame(1, $batch->skipCount);
        self::assertSame(1, $this->repository->createBatchCalls);
        self::assertCount(2, $this->repository->stagedRows);
        self::assertSame('user1@example.com', $this->repository->stagedRows[0]->email);
        self::assertSame('email', $this->repository->stagedRows[1]->errors[0]['field']);
    }

    public function testPreviewRejectsBadHeaderWithoutCreatingBatch(): void
    {
        try {
            $this->service->preview($this->source("email,first_name\n"));
            self::fail('Expected invalid import exception.');
        } catch (InvalidImportException $exception) {
            self::assertStringContainsString('missing required columns', $exception->getMessage());
        }

        self::assertSame(0, $this->repository->createBatchCalls);
        self::assertFalse($this->repository->failed);
    }

    public function testPreviewRejectsFileWithoutDataRowsBeforeCreatingBatch(): void
    {
        $this->expectException(InvalidImportException::class);

        try {
            $this->service->preview($this->source($this->csv([])));
        } finally {
            self::assertSame(0, $this->repository->createBatchCalls);
            self::assertFalse($this->repository->failed);
        }
    }

    public function testPreviewMarksBatchFailedWhenStagingFails(): void
    {
        $this->repository->failure = new RuntimeException('database exploded');

        $this->expectException(RuntimeException::class);

        try {
            $this->service->preview($this->source($this->csv([
                'user1@example.com,Linh,Nakamura,PHY210,student,2026-03-11T09:00:00,2026-11-11T17:00:00,active,2026-02-11T08:00:00,',
            ])));
        } finally {
            self::assertTrue($this->repository->failed);
            self::assertSame('database exploded', $this->repository->failureMessage);
        }
    }

    public function testGetBatchThrowsWhenMissing(): void
    {
        $this->expectException(ImportNotFoundException::class);

        $this->service->getBatch(99);
    }

    #[DataProvider('invalidPagination')]
    public function testFindRowsRejectsInvalidPagination(int $limit, int $offset): void
    {
        $this->expectException(InvalidImportException::class);

        $this->service->findRows(1, new ImportRowFilter(), $limit, $offset);
    }

    /**
     * @return array<string, array{int, int}>
     */
    public static function invalidPagination(): array
    {
        return [
            'zero limit' => [0, 0],
            'limit above max' => [201, 0],
            'negative offset' => [50, -1],
        ];
    }

    public function testFindRowsChecksBatchBeforePagination(): void
    {
        $this->expectException(ImportNotFoundException::class);

        $this->service->findRows(99, new ImportRowFilter(), 0, -1);
    }

    public function testApplyDelegatesToRepository(): void
    {
        $result = new ImportResult(
            batchId: 1,
            status: ImportStatus::Applied,
            created: 2,
            updated: 1,
            deleted: 3,
            appliedAt: new DateTimeImmutable('2026-12-14 09:05:00', new DateTimeZone('UTC')),
        );
        $this->repository->result = $result;

        self::assertSame($result, $this->service->apply(1));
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

    private function source(string $csv): ImportSource
    {
        $stream = fopen('php://temp', 'w+b');
        fwrite($stream, $csv);
        rewind($stream);

        return new ImportSource('enrolments.csv', $stream);
    }
}
