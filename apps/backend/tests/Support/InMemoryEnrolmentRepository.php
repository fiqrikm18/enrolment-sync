<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Domain\Enrolment\Enrolment;
use App\Domain\Enrolment\EnrolmentRepositoryInterface;
use App\Domain\Enrolment\Exception\EnrolmentNotFoundException;
use DateTimeImmutable;

final class InMemoryEnrolmentRepository implements EnrolmentRepositoryInterface
{
    /**
     * @var array<int, Enrolment>
     */
    private array $enrolments = [];

    private int $nextId = 1;

    public function find(int $id): ?Enrolment
    {
        return $this->enrolments[$id] ?? null;
    }

    public function findByIdentities(array $identities): array
    {
        $found = [];

        foreach ($identities as $identity) {
            foreach ($this->enrolments as $enrolment) {
                if (
                    $enrolment->email === $identity->email
                    && $enrolment->courseCode === $identity->courseCode
                    && $enrolment->startsAt->format('Y-m-d H:i:s') === $identity->startsAt->format('Y-m-d H:i:s')
                ) {
                    $found[] = $enrolment;

                    break;
                }
            }
        }

        return $found;
    }

    public function findAll(int $limit, int $offset): array
    {
        return array_slice(array_values($this->enrolments), $offset, $limit);
    }

    public function insert(Enrolment $enrolment): Enrolment
    {
        $now = new DateTimeImmutable();
        $saved = $enrolment->withIdentity($this->nextId++, $now, $now);
        $this->enrolments[$saved->id] = $saved;

        return $saved;
    }

    public function update(Enrolment $enrolment): Enrolment
    {
        $id = $enrolment->id;

        if ($id === null || !isset($this->enrolments[$id])) {
            throw EnrolmentNotFoundException::withId($id ?? 0);
        }

        $saved = $enrolment->withIdentity(
            $id,
            $enrolment->createdAt ?? new DateTimeImmutable(),
            new DateTimeImmutable(),
        );
        $this->enrolments[$id] = $saved;

        return $saved;
    }

    public function delete(int $id): bool
    {
        if (!isset($this->enrolments[$id])) {
            return false;
        }

        unset($this->enrolments[$id]);

        return true;
    }
}
