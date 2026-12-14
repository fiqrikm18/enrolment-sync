<?php

declare(strict_types=1);

namespace App\Domain\Enrolment;

interface EnrolmentBatchWriterInterface
{
    /**
     * Inserts enrolments that are missing and updates stored enrolments only when the incoming
     * source_updated_at is newer than the stored one.
     *
     * @param list<Enrolment> $enrolments
     */
    public function upsert(array $enrolments): void;
}
