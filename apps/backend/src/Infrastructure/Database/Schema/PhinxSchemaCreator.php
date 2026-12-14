<?php

declare(strict_types=1);

namespace App\Infrastructure\Database\Schema;

use App\Application\Schema\SchemaCreationResult;
use App\Application\Schema\SchemaCreatorInterface;
use App\Infrastructure\Database\ConnectionFactoryInterface;
use App\Infrastructure\Database\Migration\PhinxRunner;
use PDO;
use PDOException;
use RuntimeException;

final readonly class PhinxSchemaCreator implements SchemaCreatorInterface
{
    public function __construct(
        private ConnectionFactoryInterface $connectionFactory,
        private PhinxRunner $phinxRunner,
        private array $config,
    ) {
    }

    public function create(): SchemaCreationResult
    {
        $database = $this->config['database']['database'] ?? 'sync';
        $created = $this->ensureDatabaseExists($database);
        $output = [];

        $status = $this->phinxRunner->run(
            ['migrate', '-e', 'development'],
            static function (string $type, string $buffer) use (&$output): void {
                $output[] = $buffer;
            },
        );

        if ($status !== 0) {
            throw new RuntimeException(sprintf(
                'Migrations failed with exit code %d: %s',
                $status,
                trim(implode('', $output)),
            ));
        }

        return new SchemaCreationResult(
            database: $database,
            databaseCreated: $created,
            schemaUpToDate: $this->schemaUpToDate($output),
            output: $output,
        );
    }

    private function ensureDatabaseExists(string $database): bool
    {
        try {
            $this->connectionFactory->create($this->config);

            return false;
        } catch (PDOException $exception) {
            if (!str_contains($exception->getMessage(), 'does not exist')) {
                throw $exception;
            }
        }

        $maintenance = $this->config;
        $maintenance['database']['database'] = 'postgres';

        $pdo = $this->connectionFactory->create($maintenance);
        $pdo->exec(sprintf('CREATE DATABASE %s', $this->quoteIdentifier($database)));

        return true;
    }

    private function quoteIdentifier(string $identifier): string
    {
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $identifier)) {
            throw new RuntimeException(sprintf(
                'Database name "%s" is not a valid identifier.',
                $identifier,
            ));
        }

        return '"' . $identifier . '"';
    }

    /**
     * @param list<string> $output
     */
    private function schemaUpToDate(array $output): bool
    {
        foreach ($output as $buffer) {
            if (str_contains($buffer, 'All Done')) {
                return true;
            }
        }

        return false;
    }
}
