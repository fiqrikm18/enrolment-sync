<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Application\Database\TransactionManagerInterface;
use Generator;

final class ImmediateTransactionManager implements TransactionManagerInterface
{
    public int $calls = 0;

    public function transactional(callable $work): mixed
    {
        $this->calls++;

        return $work();
    }

    public function transactionalStream(Generator $rows): Generator
    {
        $this->calls++;

        yield from $rows;
    }
}
