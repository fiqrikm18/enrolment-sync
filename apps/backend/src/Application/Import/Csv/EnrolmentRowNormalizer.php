<?php

declare(strict_types=1);

namespace App\Application\Import\Csv;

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
            );
        }

        $values = $record->values;
        $errors = [];

        $email = mb_strtolower(trim($values['email'] ?? ''));

        if ($email === '') {
            $errors[] = $this->error('email', 'email is required.');
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = $this->error('email', 'email must be a valid email address.');
        } elseif (mb_strlen($email) > 255) {
            $errors[] = $this->error('email', 'email must be at most 255 characters.');
            $email = null;
        }

        $firstName = $this->normaliseName($values['first_name'] ?? '');

        if ($firstName === '') {
            $errors[] = $this->error('first_name', 'first_name is required.');
            $firstName = null;
        } elseif (mb_strlen($firstName) > 100) {
            $errors[] = $this->error('first_name', 'first_name must be at most 100 characters.');
            $firstName = null;
        }

        $lastName = $this->normaliseName($values['last_name'] ?? '');

        if ($lastName === '') {
            $lastName = null;
        } elseif (mb_strlen($lastName) > 100) {
            $errors[] = $this->error('last_name', 'last_name must be at most 100 characters.');
            $lastName = null;
        }

        $courseCode = trim($values['course_code'] ?? '');

        if ($courseCode === '') {
            $errors[] = $this->error('course_code', 'course_code is required.');
            $courseCode = null;
        } elseif (mb_strlen($courseCode) > 32) {
            $errors[] = $this->error('course_code', 'course_code must be at most 32 characters.');
            $courseCode = null;
        }

        $role = trim($values['role'] ?? '');

        if ($role === '') {
            $errors[] = $this->error('role', 'role is required.');
        } elseif (!in_array($role, self::ROLES, true)) {
            $errors[] = $this->error('role', 'role must be one of: student, assistant, teacher.');
        }

        $startsAt = $this->requiredTimestamp($values, 'starts_at', $errors);
        $endsAt = $this->requiredTimestamp($values, 'ends_at', $errors);

        if ($startsAt !== null && $endsAt !== null && $endsAt < $startsAt) {
            $errors[] = $this->error('ends_at', 'ends_at must not be before starts_at.');
        }

        $status = trim($values['status'] ?? '');

        if ($status === '') {
            $errors[] = $this->error('status', 'status is required.');
        } elseif (!in_array($status, self::STATUSES, true)) {
            $errors[] = $this->error('status', 'status must be one of: active, suspended.');
        }

        $sourceUpdatedAt = $this->requiredTimestamp($values, 'source_updated_at', $errors);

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
            errors: $errors,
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
     * @param list<array{field: string, message: string}> $errors
     */
    private function requiredTimestamp(array $values, string $field, array &$errors): ?DateTimeImmutable
    {
        $raw = trim($values[$field] ?? '');

        if ($raw === '') {
            $errors[] = $this->error($field, sprintf('%s is required.', $field));

            return null;
        }

        $parsed = $this->timestamps->parse($raw);

        if ($parsed === null) {
            $errors[] = $this->error($field, sprintf('%s must be a valid ISO 8601 timestamp.', $field));

            return null;
        }

        return $parsed;
    }

    /**
     * @return array{field: string, message: string}
     */
    private function error(string $field, string $message): array
    {
        return ['field' => $field, 'message' => $message];
    }
}
