<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Domain\Enrolment\Enrolment;
use App\Domain\Enrolment\EnrolmentBatchWriterInterface;

final class InMemoryEnrolmentBatchWriter implements EnrolmentBatchWriterInterface
{
    /**
     * @var list<Enrolment>
     */
    public array $written = [];

    public function upsert(array $enrolments): void
    {
        foreach ($enrolments as $enrolment) {
            $this->written[] = $enrolment;
        }
    }
}
