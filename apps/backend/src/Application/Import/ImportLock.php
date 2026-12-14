<?php

declare(strict_types=1);

namespace App\Application\Import;

final class ImportLock
{
    /**
     * Transaction-scoped lock shared by every writer that changes enrolments from an import.
     */
    public const ADVISORY_LOCK_KEY = 7_241_889_301;
}
