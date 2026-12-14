<?php

declare(strict_types=1);

namespace App\Infrastructure\Database\Repository;

use App\Application\Import\Csv\StagedImportRow;
use App\Application\Import\Exception\ImportConflictException;
use App\Application\Import\Exception\ImportNotFoundException;
use App\Application\Import\ImportAction;
use App\Application\Import\ImportBatch;
use App\Application\Import\ImportPlanRepositoryInterface;
use App\Application\Import\ImportReason;
use App\Application\Import\ImportResult;
use App\Application\Import\ImportRow;
use App\Application\Import\ImportRowFilter;
use App\Application\Import\ImportRowPage;
use App\Application\Import\ImportStatus;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use Throwable;

final readonly class PdoImportPlanRepository implements ImportPlanRepositoryInterface
{
    private const ADVISORY_LOCK_KEY = 7_241_889_301;

    private int $batchSize;

    public function __construct(
        private PDO $pdo,
        int $batchSize = 500,
    ) {
        $this->batchSize = max(1, min(2000, $batchSize));
    }

    public function createBatch(string $filename, string $checksum): ImportBatch
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO import_batches (filename, checksum)
             VALUES (:filename, :checksum)
             RETURNING *',
        );
        $statement->execute([
            'filename' => mb_substr($filename, 0, 255),
            'checksum' => $checksum,
        ]);

        $row = $statement->fetch(PDO::FETCH_ASSOC);

        if ($row === false) {
            throw new \RuntimeException('Insert did not return the import batch.');
        }

        return $this->hydrateBatch($row);
    }

    public function markFailed(int $batchId, string $message): void
    {
        $statement = $this->pdo->prepare(
            'UPDATE import_batches
             SET status = :status, error_message = :message
             WHERE id = :id',
        );
        $statement->execute([
            'status' => ImportStatus::Failed->value,
            'message' => $message,
            'id' => $batchId,
        ]);
    }

    public function getBatch(int $batchId): ?ImportBatch
    {
        $statement = $this->pdo->prepare('SELECT * FROM import_batches WHERE id = :id');
        $statement->execute(['id' => $batchId]);

        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return $row === false ? null : $this->hydrateBatch($row);
    }

    public function buildPreview(int $batchId, iterable $rows): void
    {
        $this->pdo->beginTransaction();

        try {
            $buffer = [];

            foreach ($rows as $row) {
                $buffer[] = $row;

                if (count($buffer) >= $this->batchSize) {
                    $this->insertRows($batchId, $buffer);
                    $buffer = [];
                }
            }

            if ($buffer !== []) {
                $this->insertRows($batchId, $buffer);
            }

            // Staged rows are invisible to the planner's statistics until they are analysed, and
            // without statistics the classification joins fall back to a quadratic plan.
            $this->pdo->exec('ANALYZE import_rows');
            $this->pdo->exec('ANALYZE enrolments');

            $this->classify($batchId);

            $this->pdo->commit();
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            throw $exception;
        }
    }

    public function findRows(
        int $batchId,
        ImportRowFilter $filter,
        int $limit,
        int $offset,
    ): ImportRowPage {
        $where = ['batch_id = :batch_id'];
        $parameters = ['batch_id' => $batchId];

        if ($filter->action !== null) {
            $where[] = 'action = :action';
            $parameters['action'] = $filter->action->value;
        }

        if ($filter->reason !== null) {
            $where[] = 'reason = :reason';
            $parameters['reason'] = $filter->reason;
        }

        $condition = implode(' AND ', $where);

        $count = $this->pdo->prepare(
            sprintf('SELECT count(*) FROM import_rows WHERE %s', $condition),
        );
        $count->execute($parameters);
        $total = (int) $count->fetchColumn();

        $statement = $this->pdo->prepare(sprintf(
            'SELECT * FROM import_rows WHERE %s
             ORDER BY row_number NULLS LAST, id
             LIMIT :limit OFFSET :offset',
            $condition,
        ));

        foreach ($parameters as $name => $value) {
            $statement->bindValue($name, $value);
        }

        $statement->bindValue('limit', $limit, PDO::PARAM_INT);
        $statement->bindValue('offset', $offset, PDO::PARAM_INT);
        $statement->execute();

        $rows = [];

        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $rows[] = $this->hydrateRow($row);
        }

        return new ImportRowPage($batchId, $total, $limit, $offset, $rows);
    }

    public function apply(int $batchId): ImportResult
    {
        $this->pdo->beginTransaction();

        try {
            $this->pdo->prepare('SELECT pg_advisory_xact_lock(?)')
                ->execute([self::ADVISORY_LOCK_KEY]);

            $batch = $this->lockBatch($batchId);

            if ($batch === null) {
                throw ImportNotFoundException::withId($batchId);
            }

            if ($batch->status === ImportStatus::Applied) {
                throw ImportConflictException::alreadyApplied($batchId);
            }

            if ($batch->status !== ImportStatus::Previewed) {
                throw ImportConflictException::notPreviewed($batchId);
            }

            $deleted = 0;

            if (!$batch->deletionsSkipped) {
                $statement = $this->pdo->prepare(
                    'DELETE FROM enrolments AS e
                     WHERE NOT EXISTS (
                         SELECT 1
                         FROM import_rows AS r
                         WHERE r.batch_id = ?
                           AND r.row_number IS NOT NULL
                           AND r.email = e.email
                           AND r.course_code = e.course_code
                           AND r.starts_at = e.starts_at
                     )',
                );
                $statement->execute([$batchId]);
                $deleted = $statement->rowCount();
            }

            $statement = $this->pdo->prepare(
                "WITH candidates AS (
                     SELECT DISTINCT ON (email, course_code, starts_at) *
                     FROM import_rows
                     WHERE batch_id = :batch_id
                       AND validation_errors IS NULL
                       AND row_number IS NOT NULL
                       AND action IN ('create', 'update', 'unchanged')
                     ORDER BY email, course_code, starts_at, row_number
                 ),
                 upserted AS (
                     INSERT INTO enrolments (
                         email, first_name, last_name, course_code, role,
                         starts_at, ends_at, status, source_updated_at, notes, updated_at
                     )
                     SELECT
                         email, first_name, last_name, course_code, role,
                         starts_at, ends_at, status, source_updated_at, notes, CURRENT_TIMESTAMP
                     FROM candidates
                     ON CONFLICT (email, course_code, starts_at) DO UPDATE SET
                         first_name = EXCLUDED.first_name,
                         last_name = EXCLUDED.last_name,
                         role = EXCLUDED.role,
                         ends_at = EXCLUDED.ends_at,
                         status = EXCLUDED.status,
                         source_updated_at = EXCLUDED.source_updated_at,
                         notes = EXCLUDED.notes,
                         updated_at = CURRENT_TIMESTAMP
                     WHERE EXCLUDED.source_updated_at > enrolments.source_updated_at
                     RETURNING (xmax = 0) AS inserted
                 )
                 SELECT
                     count(*) FILTER (WHERE inserted) AS created,
                     count(*) FILTER (WHERE NOT inserted) AS updated
                 FROM upserted",
            );
            $statement->execute(['batch_id' => $batchId]);
            $counts = $statement->fetch(PDO::FETCH_ASSOC);

            if ($counts === false) {
                throw new \RuntimeException('Apply did not return row counts.');
            }

            $statement = $this->pdo->prepare(
                'UPDATE import_batches
                 SET status = :status,
                     applied_created = :created,
                     applied_updated = :updated,
                     applied_deleted = :deleted,
                     applied_at = CURRENT_TIMESTAMP
                 WHERE id = :id
                 RETURNING applied_at',
            );
            $statement->execute([
                'status' => ImportStatus::Applied->value,
                'created' => (int) $counts['created'],
                'updated' => (int) $counts['updated'],
                'deleted' => $deleted,
                'id' => $batchId,
            ]);
            $appliedAt = $statement->fetchColumn();

            $this->pdo->commit();

            return new ImportResult(
                batchId: $batchId,
                status: ImportStatus::Applied,
                created: (int) $counts['created'],
                updated: (int) $counts['updated'],
                deleted: $deleted,
                appliedAt: new DateTimeImmutable((string) $appliedAt, new DateTimeZone('UTC')),
            );
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            throw $exception;
        }
    }

    /**
     * @param list<StagedImportRow> $rows
     */
    private function insertRows(int $batchId, array $rows): void
    {
        $rowPlaceholder = '(?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)';
        $sql = sprintf(
            'INSERT INTO import_rows (
                batch_id, row_number, email, first_name, last_name, course_code,
                role, starts_at, ends_at, status, source_updated_at, notes, validation_errors
            ) VALUES %s',
            implode(', ', array_fill(0, count($rows), $rowPlaceholder)),
        );

        $parameters = [];

        foreach ($rows as $row) {
            $parameters[] = $batchId;
            $parameters[] = $row->rowNumber;
            $parameters[] = $row->email;
            $parameters[] = $row->firstName;
            $parameters[] = $row->lastName;
            $parameters[] = $row->courseCode;
            $parameters[] = $row->role;
            $parameters[] = $row->startsAt?->format('Y-m-d H:i:s');
            $parameters[] = $row->endsAt?->format('Y-m-d H:i:s');
            $parameters[] = $row->status;
            $parameters[] = $row->sourceUpdatedAt?->format('Y-m-d H:i:s');
            $parameters[] = $row->notes;
            $parameters[] = $row->errors === []
                ? null
                : json_encode($row->errors, JSON_THROW_ON_ERROR);
        }

        $this->pdo->prepare($sql)->execute($parameters);
    }

    private function classify(int $batchId): void
    {
        $this->pdo->prepare(
            "UPDATE import_rows
             SET action = 'skip', reason = 'invalid_row'
             WHERE batch_id = ? AND validation_errors IS NOT NULL",
        )->execute([$batchId]);

        $this->pdo->prepare(<<<'SQL'
            WITH valid AS MATERIALIZED (
                SELECT id,
                       email,
                       course_code,
                       starts_at,
                       row_no,
                       count(*) OVER (
                           PARTITION BY email, course_code, starts_at
                       ) AS key_total,
                       row_number() OVER (
                           PARTITION BY email, course_code, starts_at
                           ORDER BY row_no
                       ) AS key_occurrence
                FROM (
                    SELECT id, email, course_code, starts_at, row_number AS row_no
                    FROM import_rows
                    WHERE batch_id = ? AND validation_errors IS NULL
                ) AS staged
            )
            UPDATE import_rows AS r
            SET action = 'skip',
                reason = 'duplicate_in_file'
            FROM valid AS v
            WHERE r.id = v.id
              AND v.key_total > 1
              AND v.key_occurrence > 1
            SQL,
        )->execute([$batchId]);

        $this->pdo->prepare(<<<'SQL'
            WITH valid AS MATERIALIZED (
                SELECT id,
                       email,
                       course_code,
                       starts_at,
                       md5(jsonb_build_array(
                           first_name, last_name, role, ends_at, status,
                           source_updated_at, notes
                       )::text) AS payload
                FROM import_rows
                WHERE batch_id = ? AND validation_errors IS NULL
            ),
            repeated AS (
                SELECT email, course_code, starts_at
                FROM valid
                GROUP BY email, course_code, starts_at
                HAVING count(*) > 1
            ),
            variants AS (
                SELECT v.email, v.course_code, v.starts_at,
                       count(DISTINCT v.payload) AS variant_count
                FROM valid AS v
                JOIN repeated AS d
                  ON d.email = v.email
                 AND d.course_code = v.course_code
                 AND d.starts_at = v.starts_at
                GROUP BY v.email, v.course_code, v.starts_at
            )
            UPDATE import_rows AS r
            SET action = 'conflict',
                reason = 'duplicate_key_in_file'
            FROM valid AS v
            JOIN variants AS va
              ON va.email = v.email
             AND va.course_code = v.course_code
             AND va.starts_at = v.starts_at
            WHERE r.id = v.id
              AND va.variant_count > 1
            SQL,
        )->execute([$batchId]);

        $this->pdo->prepare(<<<'SQL'
            WITH incoming AS MATERIALIZED (
                SELECT r.id AS id,
                       r.email AS email,
                       r.first_name AS first_name,
                       r.last_name AS last_name,
                       r.course_code AS course_code,
                       r.role AS role,
                       r.starts_at AS starts_at,
                       r.ends_at AS ends_at,
                       r.status AS status,
                       r.source_updated_at AS source_updated_at,
                       r.notes AS notes,
                       e.id AS enrolment_id,
                       e.first_name AS stored_first_name,
                       e.last_name AS stored_last_name,
                       e.role AS stored_role,
                       e.ends_at AS stored_ends_at,
                       e.status AS stored_status,
                       e.source_updated_at AS stored_source_updated_at,
                       e.notes AS stored_notes
                FROM import_rows AS r
                LEFT JOIN enrolments AS e
                  ON e.email = r.email
                 AND e.course_code = r.course_code
                 AND e.starts_at = r.starts_at
                WHERE r.batch_id = ? AND r.action IS NULL AND r.validation_errors IS NULL
            )
            UPDATE import_rows AS r
            SET action = CASE
                    WHEN i.enrolment_id IS NULL THEN 'create'
                    WHEN i.source_updated_at > i.stored_source_updated_at THEN 'update'
                    WHEN i.source_updated_at = i.stored_source_updated_at
                         AND i.first_name IS NOT DISTINCT FROM i.stored_first_name
                         AND i.last_name IS NOT DISTINCT FROM i.stored_last_name
                         AND i.role IS NOT DISTINCT FROM i.stored_role
                         AND i.ends_at IS NOT DISTINCT FROM i.stored_ends_at
                         AND i.status IS NOT DISTINCT FROM i.stored_status
                         AND i.source_updated_at IS NOT DISTINCT FROM i.stored_source_updated_at
                         AND i.notes IS NOT DISTINCT FROM i.stored_notes
                         THEN 'unchanged'
                    WHEN i.source_updated_at = i.stored_source_updated_at THEN 'conflict'
                    ELSE 'skip'
                END,
                reason = CASE
                    WHEN i.enrolment_id IS NULL THEN 'new'
                    WHEN i.source_updated_at > i.stored_source_updated_at
                         AND i.first_name IS NOT DISTINCT FROM i.stored_first_name
                         AND i.last_name IS NOT DISTINCT FROM i.stored_last_name
                         AND i.role IS NOT DISTINCT FROM i.stored_role
                         AND i.ends_at IS NOT DISTINCT FROM i.stored_ends_at
                         AND i.status IS NOT DISTINCT FROM i.stored_status
                         AND i.notes IS NOT DISTINCT FROM i.stored_notes
                         THEN 'source_newer_only'
                    WHEN i.source_updated_at > i.stored_source_updated_at THEN 'source_newer'
                    WHEN i.source_updated_at = i.stored_source_updated_at
                         AND i.first_name IS NOT DISTINCT FROM i.stored_first_name
                         AND i.last_name IS NOT DISTINCT FROM i.stored_last_name
                         AND i.role IS NOT DISTINCT FROM i.stored_role
                         AND i.ends_at IS NOT DISTINCT FROM i.stored_ends_at
                         AND i.status IS NOT DISTINCT FROM i.stored_status
                         AND i.source_updated_at IS NOT DISTINCT FROM i.stored_source_updated_at
                         AND i.notes IS NOT DISTINCT FROM i.stored_notes
                         THEN 'same_data'
                    WHEN i.source_updated_at = i.stored_source_updated_at THEN 'same_source_timestamp'
                    ELSE 'stale_source'
                END,
                enrolment_id = i.enrolment_id,
                before = CASE WHEN i.enrolment_id IS NULL THEN NULL ELSE jsonb_build_object(
                    'email', i.email,
                    'first_name', i.stored_first_name,
                    'last_name', i.stored_last_name,
                    'course_code', i.course_code,
                    'role', i.stored_role,
                    'starts_at', to_char(i.starts_at, 'YYYY-MM-DD"T"HH24:MI:SS"Z"'),
                    'ends_at', to_char(i.stored_ends_at, 'YYYY-MM-DD"T"HH24:MI:SS"Z"'),
                    'status', i.stored_status,
                    'source_updated_at', to_char(i.stored_source_updated_at, 'YYYY-MM-DD"T"HH24:MI:SS"Z"'),
                    'notes', i.stored_notes
                ) END,
                changed_fields = CASE
                    WHEN i.enrolment_id IS NULL THEN '[]'::jsonb
                    ELSE to_jsonb(array_remove(ARRAY[
                        CASE WHEN i.first_name IS DISTINCT FROM i.stored_first_name
                             THEN 'first_name' END,
                        CASE WHEN i.last_name IS DISTINCT FROM i.stored_last_name
                             THEN 'last_name' END,
                        CASE WHEN i.role IS DISTINCT FROM i.stored_role THEN 'role' END,
                        CASE WHEN i.ends_at IS DISTINCT FROM i.stored_ends_at THEN 'ends_at' END,
                        CASE WHEN i.status IS DISTINCT FROM i.stored_status THEN 'status' END,
                        CASE WHEN i.source_updated_at IS DISTINCT FROM i.stored_source_updated_at
                             THEN 'source_updated_at' END,
                        CASE WHEN i.notes IS DISTINCT FROM i.stored_notes THEN 'notes' END
                    ]::text[], NULL))
                END
            FROM incoming AS i
            WHERE r.batch_id = ? AND r.id = i.id
            SQL,
        )->execute([$batchId, $batchId]);

        $valid = $this->pdo->prepare(
            'SELECT count(*) FROM import_rows
             WHERE batch_id = ? AND validation_errors IS NULL',
        );
        $valid->execute([$batchId]);
        $deletionsSkipped = (int) $valid->fetchColumn() === 0;

        if (!$deletionsSkipped) {
            $this->pdo->prepare(
                "INSERT INTO import_rows (
                     batch_id, row_number, email, course_code, starts_at,
                     enrolment_id, action, reason, before
                 )
                 SELECT ?, NULL, e.email, e.course_code, e.starts_at,
                        e.id, 'delete', 'missing_from_file',
                        jsonb_build_object(
                            'email', e.email,
                            'first_name', e.first_name,
                            'last_name', e.last_name,
                            'course_code', e.course_code,
                            'role', e.role,
                            'starts_at', to_char(e.starts_at, 'YYYY-MM-DD\"T\"HH24:MI:SS\"Z\"'),
                            'ends_at', to_char(e.ends_at, 'YYYY-MM-DD\"T\"HH24:MI:SS\"Z\"'),
                            'status', e.status,
                            'source_updated_at', to_char(e.source_updated_at, 'YYYY-MM-DD\"T\"HH24:MI:SS\"Z\"'),
                            'notes', e.notes
                        )
                 FROM enrolments AS e
                 WHERE NOT EXISTS (
                     SELECT 1
                     FROM import_rows AS r
                     WHERE r.batch_id = ?
                       AND r.row_number IS NOT NULL
                       AND r.email = e.email
                       AND r.course_code = e.course_code
                       AND r.starts_at = e.starts_at
                 )",
            )->execute([$batchId, $batchId]);
        }

        $counts = $this->pdo->prepare(
            "SELECT
                 count(*) FILTER (WHERE action = 'create') AS create_count,
                 count(*) FILTER (WHERE action = 'update') AS update_count,
                 count(*) FILTER (WHERE action = 'unchanged') AS unchanged_count,
                 count(*) FILTER (WHERE action = 'skip') AS skip_count,
                 count(*) FILTER (WHERE action = 'conflict') AS conflict_count,
                 count(*) FILTER (WHERE action = 'delete') AS delete_count
             FROM import_rows
             WHERE batch_id = ?",
        );
        $counts->execute([$batchId]);
        $row = $counts->fetch(PDO::FETCH_ASSOC);

        if ($row === false) {
            throw new \RuntimeException('Classification did not return counts.');
        }

        $this->pdo->prepare(
            'UPDATE import_batches
             SET create_count = :create_count,
                 update_count = :update_count,
                 unchanged_count = :unchanged_count,
                 skip_count = :skip_count,
                 conflict_count = :conflict_count,
                 delete_count = :delete_count,
                 deletions_skipped = :deletions_skipped,
                 status = :status
             WHERE id = :id',
        )->execute([
            'create_count' => (int) $row['create_count'],
            'update_count' => (int) $row['update_count'],
            'unchanged_count' => (int) $row['unchanged_count'],
            'skip_count' => (int) $row['skip_count'],
            'conflict_count' => (int) $row['conflict_count'],
            'delete_count' => (int) $row['delete_count'],
            'deletions_skipped' => $deletionsSkipped ? 'true' : 'false',
            'status' => ImportStatus::Previewed->value,
            'id' => $batchId,
        ]);
    }

    private function lockBatch(int $batchId): ?ImportBatch
    {
        $statement = $this->pdo->prepare(
            'SELECT * FROM import_batches WHERE id = ? FOR UPDATE',
        );
        $statement->execute([$batchId]);

        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return $row === false ? null : $this->hydrateBatch($row);
    }

    /**
     * @param array<string, mixed> $row
     */
    private function hydrateBatch(array $row): ImportBatch
    {
        $utc = new DateTimeZone('UTC');

        return new ImportBatch(
            id: (int) $row['id'],
            filename: (string) $row['filename'],
            checksum: (string) $row['checksum'],
            status: ImportStatus::from((string) $row['status']),
            createCount: (int) $row['create_count'],
            updateCount: (int) $row['update_count'],
            unchangedCount: (int) $row['unchanged_count'],
            skipCount: (int) $row['skip_count'],
            conflictCount: (int) $row['conflict_count'],
            deleteCount: (int) $row['delete_count'],
            appliedCreated: (int) $row['applied_created'],
            appliedUpdated: (int) $row['applied_updated'],
            appliedDeleted: (int) $row['applied_deleted'],
            deletionsSkipped: $this->toBool($row['deletions_skipped']),
            errorMessage: $row['error_message'] === null ? null : (string) $row['error_message'],
            createdAt: new DateTimeImmutable((string) $row['created_at'], $utc),
            appliedAt: $row['applied_at'] === null
                ? null
                : new DateTimeImmutable((string) $row['applied_at'], $utc),
        );
    }

    /**
     * @param array<string, mixed> $row
     */
    private function hydrateRow(array $row): ImportRow
    {
        $utc = new DateTimeZone('UTC');
        $errors = $row['validation_errors'] === null
            ? []
            : json_decode((string) $row['validation_errors'], true, 512, JSON_THROW_ON_ERROR);
        $before = $row['before'] === null
            ? null
            : json_decode((string) $row['before'], true, 512, JSON_THROW_ON_ERROR);
        $changedFields = $row['changed_fields'] === null
            ? []
            : json_decode((string) $row['changed_fields'], true, 512, JSON_THROW_ON_ERROR);
        $action = $row['action'] === null ? null : ImportAction::tryFrom((string) $row['action']);
        $reason = $row['reason'] === null ? null : ImportReason::tryFrom((string) $row['reason']);

        $after = null;

        if ($errors === [] && $action !== ImportAction::Delete) {
            $after = [
                'email' => $row['email'],
                'first_name' => $row['first_name'],
                'last_name' => $row['last_name'],
                'course_code' => $row['course_code'],
                'role' => $row['role'],
                'starts_at' => $this->formatTimestamp($row['starts_at']),
                'ends_at' => $this->formatTimestamp($row['ends_at']),
                'status' => $row['status'],
                'source_updated_at' => $this->formatTimestamp($row['source_updated_at']),
                'notes' => $row['notes'],
            ];
        }

        return new ImportRow(
            rowNumber: $row['row_number'] === null ? null : (int) $row['row_number'],
            action: $action,
            reason: $reason,
            email: $row['email'] === null ? null : (string) $row['email'],
            courseCode: $row['course_code'] === null ? null : (string) $row['course_code'],
            startsAt: $row['starts_at'] === null
                ? null
                : new DateTimeImmutable((string) $row['starts_at'], $utc),
            before: $before,
            after: $after,
            changedFields: $changedFields,
            errors: $errors,
        );
    }

    private function formatTimestamp(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        return (new DateTimeImmutable((string) $value, new DateTimeZone('UTC')))
            ->format('Y-m-d\TH:i:s\Z');
    }

    private function toBool(mixed $value): bool
    {
        return $value === true || $value === 1 || $value === '1' || $value === 't';
    }
}
