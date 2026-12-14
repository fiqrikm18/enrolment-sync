<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Application\Enrolment\EnrolmentService;
use App\Domain\Enrolment\EnrolmentRole;
use App\Domain\Enrolment\EnrolmentStatus;
use App\Domain\Enrolment\Exception\EnrolmentNotFoundException;
use App\Domain\Enrolment\Exception\InvalidEnrolmentException;
use App\Tests\Support\EnrolmentFactory;
use App\Tests\Support\InMemoryEnrolmentRepository;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class EnrolmentServiceTest extends TestCase
{
    private InMemoryEnrolmentRepository $repository;
    private EnrolmentService $service;

    protected function setUp(): void
    {
        $this->repository = new InMemoryEnrolmentRepository();
        $this->service = new EnrolmentService($this->repository);
    }

    public function testGetReturnsPersistedEnrolment(): void
    {
        $saved = $this->repository->insert(EnrolmentFactory::make());

        self::assertEquals($saved, $this->service->get($saved->id));
    }

    public function testGetThrowsWhenEnrolmentIsMissing(): void
    {
        $this->expectException(EnrolmentNotFoundException::class);

        $this->service->get(99);
    }

    public function testFindAllDelegatesToRepository(): void
    {
        $first = $this->repository->insert(EnrolmentFactory::make(['email' => 'user1@example.com']));
        $second = $this->repository->insert(EnrolmentFactory::make(['email' => 'user2@example.com']));

        $enrolments = $this->service->findAll(1, 1);

        self::assertCount(1, $enrolments);
        self::assertEquals($second, $enrolments[0]);
        self::assertNotEquals($first, $enrolments[0]);
    }

    #[DataProvider('invalidPagination')]
    public function testFindAllRejectsInvalidPagination(int $limit, int $offset): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->service->findAll($limit, $offset);
    }

    /**
     * @return array<string, array{int, int}>
     */
    public static function invalidPagination(): array
    {
        return [
            'zero limit' => [0, 0],
            'negative limit' => [-1, 0],
            'negative offset' => [10, -1],
        ];
    }

    public function testCreatePersistsNewEnrolment(): void
    {
        $saved = $this->service->create(EnrolmentFactory::make());

        self::assertNotNull($saved->id);
        self::assertNotNull($saved->createdAt);
        self::assertEquals($saved, $this->service->get($saved->id));
    }

    public function testCreateRejectsEnrolmentWithId(): void
    {
        $this->expectException(InvalidEnrolmentException::class);

        $this->service->create(EnrolmentFactory::make(['id' => 5]));
    }

    public function testUpdateMergesChangesAndPreservesIdentity(): void
    {
        $saved = $this->service->create(EnrolmentFactory::make());
        $changes = EnrolmentFactory::make([
            'email' => 'user15@example.com',
            'firstName' => 'Wiremu',
            'lastName' => 'Garcia',
            'courseCode' => 'ENG120',
            'role' => EnrolmentRole::Teacher,
            'status' => EnrolmentStatus::Active,
        ]);

        $updated = $this->service->update($saved->id, $changes);

        self::assertSame($saved->id, $updated->id);
        self::assertEquals($saved->createdAt, $updated->createdAt);
        self::assertSame('user15@example.com', $updated->email);
        self::assertSame('Wiremu', $updated->firstName);
        self::assertSame(EnrolmentRole::Teacher, $updated->role);
        self::assertEquals($updated, $this->service->get($saved->id));
    }

    public function testUpdateThrowsWhenEnrolmentIsMissing(): void
    {
        $this->expectException(EnrolmentNotFoundException::class);

        $this->service->update(99, EnrolmentFactory::make());
    }

    public function testDeleteRemovesEnrolment(): void
    {
        $saved = $this->service->create(EnrolmentFactory::make());

        $this->service->delete($saved->id);

        self::assertNull($this->repository->find($saved->id));
    }

    public function testDeleteThrowsWhenEnrolmentIsMissing(): void
    {
        $this->expectException(EnrolmentNotFoundException::class);

        $this->service->delete(99);
    }
}
