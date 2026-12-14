<?php

declare(strict_types=1);

namespace App\Application\Import;

enum ImportReason: string
{
    case New = 'new';
    case SourceNewer = 'source_newer';
    case SourceNewerOnly = 'source_newer_only';
    case SameData = 'same_data';
    case StaleSource = 'stale_source';
    case SameSourceTimestamp = 'same_source_timestamp';
    case InvalidRow = 'invalid_row';
    case DuplicateInFile = 'duplicate_in_file';
    case DuplicateKeyInFile = 'duplicate_key_in_file';
    case MissingFromFile = 'missing_from_file';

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
