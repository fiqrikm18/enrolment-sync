<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Domain\Enrolment\EnrolmentRole;
use App\Domain\Enrolment\EnrolmentStatus;
use App\Domain\Enrolment\Exception\InvalidEnrolmentException;
use App\Tests\Support\EnrolmentFactory;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class EnrolmentTest extends TestCase
{
    public function testCreatesEnrolmentFromSampleRow(): void
    {
        $enrolment = EnrolmentFactory::make();

        self::assertNull($enrolment->id);
        self::assertSame('user1@example.com', $enrolment->email);
        self::assertSame('Linh', $enrolment->firstName);
        self::assertSame('Nakamura', $enrolment->lastName);
        self::assertSame('PHY210', $enrolment->courseCode);
        self::assertSame(EnrolmentRole::Student, $enrolment->role);
        self::assertSame('2026-03-11 09:00:00', $enrolment->startsAt->format('Y-m-d H:i:s'));
        self::assertSame('2026-11-11 17:00:00', $enrolment->endsAt->format('Y-m-d H:i:s'));
        self::assertSame(EnrolmentStatus::Active, $enrolment->status);
        self::assertNull($enrolment->notes);
    }

    public function testLowercasesAndTrimsEmail(): void
    {
        $enrolment = EnrolmentFactory::make(['email' => '  USER15@Example.COM  ']);

        self::assertSame('user15@example.com', $enrolment->email);
    }

    public function testNormalisesWhitespaceAndEmptyOptionalFields(): void
    {
        $enrolment = EnrolmentFactory::make([
            'email' => '  USER11@Example.com ',
            'firstName' => "  Aroha \t  Mei ",
            'lastName' => '   ',
            'notes' => '  keep  ',
        ]);

        self::assertSame('user11@example.com', $enrolment->email);
        self::assertSame('Aroha Mei', $enrolment->firstName);
        self::assertNull($enrolment->lastName);
        self::assertSame('keep', $enrolment->notes);
    }

    public function testConvertsTimestampsToUtc(): void
    {
        $enrolment = EnrolmentFactory::make([
            'startsAt' => new DateTimeImmutable('2026-03-11 09:00:00', new DateTimeZone('Asia/Jakarta')),
            'endsAt' => new DateTimeImmutable('2026-11-11 17:00:00', new DateTimeZone('Asia/Jakarta')),
            'sourceUpdatedAt' => new DateTimeImmutable('2026-02-11 08:00:00', new DateTimeZone('Asia/Jakarta')),
        ]);

        self::assertSame('UTC', $enrolment->startsAt->getTimezone()->getName());
        self::assertSame('2026-03-11 02:00:00', $enrolment->startsAt->format('Y-m-d H:i:s'));
        self::assertSame('2026-11-11 10:00:00', $enrolment->endsAt->format('Y-m-d H:i:s'));
        self::assertSame('2026-02-11 01:00:00', $enrolment->sourceUpdatedAt->format('Y-m-d H:i:s'));
    }

    #[DataProvider('invalidFields')]
    public function testRejectsInvalidFields(array $overrides): void
    {
        $this->expectException(InvalidEnrolmentException::class);

        EnrolmentFactory::make($overrides);
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function invalidFields(): array
    {
        return [
            'blank email' => [['email' => '   ']],
            'invalid email' => [['email' => 'john@example.com@example.com']],
            'email too long' => [['email' => str_repeat('a', 244) . '@example.com']],
            'blank first name' => [['firstName' => ' ']],
            'first name too long' => [['firstName' => str_repeat('a', 101)]],
            'last name too long' => [['lastName' => str_repeat('a', 101)]],
            'blank course code' => [['courseCode' => '']],
            'course code too long' => [['courseCode' => str_repeat('a', 33)]],
        ];
    }

    public function testRejectsEndBeforeStart(): void
    {
        $this->expectException(InvalidEnrolmentException::class);

        EnrolmentFactory::make([
            'startsAt' => new DateTimeImmutable('2026-11-11 17:00:00'),
            'endsAt' => new DateTimeImmutable('2026-03-11 09:00:00'),
        ]);
    }

    #[DataProvider('nonPositiveIds')]
    public function testRejectsNonPositiveId(int $id): void
    {
        $this->expectException(InvalidEnrolmentException::class);

        EnrolmentFactory::make(['id' => $id]);
    }

    /**
     * @return array<string, array{int}>
     */
    public static function nonPositiveIds(): array
    {
        return ['zero' => [0], 'negative' => [-1]];
    }

    public function testWithDetailsPreservesIdentityAndTimestamps(): void
    {
        $createdAt = new DateTimeImmutable('2026-03-01 10:00:00');
        $updatedAt = new DateTimeImmutable('2026-03-02 10:00:00');
        $enrolment = EnrolmentFactory::make([
            'id' => 7,
            'createdAt' => $createdAt,
            'updatedAt' => $updatedAt,
        ]);

        $updated = $enrolment->withDetails(
            email: 'changed@example.com',
            firstName: 'Mei',
            lastName: null,
            courseCode: 'CS101',
            role: EnrolmentRole::Teacher,
            startsAt: new DateTimeImmutable('2026-03-19 09:00:00'),
            endsAt: new DateTimeImmutable('2026-11-19 17:00:00'),
            status: EnrolmentStatus::Suspended,
            sourceUpdatedAt: new DateTimeImmutable('2026-02-19 08:00:00'),
            notes: 'Transferred from campus B; confirm with registrar.',
        );

        self::assertSame(7, $updated->id);
        self::assertEquals($createdAt, $updated->createdAt);
        self::assertEquals($updatedAt, $updated->updatedAt);
        self::assertSame('changed@example.com', $updated->email);
        self::assertSame('Mei', $updated->firstName);
        self::assertNull($updated->lastName);
        self::assertSame('CS101', $updated->courseCode);
        self::assertSame(EnrolmentRole::Teacher, $updated->role);
        self::assertSame(EnrolmentStatus::Suspended, $updated->status);
        self::assertNotNull($updated->notes);

        self::assertSame('user1@example.com', $enrolment->email);
    }

    public function testWithIdentitySetsPersistenceMetadata(): void
    {
        $createdAt = new DateTimeImmutable('2026-03-01 10:00:00');
        $updatedAt = new DateTimeImmutable('2026-03-01 10:00:00');

        $persisted = EnrolmentFactory::make()->withIdentity(42, $createdAt, $updatedAt);

        self::assertSame(42, $persisted->id);
        self::assertEquals($createdAt, $persisted->createdAt);
        self::assertEquals($updatedAt, $persisted->updatedAt);
    }
}
