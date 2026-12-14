<?php

declare(strict_types=1);

namespace App\Infrastructure\Database;

use PDO;

interface ConnectionFactoryInterface
{
    /**
     * @param array<string, mixed> $config
     */
    public function create(array $config): PDO;
}
