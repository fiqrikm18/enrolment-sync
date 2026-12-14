<?php

declare(strict_types=1);

namespace App\Application\Database;

use Generator;

interface TransactionManagerInterface
{
    /**
     * @template T
     * @param callable(): T $work
     * @return T
     */
    public function transactional(callable $work): mixed;

    /**
     * Keeps the transaction open until every row of the generator is consumed.
     *
     * @template T
     * @param Generator<T> $rows
     * @return Generator<T>
     */
    public function transactionalStream(Generator $rows): Generator;
}
