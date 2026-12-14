<?php

declare(strict_types=1);

namespace App\Application\Import\Csv;

use App\Application\Import\RowValidationReason;
use DateTimeImmutable;

final readonly class EnrolmentRowNormalizer
{
    private const ROLES = ['student', 'assistant', 'teacher'];
    private const STATUSES = ['active', 'suspended'];

    public function __construct(
        private UtcTimestampParser $timestamps,
    ) {
    }

    public function normalise(CsvRecord $record): StagedImportRow
    {
        if ($record->values === null) {
            return new StagedImportRow(
                rowNumber: $record->rowNumber,
                email: null,
                firstName: null,
                lastName: null,
                courseCode: null,
                role: null,
                status: null,
                startsAt: null,
                endsAt: null,
                sourceUpdatedAt: null,
                notes: null,
                errors: [[
                    'field' => 'row',
                    'message' => sprintf(
                        'Expected %d columns, got %d.',
                        $record->expectedColumns,
                        $record->actualColumns,
                    ),
                ]],
                failureReason: RowValidationReason::MissingField,
            );
        }

        $values = $record->values;
        $failures = [];

        $email = mb_strtolower(trim($values['email'] ?? ''));

        if ($email === '') {
            $failures[] = $this->failure(
                'email',
                'email is required.',
                RowValidationReason::MissingField,
            );
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $failures[] = $this->failure(
                'email',
                'email must be a valid email address.',
                RowValidationReason::InvalidEmail,
            );
        } elseif (mb_strlen($email) > 255) {
            $failures[] = $this->failure(
                'email',
                'email must be at most 255 characters.',
                RowValidationReason::InvalidEmail,
            );
            $email = null;
        }

        $firstName = $this->normaliseName($values['first_name'] ?? '');

        if ($firstName === '') {
            $failures[] = $this->failure(
                'first_name',
                'first_name is required.',
                RowValidationReason::MissingField,
            );
            $firstName = null;
        } elseif (mb_strlen($firstName) > 100) {
            $failures[] = $this->failure(
                'first_name',
                'first_name must be at most 100 characters.',
                RowValidationReason::MissingField,
            );
            $firstName = null;
        }

        $lastName = $this->normaliseName($values['last_name'] ?? '');

        if ($lastName === '') {
            $lastName = null;
        } elseif (mb_strlen($lastName) > 100) {
            $failures[] = $this->failure(
                'last_name',
                'last_name must be at most 100 characters.',
                RowValidationReason::MissingField,
            );
            $lastName = null;
        }

        $courseCode = trim($values['course_code'] ?? '');

        if ($courseCode === '') {
            $failures[] = $this->failure(
                'course_code',
                'course_code is required.',
                RowValidationReason::MissingField,
            );
            $courseCode = null;
        } elseif (mb_strlen($courseCode) > 32) {
            $failures[] = $this->failure(
                'course_code',
                'course_code must be at most 32 characters.',
                RowValidationReason::MissingField,
            );
            $courseCode = null;
        }

        $role = trim($values['role'] ?? '');

        if ($role === '') {
            $failures[] = $this->failure(
                'role',
                'role is required.',
                RowValidationReason::MissingField,
            );
        } elseif (!in_array($role, self::ROLES, true)) {
            $failures[] = $this->failure(
                'role',
                'role must be one of: student, assistant, teacher.',
                RowValidationReason::MissingField,
            );
        }

        $startsAt = $this->requiredTimestamp(
            $values,
            'starts_at',
            $failures,
        );
        $endsAt = $this->requiredTimestamp(
            $values,
            'ends_at',
            $failures,
        );

        if ($startsAt !== null && $endsAt !== null && $endsAt < $startsAt) {
            $failures[] = $this->failure(
                'ends_at',
                'ends_at must not be before starts_at.',
                RowValidationReason::EndsBeforeStart,
            );
        }

        $status = trim($values['status'] ?? '');

        if ($status === '') {
            $failures[] = $this->failure(
                'status',
                'status is required.',
                RowValidationReason::MissingField,
            );
        } elseif (!in_array($status, self::STATUSES, true)) {
            $failures[] = $this->failure(
                'status',
                'status must be one of: active, suspended.',
                RowValidationReason::MissingField,
            );
        }

        $sourceUpdatedAt = $this->requiredTimestamp(
            $values,
            'source_updated_at',
            $failures,
        );

        $notes = trim($values['notes'] ?? '');
        $notes = $notes === '' ? null : $notes;

        return new StagedImportRow(
            rowNumber: $record->rowNumber,
            email: $email,
            firstName: $firstName,
            lastName: $lastName,
            courseCode: $courseCode,
            role: $role === '' ? null : $role,
            status: $status === '' ? null : $status,
            startsAt: $startsAt,
            endsAt: $endsAt,
            sourceUpdatedAt: $sourceUpdatedAt,
            notes: $notes,
            errors: array_map(
                static fn (array $failure): array => [
                    'field' => $failure['field'],
                    'message' => $failure['message'],
                ],
                $failures,
            ),
            failureReason: $failures[0]['reason'] ?? null,
        );
    }

    private function normaliseName(string $value): string
    {
        $value = preg_replace('/[\x00-\x1F\x7F]/u', ' ', $value) ?? $value;
        $value = preg_replace('/\s+/u', ' ', $value) ?? $value;

        return trim($value);
    }

    /**
     * @param array<string, string> $values
     * @param list<array{field: string, message: string, reason: RowValidationReason}> $failures
     */
    private function requiredTimestamp(
        array $values,
        string $field,
        array &$failures,
    ): ?DateTimeImmutable {
        $raw = trim($values[$field] ?? '');

        if ($raw === '') {
            $failures[] = $this->failure(
                $field,
                sprintf('%s is required.', $field),
                RowValidationReason::MissingField,
            );

            return null;
        }

        $parsed = $this->timestamps->parse($raw);

        if ($parsed === null) {
            $failures[] = $this->failure(
                $field,
                sprintf('%s must be a valid ISO 8601 timestamp.', $field),
                RowValidationReason::BadDate,
            );

            return null;
        }

        return $parsed;
    }

    /**
     * @return array{field: string, message: string, reason: RowValidationReason}
     */
    private function failure(
        string $field,
        string $message,
        RowValidationReason $reason,
    ): array {
        return [
            'field' => $field,
            'message' => $message,
            'reason' => $reason,
        ];
    }
}
