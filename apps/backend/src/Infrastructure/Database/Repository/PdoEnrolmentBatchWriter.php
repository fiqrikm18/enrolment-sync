<?php

declare(strict_types=1);

namespace App\Infrastructure\Database\Repository;

use App\Application\Import\ImportLock;
use App\Domain\Enrolment\Enrolment;
use App\Domain\Enrolment\EnrolmentBatchWriterInterface;
use PDO;

final readonly class PdoEnrolmentBatchWriter implements EnrolmentBatchWriterInterface
{
    private int $batchSize;

    public function __construct(
        private PDO $pdo,
        int $batchSize = 500,
    ) {
        $this->batchSize = max(1, min(2000, $batchSize));
    }

    public function upsert(array $enrolments): void
    {
        if ($enrolments === []) {
            return;
        }

        $this->pdo->prepare('SELECT pg_advisory_xact_lock(?)')
            ->execute([ImportLock::ADVISORY_LOCK_KEY]);

        foreach (array_chunk($enrolments, $this->batchSize) as $chunk) {
            $this->write($chunk);
        }
    }

    /**
     * @param list<Enrolment> $enrolments
     */
    private function write(array $enrolments): void
    {
        $placeholder = '(?, ?, ?, ?, ?, ?, ?, ?, ?, ?, CURRENT_TIMESTAMP)';
        $sql = sprintf(
            'INSERT INTO enrolments (
                email, first_name, last_name, course_code, role, starts_at, ends_at,
                status, source_updated_at, notes, updated_at
            ) VALUES %s
            ON CONFLICT (email, course_code, starts_at) DO UPDATE SET
                first_name = EXCLUDED.first_name,
                last_name = EXCLUDED.last_name,
                role = EXCLUDED.role,
                ends_at = EXCLUDED.ends_at,
                status = EXCLUDED.status,
                source_updated_at = EXCLUDED.source_updated_at,
                notes = EXCLUDED.notes,
                updated_at = CURRENT_TIMESTAMP
            WHERE EXCLUDED.source_updated_at > enrolments.source_updated_at',
            implode(', ', array_fill(0, count($enrolments), $placeholder)),
        );

        $parameters = [];

        foreach ($enrolments as $enrolment) {
            $parameters[] = $enrolment->email;
            $parameters[] = $enrolment->firstName;
            $parameters[] = $enrolment->lastName;
            $parameters[] = $enrolment->courseCode;
            $parameters[] = $enrolment->role->value;
            $parameters[] = $enrolment->startsAt->format('Y-m-d H:i:s');
            $parameters[] = $enrolment->endsAt->format('Y-m-d H:i:s');
            $parameters[] = $enrolment->status->value;
            $parameters[] = $enrolment->sourceUpdatedAt->format('Y-m-d H:i:s');
            $parameters[] = $enrolment->notes;
        }

        $this->pdo->prepare($sql)->execute($parameters);
    }
}
