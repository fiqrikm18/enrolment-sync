<?php

declare(strict_types=1);

namespace App\Infrastructure\Database;

use App\Application\Database\TransactionManagerInterface;
use Generator;
use PDO;
use Throwable;

final readonly class PdoTransactionManager implements TransactionManagerInterface
{
    public function __construct(
        private PDO $pdo,
    ) {
    }

    public function transactional(callable $work): mixed
    {
        $this->pdo->beginTransaction();

        try {
            $result = $work();
            $this->pdo->commit();

            return $result;
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            throw $exception;
        }
    }

    public function transactionalStream(Generator $rows): Generator
    {
        $this->pdo->beginTransaction();

        try {
            foreach ($rows as $row) {
                yield $row;
            }

            $this->pdo->commit();
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            throw $exception;
        }
    }
}
