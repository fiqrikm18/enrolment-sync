<?php

declare(strict_types=1);

namespace App\Infrastructure\Database;

use PDO;

final class ConnectionFactory implements ConnectionFactoryInterface
{
    public function create(array $config): PDO
    {
        $database = $config['database'];

        $dsn = sprintf(
            'pgsql:host=%s;port=%d;dbname=%s',
            $database['host'],
            $database['port'],
            $database['database'],
        );

        $pdo = new PDO($dsn, $database['username'], $database['password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);

        $pdo->exec("SET TIME ZONE 'UTC'");

        return $pdo;
    }
}
