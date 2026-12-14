<?php

declare(strict_types=1);

namespace App\Application\Import\Csv;

use DateTimeImmutable;
use DateTimeZone;

final class UtcTimestampParser
{
    private const FORMATS = [
        '!Y-m-d\TH:i:s.uP',
        '!Y-m-d\TH:i:sP',
        '!Y-m-d\TH:i:s.uO',
        '!Y-m-d\TH:i:sO',
        '!Y-m-d\TH:i:s.u\Z',
        '!Y-m-d\TH:i:s\Z',
        '!Y-m-d\TH:i:s.u',
        '!Y-m-d\TH:i:s',
        '!Y-m-d H:i:s.u',
        '!Y-m-d H:i:s',
    ];

    public function parse(string $value): ?DateTimeImmutable
    {
        $value = trim($value);

        if ($value === '') {
            return null;
        }

        $utc = new DateTimeZone('UTC');

        foreach (self::FORMATS as $format) {
            $parsed = DateTimeImmutable::createFromFormat($format, $value, $utc);
            $errors = DateTimeImmutable::getLastErrors();

            if ($parsed === false) {
                continue;
            }

            if ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0)) {
                continue;
            }

            return $parsed->setTimezone($utc);
        }

        return null;
    }
}
