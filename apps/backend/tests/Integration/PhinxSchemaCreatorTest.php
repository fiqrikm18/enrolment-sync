<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Infrastructure\Database\ConnectionFactory;
use App\Infrastructure\Database\Migration\PhinxRunner;
use App\Infrastructure\Database\Schema\PhinxSchemaCreator;
use PDO;
use PHPUnit\Framework\TestCase;

final class PhinxSchemaCreatorTest extends TestCase
{
    private string $database;

    /**
     * @var list<string>
     */
    private array $temporaryFiles = [];

    protected function setUp(): void
    {
        $this->database = 'test_schema_' . bin2hex(random_bytes(6));
    }

    protected function tearDown(): void
    {
        foreach ($this->temporaryFiles as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }

        $config = $this->config();
        $maintenance = $config;
        $maintenance['database']['database'] = 'postgres';

        $pdo = (new ConnectionFactory())->create($maintenance);
        $pdo->exec(sprintf('DROP DATABASE IF EXISTS "%s"', $this->database));
    }

    public function testCreatesTheDatabaseAndAppliesEveryMigration(): void
    {
        $config = $this->config();
        $config['database']['database'] = $this->database;

        $creator = new PhinxSchemaCreator(
            new ConnectionFactory(),
            new PhinxRunner(dirname(__DIR__, 2), $this->phinxConfigFile($config)),
            $config,
        );

        $result = $creator->create();

        self::assertTrue($result->databaseCreated);
        self::assertTrue($result->schemaUpToDate);
        self::assertSame($this->database, $result->database);

        $pdo = (new ConnectionFactory())->create($config);

        $tables = $pdo->query(
            "SELECT table_name FROM information_schema.tables
             WHERE table_schema = 'public' ORDER BY table_name",
        )->fetchAll(PDO::FETCH_COLUMN);

        self::assertContains('enrolments', $tables);
        self::assertContains('import_batches', $tables);
        self::assertContains('import_rows', $tables);

        $index = $pdo->query(
            "SELECT indexname FROM pg_indexes
             WHERE tablename = 'enrolments'
               AND indexname = 'uniq_enrolments_email_course_starts_at'",
        )->fetchColumn();

        self::assertSame('uniq_enrolments_email_course_starts_at', $index);
    }

    /**
     * @return array<string, mixed>
     */
    private function config(): array
    {
        return require dirname(__DIR__, 2) . '/config/bootstrap.php';
    }

    /**
     * @param array<string, mixed> $config
     */
    private function phinxConfigFile(array $config): string
    {
        $projectRoot = dirname(__DIR__, 2);

        $phinx = [
            'paths' => [
                'migrations' => $projectRoot . '/database/migrations',
                'seeds' => $projectRoot . '/database/seeds',
            ],
            'environments' => [
                'default_migration_table' => 'phinxlog',
                'default_environment' => 'development',
                'development' => [
                    'adapter' => 'pgsql',
                    'host' => $config['database']['host'],
                    'name' => $config['database']['database'],
                    'user' => $config['database']['username'],
                    'pass' => $config['database']['password'],
                    'port' => $config['database']['port'],
                    'charset' => $config['database']['charset'],
                    'schema' => 'public',
                ],
            ],
            'version_order' => 'creation',
        ];

        $path = tempnam(sys_get_temp_dir(), 'phinx-') . '.php';
        file_put_contents($path, '<?php return ' . var_export($phinx, true) . ';');
        $this->temporaryFiles[] = $path;

        return $path;
    }
}
