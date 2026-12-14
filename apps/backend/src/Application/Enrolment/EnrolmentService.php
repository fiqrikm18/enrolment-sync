<?php

declare(strict_types=1);

namespace App\Application\Enrolment;

use App\Domain\Enrolment\Enrolment;
use App\Domain\Enrolment\EnrolmentRepositoryInterface;
use App\Domain\Enrolment\Exception\EnrolmentNotFoundException;
use App\Domain\Enrolment\Exception\InvalidEnrolmentException;
use InvalidArgumentException;

final readonly class EnrolmentService implements EnrolmentServiceInterface
{
    public function __construct(
        private EnrolmentRepositoryInterface $repository,
    ) {
    }

    public function get(int $id): Enrolment
    {
        return $this->repository->find($id)
            ?? throw EnrolmentNotFoundException::withId($id);
    }

    public function findAll(int $limit = 50, int $offset = 0): array
    {
        if ($limit < 1) {
            throw new InvalidArgumentException('Limit must be at least 1.');
        }

        if ($offset < 0) {
            throw new InvalidArgumentException('Offset must not be negative.');
        }

        return $this->repository->findAll($limit, $offset);
    }

    public function create(Enrolment $enrolment): Enrolment
    {
        if ($enrolment->id !== null) {
            throw new InvalidEnrolmentException('A new enrolment must not have an id.');
        }

        return $this->repository->insert($enrolment);
    }

    public function update(int $id, Enrolment $changes): Enrolment
    {
        $current = $this->get($id);

        return $this->repository->update($current->withDetails(
            email: $changes->email,
            firstName: $changes->firstName,
            lastName: $changes->lastName,
            courseCode: $changes->courseCode,
            role: $changes->role,
            startsAt: $changes->startsAt,
            endsAt: $changes->endsAt,
            status: $changes->status,
            sourceUpdatedAt: $changes->sourceUpdatedAt,
            notes: $changes->notes,
        ));
    }

    public function delete(int $id): void
    {
        if (!$this->repository->delete($id)) {
            throw EnrolmentNotFoundException::withId($id);
        }
    }
}
