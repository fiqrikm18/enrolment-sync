<?php

declare(strict_types=1);

namespace App\Application\Enrolment;

use App\Domain\Enrolment\Enrolment;

interface EnrolmentServiceInterface
{
    public function get(int $id): Enrolment;

    /**
     * @return list<Enrolment>
     */
    public function findAll(int $limit = 50, int $offset = 0): array;

    public function create(Enrolment $enrolment): Enrolment;

    public function update(int $id, Enrolment $changes): Enrolment;

    public function delete(int $id): void;
}
