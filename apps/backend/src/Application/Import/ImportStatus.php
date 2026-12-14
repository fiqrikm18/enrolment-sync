<?php

declare(strict_types=1);

namespace App\Application\Import;

enum ImportStatus: string
{
    case Staged = 'staged';
    case Previewed = 'previewed';
    case Applied = 'applied';
    case Failed = 'failed';
}
