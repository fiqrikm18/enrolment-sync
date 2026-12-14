<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Domain\Enrolment\EnrolmentRole;
use App\Domain\Enrolment\EnrolmentStatus;
use App\Domain\Enrolment\Exception\EnrolmentNotFoundException;
use App\Infrastructure\Database\Repository\PdoEnrolmentRepository;
use App\Tests\Support\EnrolmentFactory;
use App\Tests\Support\PostgresTestCase;
use DateTimeImmutable;
use PDOException;

final class PdoEnrolmentRepositoryTest extends PostgresTestCase
{
    private PdoEnrolmentRepository $repository;

    protected function setUp(): void
    {
        parent::setUp();

        $this->repository = new PdoEnrolmentRepository($this->pdo);
    }

    public function testFindReturnsNullWhenMissing(): void
    {
        self::assertNull($this->repository->find(1));
    }

    public function testInsertPersistsEnrolmentAndAssignsIdentity(): void
    {
        $saved = $this->repository->insert(EnrolmentFactory::make([
            'notes' => 'Transferred from campus B; confirm with registrar.',
        ]));

        self::assertNotNull($saved->id);
        self::assertGreaterThan(0, $saved->id);
        self::assertNotNull($saved->createdAt);
        self::assertNotNull($saved->updatedAt);
        self::assertSame('user1@example.com', $saved->email);
        self::assertSame('Linh', $saved->firstName);
        self::assertSame('Nakamura', $saved->lastName);
        self::assertSame('PHY210', $saved->courseCode);
        self::assertSame(EnrolmentRole::Student, $saved->role);
        self::assertSame('2026-03-11 09:00:00', $saved->startsAt->format('Y-m-d H:i:s'));
        self::assertSame('2026-11-11 17:00:00', $saved->endsAt->format('Y-m-d H:i:s'));
        self::assertSame(EnrolmentStatus::Active, $saved->status);
        self::assertSame('2026-02-11 08:00:00', $saved->sourceUpdatedAt->format('Y-m-d H:i:s'));
        self::assertSame('Transferred from campus B; confirm with registrar.', $saved->notes);

        self::assertEquals($saved, $this->repository->find($saved->id));
    }

    public function testInsertStoresNullOptionalFields(): void
    {
        $saved = $this->repository->insert(EnrolmentFactory::make([
            'lastName' => null,
            'notes' => null,
        ]));

        $found = $this->repository->find($saved->id);

        self::assertNotNull($found);
        self::assertNull($found->lastName);
        self::assertNull($found->notes);
    }

    public function testFindAllOrdersById(): void
    {
        $first = $this->repository->insert(EnrolmentFactory::make(['email' => 'user1@example.com']));
        $second = $this->repository->insert(EnrolmentFactory::make(['email' => 'user2@example.com']));
        $third = $this->repository->insert(EnrolmentFactory::make(['email' => 'user3@example.com']));

        self::assertEquals([$first, $second, $third], $this->repository->findAll(10, 0));
    }

    public function testFindAllPaginates(): void
    {
        $first = $this->repository->insert(EnrolmentFactory::make(['email' => 'user1@example.com']));
        $second = $this->repository->insert(EnrolmentFactory::make(['email' => 'user2@example.com']));
        $third = $this->repository->insert(EnrolmentFactory::make(['email' => 'user3@example.com']));

        self::assertEquals([$second], $this->repository->findAll(1, 1));
        self::assertEquals([$third], $this->repository->findAll(1, 2));
        self::assertSame([], $this->repository->findAll(10, 3));
        self::assertNotEquals([$first], $this->repository->findAll(1, 1));
    }

    public function testUpdatePersistsChangesAndPreservesCreatedAt(): void
    {
        $saved = $this->repository->insert(EnrolmentFactory::make());

        $updated = $this->repository->update($saved->withDetails(
            email: 'user15@example.com',
            firstName: 'Wiremu',
            lastName: 'Garcia',
            courseCode: 'ENG120',
            role: EnrolmentRole::Teacher,
            startsAt: new DateTimeImmutable('2026-03-19 09:00:00'),
            endsAt: new DateTimeImmutable('2026-11-19 17:00:00'),
            status: EnrolmentStatus::Suspended,
            sourceUpdatedAt: new DateTimeImmutable('2026-02-19 08:00:00'),
            notes: 'Transferred from campus B; confirm with registrar.',
        ));

        self::assertSame($saved->id, $updated->id);
        self::assertSame(
            $saved->createdAt?->format('Y-m-d H:i:s'),
            $updated->createdAt?->format('Y-m-d H:i:s'),
        );
        self::assertSame('user15@example.com', $updated->email);
        self::assertSame('Wiremu', $updated->firstName);
        self::assertSame('Garcia', $updated->lastName);
        self::assertSame('ENG120', $updated->courseCode);
        self::assertSame(EnrolmentRole::Teacher, $updated->role);
        self::assertSame(EnrolmentStatus::Suspended, $updated->status);
        self::assertSame('Transferred from campus B; confirm with registrar.', $updated->notes);

        self::assertEquals($updated, $this->repository->find($saved->id));
    }

    public function testRejectsDuplicateIdentity(): void
    {
        $this->repository->insert(EnrolmentFactory::make());

        $this->expectException(PDOException::class);

        $this->repository->insert(EnrolmentFactory::make());
    }

    public function testUpdateThrowsWhenMissing(): void
    {
        $this->expectException(EnrolmentNotFoundException::class);

        $this->repository->update(EnrolmentFactory::make(['id' => 999]));
    }

    public function testDeleteRemovesEnrolment(): void
    {
        $saved = $this->repository->insert(EnrolmentFactory::make());

        self::assertTrue($this->repository->delete($saved->id));
        self::assertNull($this->repository->find($saved->id));
        self::assertFalse($this->repository->delete($saved->id));
    }
}
