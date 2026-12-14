<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Application\Import\Exception\ImportConflictException;
use App\Application\Import\ImportAction;
use App\Application\Import\ImportReason;
use App\Application\Import\ImportRowFilter;
use App\Application\Import\ImportStatus;
use App\Infrastructure\Database\Repository\PdoEnrolmentRepository;
use App\Infrastructure\Database\Repository\PdoImportPlanRepository;
use App\Tests\Support\EnrolmentFactory;
use App\Tests\Support\PostgresTestCase;
use App\Tests\Support\StagedRowFactory;
use DateTimeZone;

final class PdoImportPlanRepositoryTest extends PostgresTestCase
{
    private PdoImportPlanRepository $repository;

    protected function setUp(): void
    {
        parent::setUp();

        $this->repository = new PdoImportPlanRepository($this->pdo);
    }

    public function testCreateBatchPersistsSummary(): void
    {
        $batch = $this->repository->createBatch('enrolments.csv', str_repeat('a', 64));

        self::assertGreaterThan(0, $batch->id);
        self::assertSame('enrolments.csv', $batch->filename);
        self::assertSame(ImportStatus::Staged, $batch->status);
        self::assertSame(0, $batch->createCount);
        self::assertSame('UTC', $batch->createdAt->getTimezone()->getName());
        self::assertNull($this->repository->getBatch(999));
    }

    public function testBuildPreviewStagesRowsAndClassifiesCreates(): void
    {
        $batch = $this->repository->createBatch('enrolments.csv', str_repeat('a', 64));

        $this->repository->buildPreview($batch->id, [
            StagedRowFactory::make(['rowNumber' => 2]),
            StagedRowFactory::make([
                'rowNumber' => 3,
                'email' => null,
                'errors' => [['field' => 'email', 'message' => 'email is required.']],
            ]),
        ]);

        $saved = $this->repository->getBatch($batch->id);

        self::assertNotNull($saved);
        self::assertSame(ImportStatus::Previewed, $saved->status);
        self::assertSame(1, $saved->createCount);
        self::assertSame(1, $saved->skipCount);
        self::assertSame(0, $saved->deleteCount);
        self::assertFalse($saved->deletionsSkipped);

        $page = $this->repository->findRows(
            $batch->id,
            new ImportRowFilter(),
            50,
            0,
        );

        self::assertSame(2, $page->total);
        self::assertSame(ImportAction::Create, $page->rows[0]->action);
        self::assertSame(ImportReason::New, $page->rows[0]->reason);
        self::assertSame(ImportAction::Skip, $page->rows[1]->action);
        self::assertSame(ImportReason::InvalidRow, $page->rows[1]->reason);
        self::assertSame('email', $page->rows[1]->errors[0]['field']);
    }

    public function testFindRowsPaginatesAndFilters(): void
    {
        $batch = $this->repository->createBatch('enrolments.csv', str_repeat('a', 64));

        $this->repository->buildPreview($batch->id, [
            StagedRowFactory::make(['rowNumber' => 2, 'email' => 'user1@example.com']),
            StagedRowFactory::make(['rowNumber' => 3, 'email' => 'user2@example.com']),
        ]);

        $page = $this->repository->findRows(
            $batch->id,
            new ImportRowFilter(action: ImportAction::Create),
            1,
            1,
        );

        self::assertSame(2, $page->total);
        self::assertSame(1, $page->limit);
        self::assertSame(1, $page->offset);
        self::assertCount(1, $page->rows);
        self::assertSame(3, $page->rows[0]->rowNumber);

        $empty = $this->repository->findRows(
            $batch->id,
            new ImportRowFilter(reason: 'not_a_reason'),
            50,
            0,
        );

        self::assertSame(0, $empty->total);
        self::assertSame([], $empty->rows);
    }

    public function testApplyCreatesRowsAndMarksBatchApplied(): void
    {
        $batch = $this->repository->createBatch('enrolments.csv', str_repeat('a', 64));

        $this->repository->buildPreview($batch->id, [
            StagedRowFactory::make(['rowNumber' => 2]),
        ]);

        $result = $this->repository->apply($batch->id);

        self::assertSame(ImportStatus::Applied, $result->status);
        self::assertSame(1, $result->created);
        self::assertSame(0, $result->updated);
        self::assertSame(0, $result->deleted);

        $enrolments = new PdoEnrolmentRepository($this->pdo);
        $saved = $enrolments->findAll(10, 0);

        self::assertCount(1, $saved);
        self::assertSame('user1@example.com', $saved[0]->email);
        self::assertSame('2026-03-11 09:00:00', $saved[0]->startsAt->format('Y-m-d H:i:s'));
        self::assertSame('UTC', $saved[0]->startsAt->getTimezone()->getName());

        $applied = $this->repository->getBatch($batch->id);

        self::assertNotNull($applied);
        self::assertSame(ImportStatus::Applied, $applied->status);
        self::assertNotNull($applied->appliedAt);

        $this->expectException(ImportConflictException::class);
        $this->repository->apply($batch->id);
    }

    public function testApplyDeletesRowsMissingFromFile(): void
    {
        $enrolments = new PdoEnrolmentRepository($this->pdo);
        $enrolments->insert(EnrolmentFactory::make(['email' => 'gone@example.com']));

        $batch = $this->repository->createBatch('enrolments.csv', str_repeat('a', 64));

        $this->repository->buildPreview($batch->id, [
            StagedRowFactory::make(['rowNumber' => 2]),
        ]);

        $page = $this->repository->findRows($batch->id, new ImportRowFilter(
            action: ImportAction::Delete,
        ), 50, 0);

        self::assertSame(1, $page->total);
        self::assertSame('gone@example.com', $page->rows[0]->email);
        self::assertSame(ImportReason::MissingFromFile, $page->rows[0]->reason);

        $result = $this->repository->apply($batch->id);

        self::assertSame(1, $result->deleted);
        self::assertCount(1, $enrolments->findAll(10, 0));
        self::assertSame('user1@example.com', $enrolments->findAll(10, 0)[0]->email);
    }

    public function testZeroValidRowsSkipsDeletes(): void
    {
        $enrolments = new PdoEnrolmentRepository($this->pdo);
        $enrolments->insert(EnrolmentFactory::make());

        $batch = $this->repository->createBatch('enrolments.csv', str_repeat('a', 64));

        $this->repository->buildPreview($batch->id, [
            StagedRowFactory::make([
                'rowNumber' => 2,
                'email' => null,
                'errors' => [['field' => 'email', 'message' => 'email is required.']],
            ]),
        ]);

        $saved = $this->repository->getBatch($batch->id);

        self::assertNotNull($saved);
        self::assertTrue($saved->deletionsSkipped);
        self::assertSame(0, $saved->deleteCount);

        $result = $this->repository->apply($batch->id);

        self::assertSame(0, $result->deleted);
        self::assertCount(1, $enrolments->findAll(10, 0));
    }

    public function testStoredTimestampsAreUtc(): void
    {
        $batch = $this->repository->createBatch('enrolments.csv', str_repeat('a', 64));
        $this->repository->buildPreview($batch->id, [StagedRowFactory::make()]);
        $this->repository->apply($batch->id);

        $statement = $this->pdo->query('SELECT starts_at FROM enrolments');
        $value = $statement->fetchColumn();

        self::assertSame('2026-03-11 09:00:00', $value);
        self::assertSame('UTC', (new \DateTimeImmutable((string) $value, new DateTimeZone('UTC')))
            ->getTimezone()->getName());
    }
}
