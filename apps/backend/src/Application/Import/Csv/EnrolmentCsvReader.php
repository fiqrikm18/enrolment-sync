<?php

declare(strict_types=1);

namespace App\Application\Import\Csv;

use App\Application\Import\Exception\InvalidImportException;
use Generator;

final class EnrolmentCsvReader
{
    public const REQUIRED_COLUMNS = [
        'email',
        'first_name',
        'last_name',
        'course_code',
        'role',
        'starts_at',
        'ends_at',
        'status',
        'source_updated_at',
        'notes',
    ];

    /**
     * @param resource $stream
     */
    public function readHeader($stream): CsvHeader
    {
        $header = fgetcsv($stream, 0, ',', '"', '');

        if ($header === false || $header === [null]) {
            throw new InvalidImportException('The import file is empty.');
        }

        $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $header[0]) ?? (string) $header[0];

        $columns = [];
        $required = array_fill_keys(self::REQUIRED_COLUMNS, true);
        $duplicates = [];

        foreach ($header as $index => $name) {
            $name = trim((string) $name);

            if ($name === '') {
                continue;
            }

            if (isset($columns[$name])) {
                if (isset($required[$name]) && !isset($duplicates[$name])) {
                    $duplicates[] = $name;
                }

                continue;
            }

            $columns[$name] = (int) $index;
        }

        if ($duplicates !== []) {
            throw new InvalidImportException(sprintf(
                'The import file has duplicate header: %s.',
                implode(', ', $duplicates),
            ));
        }

        $missing = array_values(array_diff(self::REQUIRED_COLUMNS, array_keys($columns)));

        if ($missing !== []) {
            throw new InvalidImportException(sprintf(
                'The import file is missing required columns: %s.',
                implode(', ', $missing),
            ));
        }

        return new CsvHeader($columns, count($header));
    }

    /**
     * @param resource $stream
     * @return Generator<CsvRecord>
     */
    public function records($stream, CsvHeader $header): Generator
    {
        $rowNumber = 1;

        while (($values = fgetcsv($stream, 0, ',', '"', '')) !== false) {
            $rowNumber++;

            if ($values === [null] || (count($values) === 1 && trim((string) ($values[0] ?? '')) === '')) {
                continue;
            }

            $actualColumns = count($values);

            if ($actualColumns !== $header->expectedColumnCount) {
                yield new CsvRecord($rowNumber, null, $actualColumns, $header->expectedColumnCount);
                continue;
            }

            $mapped = [];

            foreach ($header->columns as $name => $index) {
                $mapped[$name] = (string) ($values[$index] ?? '');
            }

            yield new CsvRecord($rowNumber, $mapped, $actualColumns, $header->expectedColumnCount);
        }
    }
}
