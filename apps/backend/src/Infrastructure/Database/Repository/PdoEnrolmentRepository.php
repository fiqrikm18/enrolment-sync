<?php

declare(strict_types=1);

namespace App\Infrastructure\Database\Repository;

use App\Domain\Enrolment\Enrolment;
use App\Domain\Enrolment\EnrolmentRepositoryInterface;
use App\Domain\Enrolment\EnrolmentRole;
use App\Domain\Enrolment\EnrolmentStatus;
use App\Domain\Enrolment\Exception\EnrolmentNotFoundException;
use App\Domain\Enrolment\Exception\InvalidEnrolmentException;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use RuntimeException;

final readonly class PdoEnrolmentRepository implements EnrolmentRepositoryInterface
{
    public function __construct(
        private PDO $pdo,
    ) {
    }

    public function find(int $id): ?Enrolment
    {
        $statement = $this->pdo->prepare('SELECT * FROM enrolments WHERE id = :id');
        $statement->execute(['id' => $id]);

        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return $row === false ? null : $this->hydrate($row);
    }

    public function findByIdentities(array $identities): array
    {
        if ($identities === []) {
            return [];
        }

        $tuples = [];
        $parameters = [];

        foreach ($identities as $identity) {
            $tuples[] = '(?, ?, ?::timestamp)';
            $parameters[] = $identity->email;
            $parameters[] = $identity->courseCode;
            $parameters[] = $identity->startsAt->format('Y-m-d H:i:s');
        }

        $statement = $this->pdo->prepare(sprintf(
            'SELECT * FROM enrolments
             WHERE (email, course_code, starts_at) IN (VALUES %s)',
            implode(', ', $tuples),
        ));
        $statement->execute($parameters);

        $enrolments = [];

        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $enrolments[] = $this->hydrate($row);
        }

        return $enrolments;
    }

    public function findAll(int $limit, int $offset): array
    {
        $statement = $this->pdo->prepare(
            'SELECT * FROM enrolments ORDER BY id LIMIT :limit OFFSET :offset',
        );
        $statement->bindValue('limit', $limit, PDO::PARAM_INT);
        $statement->bindValue('offset', $offset, PDO::PARAM_INT);
        $statement->execute();

        $enrolments = [];

        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $enrolments[] = $this->hydrate($row);
        }

        return $enrolments;
    }

    public function insert(Enrolment $enrolment): Enrolment
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO enrolments (
                email, first_name, last_name, course_code, role, starts_at, ends_at,
                status, source_updated_at, notes, updated_at
            ) VALUES (
                :email, :first_name, :last_name, :course_code, :role, :starts_at, :ends_at,
                :status, :source_updated_at, :notes, CURRENT_TIMESTAMP
            )
            RETURNING *',
        );
        $statement->execute($this->parameters($enrolment));

        $row = $statement->fetch(PDO::FETCH_ASSOC);

        if ($row === false) {
            throw new RuntimeException('Insert did not return the saved enrolment.');
        }

        return $this->hydrate($row);
    }

    public function update(Enrolment $enrolment): Enrolment
    {
        $id = $enrolment->id;

        if ($id === null) {
            throw new InvalidEnrolmentException('Cannot update an enrolment without an id.');
        }

        $statement = $this->pdo->prepare(
            'UPDATE enrolments SET
                email = :email,
                first_name = :first_name,
                last_name = :last_name,
                course_code = :course_code,
                role = :role,
                starts_at = :starts_at,
                ends_at = :ends_at,
                status = :status,
                source_updated_at = :source_updated_at,
                notes = :notes,
                updated_at = CURRENT_TIMESTAMP
            WHERE id = :id
            RETURNING *',
        );
        $statement->execute([...$this->parameters($enrolment), 'id' => $id]);

        $row = $statement->fetch(PDO::FETCH_ASSOC);

        if ($row === false) {
            throw EnrolmentNotFoundException::withId($id);
        }

        return $this->hydrate($row);
    }

    public function delete(int $id): bool
    {
        $statement = $this->pdo->prepare('DELETE FROM enrolments WHERE id = :id');
        $statement->execute(['id' => $id]);

        return $statement->rowCount() > 0;
    }

    /**
     * @return array<string, string|null>
     */
    private function parameters(Enrolment $enrolment): array
    {
        return [
            'email' => $enrolment->email,
            'first_name' => $enrolment->firstName,
            'last_name' => $enrolment->lastName,
            'course_code' => $enrolment->courseCode,
            'role' => $enrolment->role->value,
            'starts_at' => $enrolment->startsAt->format('Y-m-d H:i:s'),
            'ends_at' => $enrolment->endsAt->format('Y-m-d H:i:s'),
            'status' => $enrolment->status->value,
            'source_updated_at' => $enrolment->sourceUpdatedAt->format('Y-m-d H:i:s'),
            'notes' => $enrolment->notes,
        ];
    }

    /**
     * @param array<string, mixed> $row
     */
    private function hydrate(array $row): Enrolment
    {
        return new Enrolment(
            id: (int) $row['id'],
            email: (string) $row['email'],
            firstName: (string) $row['first_name'],
            lastName: $row['last_name'] === null ? null : (string) $row['last_name'],
            courseCode: (string) $row['course_code'],
            role: EnrolmentRole::from((string) $row['role']),
            startsAt: new DateTimeImmutable((string) $row['starts_at'], new DateTimeZone('UTC')),
            endsAt: new DateTimeImmutable((string) $row['ends_at'], new DateTimeZone('UTC')),
            status: EnrolmentStatus::from((string) $row['status']),
            sourceUpdatedAt: new DateTimeImmutable((string) $row['source_updated_at'], new DateTimeZone('UTC')),
            notes: $row['notes'] === null ? null : (string) $row['notes'],
            createdAt: new DateTimeImmutable((string) $row['created_at'], new DateTimeZone('UTC')),
            updatedAt: $row['updated_at'] === null
                ? null
                : new DateTimeImmutable((string) $row['updated_at'], new DateTimeZone('UTC')),
        );
    }
}
