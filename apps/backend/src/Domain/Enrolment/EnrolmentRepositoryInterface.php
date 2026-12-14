<?php

declare(strict_types=1);

namespace App\Domain\Enrolment;

interface EnrolmentRepositoryInterface
{
    public function find(int $id): ?Enrolment;

    /**
     * @return list<Enrolment>
     */
    public function findAll(int $limit, int $offset): array;

    public function insert(Enrolment $enrolment): Enrolment;

    public function update(Enrolment $enrolment): Enrolment;

    public function delete(int $id): bool;
}
