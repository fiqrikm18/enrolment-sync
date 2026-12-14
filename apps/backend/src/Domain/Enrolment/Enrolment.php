<?php

declare(strict_types=1);

namespace App\Domain\Enrolment;

use App\Domain\Enrolment\Exception\InvalidEnrolmentException;
use DateTimeImmutable;
use DateTimeZone;

final readonly class Enrolment
{
    public ?int $id;
    public string $email;
    public string $firstName;
    public ?string $lastName;
    public string $courseCode;
    public EnrolmentRole $role;
    public DateTimeImmutable $startsAt;
    public DateTimeImmutable $endsAt;
    public EnrolmentStatus $status;
    public DateTimeImmutable $sourceUpdatedAt;
    public ?string $notes;
    public ?DateTimeImmutable $createdAt;
    public ?DateTimeImmutable $updatedAt;

    public function __construct(
        ?int $id,
        string $email,
        string $firstName,
        ?string $lastName,
        string $courseCode,
        EnrolmentRole $role,
        DateTimeImmutable $startsAt,
        DateTimeImmutable $endsAt,
        EnrolmentStatus $status,
        DateTimeImmutable $sourceUpdatedAt,
        ?string $notes = null,
        ?DateTimeImmutable $createdAt = null,
        ?DateTimeImmutable $updatedAt = null,
    ) {
        if ($id !== null && $id < 1) {
            throw new InvalidEnrolmentException('Enrolment id must be a positive integer.');
        }

        $email = self::normaliseEmail($email);
        $firstName = self::normaliseName($firstName);
        $lastName = $lastName === null ? null : self::normaliseName($lastName);
        $courseCode = trim($courseCode);
        $notes = $notes === null ? null : trim($notes);
        $startsAt = $startsAt->setTimezone(new DateTimeZone('UTC'));
        $endsAt = $endsAt->setTimezone(new DateTimeZone('UTC'));
        $sourceUpdatedAt = $sourceUpdatedAt->setTimezone(new DateTimeZone('UTC'));
        $createdAt = $createdAt?->setTimezone(new DateTimeZone('UTC'));
        $updatedAt = $updatedAt?->setTimezone(new DateTimeZone('UTC'));

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidEnrolmentException('Enrolment email must be a valid email address.');
        }

        if ($endsAt < $startsAt) {
            throw new InvalidEnrolmentException('Enrolment end date must not be before its start date.');
        }

        $this->id = $id;
        $this->email = self::required($email, 'email', 255);
        $this->firstName = self::required($firstName, 'first name', 100);
        $this->lastName = self::optional($lastName, 'last name', 100);
        $this->courseCode = self::required($courseCode, 'course code', 32);
        $this->role = $role;
        $this->startsAt = $startsAt;
        $this->endsAt = $endsAt;
        $this->status = $status;
        $this->sourceUpdatedAt = $sourceUpdatedAt;
        $this->notes = self::optional($notes, 'notes', null);
        $this->createdAt = $createdAt;
        $this->updatedAt = $updatedAt;
    }

    public function withDetails(
        string $email,
        string $firstName,
        ?string $lastName,
        string $courseCode,
        EnrolmentRole $role,
        DateTimeImmutable $startsAt,
        DateTimeImmutable $endsAt,
        EnrolmentStatus $status,
        DateTimeImmutable $sourceUpdatedAt,
        ?string $notes = null,
    ): self {
        return new self(
            id: $this->id,
            email: $email,
            firstName: $firstName,
            lastName: $lastName,
            courseCode: $courseCode,
            role: $role,
            startsAt: $startsAt,
            endsAt: $endsAt,
            status: $status,
            sourceUpdatedAt: $sourceUpdatedAt,
            notes: $notes,
            createdAt: $this->createdAt,
            updatedAt: $this->updatedAt,
        );
    }

    public function withIdentity(
        int $id,
        DateTimeImmutable $createdAt,
        ?DateTimeImmutable $updatedAt,
    ): self {
        return new self(
            id: $id,
            email: $this->email,
            firstName: $this->firstName,
            lastName: $this->lastName,
            courseCode: $this->courseCode,
            role: $this->role,
            startsAt: $this->startsAt,
            endsAt: $this->endsAt,
            status: $this->status,
            sourceUpdatedAt: $this->sourceUpdatedAt,
            notes: $this->notes,
            createdAt: $createdAt,
            updatedAt: $updatedAt,
        );
    }

    private static function normaliseEmail(string $email): string
    {
        return mb_strtolower(trim($email), 'UTF-8');
    }

    private static function normaliseName(string $value): string
    {
        $value = preg_replace('/[\x00-\x1F\x7F]/u', ' ', $value) ?? $value;
        $value = preg_replace('/\s+/u', ' ', $value) ?? $value;

        return trim($value);
    }

    private static function required(string $value, string $field, int $maxLength): string
    {
        $value = trim($value);

        if ($value === '') {
            throw new InvalidEnrolmentException(sprintf('Enrolment %s is required.', $field));
        }

        if (mb_strlen($value) > $maxLength) {
            throw new InvalidEnrolmentException(sprintf(
                'Enrolment %s must be at most %d characters.',
                $field,
                $maxLength,
            ));
        }

        return $value;
    }

    private static function optional(?string $value, string $field, ?int $maxLength): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim($value);

        if ($value === '') {
            return null;
        }

        if ($maxLength !== null && mb_strlen($value) > $maxLength) {
            throw new InvalidEnrolmentException(sprintf(
                'Enrolment %s must be at most %d characters.',
                $field,
                $maxLength,
            ));
        }

        return $value;
    }
}
