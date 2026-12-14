<?php

declare(strict_types=1);

namespace App\Application\Import;

enum RowValidationReason: string
{
    case InvalidEmail = 'invalid_email';
    case MissingField = 'missing_field';
    case BadDate = 'bad_date';
    case EndsBeforeStart = 'ends_before_start';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(
            static fn (self $case): string => $case->value,
            self::cases(),
        );
    }
}
