<?php

declare(strict_types=1);

namespace App\Application\Import\Cli;

use App\Application\Database\TransactionManagerInterface;
use App\Application\Import\Csv\CsvHeader;
use App\Application\Import\Csv\EnrolmentCsvReader;
use App\Application\Import\Csv\EnrolmentRowNormalizer;
use App\Application\Import\Csv\StagedImportRow;
use App\Application\Import\Exception\InvalidImportException;
use App\Application\Import\ImportAction;
use App\Application\Import\ImportSource;
use App\Application\Import\RowValidationReason;
use App\Domain\Enrolment\Enrolment;
use App\Domain\Enrolment\EnrolmentBatchWriterInterface;
use App\Domain\Enrolment\EnrolmentIdentity;
use App\Domain\Enrolment\EnrolmentRepositoryInterface;
use App\Domain\Enrolment\EnrolmentRole;
use App\Domain\Enrolment\EnrolmentStatus;
use DateTimeImmutable;
use Generator;
use RuntimeException;

final readonly class CliImportService implements CliImportServiceInterface
{
    private const LOOKUP_BATCH_SIZE = 500;

    public function __construct(
        private EnrolmentCsvReader $reader,
        private EnrolmentRowNormalizer $normalizer,
        private EnrolmentRepositoryInterface $repository,
        private EnrolmentBatchWriterInterface $writer,
        private TransactionManagerInterface $transactions,
    ) {
    }

    /**
     * @return Generator<CliImportRow>
     */
    public function dryRun(ImportSource $source): Generator
    {
        return $this->process($source, false);
    }

    /**
     * @return Generator<CliImportRow>
     */
    public function import(ImportSource $source): Generator
    {
        return $this->transactions->transactionalStream(
            $this->process($source, true),
        );
    }

    /**
     * Reads the file twice: once to group the rows by email and course, once to classify
     * them. Rows are streamed out as they are classified so that the memory use stays
     * proportional to the batch size rather than to the file size.
     *
     * @return Generator<CliImportRow>
     */
    private function process(ImportSource $source, bool $write): Generator
    {
        $stream = $source->stream();
        $header = $this->reader->readHeader($stream);
        $groups = $this->groupRows($stream, $header);

        $this->rewind($stream);
        $header = $this->reader->readHeader($stream);

        $window = [];
        $pending = [];
        $line = 0;

        foreach ($this->reader->records($stream, $header) as $record) {
            $line++;
            $row = $this->normalizer->normalise($record);

            if ($row->failureReason !== null) {
                $window[] = ['line' => $line, 'outcome' => new CliImportRow(
                    $line,
                    ImportAction::Skip,
                    $this->reason($row->failureReason),
                )];

                continue;
            }

            $group = $groups[self::groupKey($row)] ?? null;

            if ($group !== null) {
                [$role, $firstTimestamp, $firstLine, $conflict] = explode("\0", $group);

                if ($conflict === '1') {
                    $window[] = ['line' => $line, 'outcome' => new CliImportRow(
                        $line,
                        ImportAction::Conflict,
                        CliImportReason::RoleConflictInFile,
                    )];

                    continue;
                }

                if ((int) $firstLine !== $line) {
                    $window[] = ['line' => $line, 'outcome' => new CliImportRow(
                        $line,
                        ImportAction::Skip,
                        $this->timestamp($row->sourceUpdatedAt) < $firstTimestamp
                            ? CliImportReason::StaleSource
                            : CliImportReason::DuplicateInFile,
                    )];

                    continue;
                }
            }

            $window[] = ['line' => $line, 'row' => $row];
            $pending[] = $row;

            if (count($pending) >= self::LOOKUP_BATCH_SIZE) {
                yield from $this->resolve($window, $pending, $write);
                $window = [];
                $pending = [];
            }
        }

        yield from $this->resolve($window, $pending, $write);
    }

    /**
     * Indexes the valid rows by email and course, keeping the role, the first source
     * timestamp, the first line, and whether the group mixes roles.
     *
     * @param resource $stream
     * @return array<string, string>
     */
    private function groupRows($stream, CsvHeader $header): array
    {
        $groups = [];
        $line = 0;

        foreach ($this->reader->records($stream, $header) as $record) {
            $line++;
            $row = $this->normalizer->normalise($record);

            if ($row->failureReason !== null) {
                continue;
            }

            $key = self::groupKey($row);
            $group = $groups[$key] ?? null;

            if ($group === null) {
                $groups[$key] = implode("\0", [
                    (string) $row->role,
                    $this->timestamp($row->sourceUpdatedAt),
                    (string) $line,
                    '0',
                ]);

                continue;
            }

            [$role, $firstTimestamp, $firstLine, $conflict] = explode("\0", $group);

            if ($conflict === '0' && $role !== $row->role) {
                $groups[$key] = implode("\0", [$role, $firstTimestamp, $firstLine, '1']);
            }
        }

        return $groups;
    }

    /**
     * Compares a window of rows with the stored enrolments and writes the rows that
     * create or update an enrolment.
     *
     * @param list<array{line: int, outcome?: CliImportRow, row?: StagedImportRow}> $window
     * @param list<StagedImportRow> $pending
     * @return Generator<CliImportRow>
     */
    private function resolve(array $window, array $pending, bool $write): Generator
    {
        $stored = $this->storedByIdentity($pending);
        $writes = [];

        foreach ($window as $entry) {
            if (isset($entry['outcome'])) {
                yield $entry['outcome'];

                continue;
            }

            $row = $entry['row'];
            $identity = self::identityKey($row);
            $outcome = $this->compareWithStored($row, $stored[$identity] ?? null, $entry['line']);

            if (
                $write
                && ($outcome->action === ImportAction::Create
                    || $outcome->action === ImportAction::Update)
            ) {
                $writes[] = $this->toEnrolment($row);
            }

            yield $outcome;
        }

        if ($write && $writes !== []) {
            $this->writer->upsert($writes);
        }
    }

    /**
     * @param list<StagedImportRow> $rows
     * @return array<string, Enrolment>
     */
    private function storedByIdentity(array $rows): array
    {
        $identities = [];

        foreach ($rows as $row) {
            $identities[] = new EnrolmentIdentity(
                (string) $row->email,
                (string) $row->courseCode,
                $this->startsAt($row),
            );
        }

        $stored = [];

        foreach ($this->repository->findByIdentities($identities) as $enrolment) {
            $stored[self::identityKeyFrom($enrolment)] = $enrolment;
        }

        return $stored;
    }

    private function compareWithStored(
        StagedImportRow $row,
        ?Enrolment $stored,
        int $line,
    ): CliImportRow {
        if ($stored === null) {
            return new CliImportRow($line, ImportAction::Create, CliImportReason::Ok);
        }

        $sourceUpdatedAt = $this->timestamp($row->sourceUpdatedAt);
        $storedUpdatedAt = $stored->sourceUpdatedAt->format('Y-m-d H:i:s');

        if ($sourceUpdatedAt > $storedUpdatedAt) {
            return new CliImportRow($line, ImportAction::Update, CliImportReason::Ok);
        }

        if ($sourceUpdatedAt < $storedUpdatedAt) {
            return new CliImportRow($line, ImportAction::Skip, CliImportReason::StaleSource);
        }

        if ($this->samePayload($row, $stored)) {
            return new CliImportRow($line, ImportAction::Unchanged, CliImportReason::Ok);
        }

        return new CliImportRow($line, ImportAction::Conflict, CliImportReason::DuplicateInFile);
    }

    private function samePayload(StagedImportRow $row, Enrolment $stored): bool
    {
        return $row->firstName === $stored->firstName
            && $row->lastName === $stored->lastName
            && $row->role === $stored->role->value
            && $this->timestamp($row->endsAt) === $stored->endsAt->format('Y-m-d H:i:s')
            && $row->status === $stored->status->value
            && $row->notes === $stored->notes;
    }

    private function toEnrolment(StagedImportRow $row): Enrolment
    {
        $email = $row->email;
        $firstName = $row->firstName;
        $courseCode = $row->courseCode;
        $role = $row->role;
        $status = $row->status;
        $startsAt = $this->startsAt($row);
        $endsAt = $row->endsAt;
        $sourceUpdatedAt = $row->sourceUpdatedAt;

        if (
            $email === null
            || $firstName === null
            || $courseCode === null
            || $role === null
            || $status === null
            || $endsAt === null
            || $sourceUpdatedAt === null
        ) {
            throw new RuntimeException('A validated row is missing required values.');
        }

        return new Enrolment(
            id: null,
            email: $email,
            firstName: $firstName,
            lastName: $row->lastName,
            courseCode: $courseCode,
            role: EnrolmentRole::from($role),
            startsAt: $startsAt,
            endsAt: $endsAt,
            status: EnrolmentStatus::from($status),
            sourceUpdatedAt: $sourceUpdatedAt,
            notes: $row->notes,
        );
    }

    private function startsAt(StagedImportRow $row): DateTimeImmutable
    {
        if ($row->startsAt === null) {
            throw new RuntimeException('A validated row is missing its start date.');
        }

        return $row->startsAt;
    }

    private function timestamp(?DateTimeImmutable $value): string
    {
        return $value?->format('Y-m-d H:i:s') ?? '';
    }

    private static function groupKey(StagedImportRow $row): string
    {
        return md5((string) $row->email . "\0" . (string) $row->courseCode, true);
    }

    private static function identityKey(StagedImportRow $row): string
    {
        return md5(
            (string) $row->email . "\0"
            . (string) $row->courseCode . "\0"
            . ($row->startsAt?->format('Y-m-d H:i:s') ?? ''),
            true,
        );
    }

    private static function identityKeyFrom(Enrolment $enrolment): string
    {
        return md5(
            $enrolment->email . "\0"
            . $enrolment->courseCode . "\0"
            . $enrolment->startsAt->format('Y-m-d H:i:s'),
            true,
        );
    }

    private function reason(RowValidationReason $reason): CliImportReason
    {
        return match ($reason) {
            RowValidationReason::InvalidEmail => CliImportReason::InvalidEmail,
            RowValidationReason::MissingField => CliImportReason::MissingField,
            RowValidationReason::BadDate => CliImportReason::BadDate,
            RowValidationReason::EndsBeforeStart => CliImportReason::EndsBeforeStart,
        };
    }

    /**
     * @param resource $stream
     */
    private function rewind($stream): void
    {
        $metadata = stream_get_meta_data($stream);

        if ($metadata['seekable'] !== true) {
            throw new InvalidImportException('The import file must be seekable.');
        }

        if (fseek($stream, 0) !== 0) {
            throw new InvalidImportException('Could not rewind the import file.');
        }
    }
}
