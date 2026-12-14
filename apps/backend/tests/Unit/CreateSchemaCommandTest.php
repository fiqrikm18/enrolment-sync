<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Application\Schema\SchemaCreationResult;
use App\Application\Schema\SchemaCreatorInterface;
use App\Delivery\Console\Command\CreateSchemaCommand;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

final class CreateSchemaCommandTest extends TestCase
{
    public function testReportsThatTheSchemaIsReady(): void
    {
        $creator = new FakeSchemaCreator();
        $creator->result = new SchemaCreationResult(
            database: 'sync',
            databaseCreated: true,
            schemaUpToDate: true,
            output: ["All Done\n"],
        );

        $tester = new CommandTester(new CreateSchemaCommand($creator));
        $status = $tester->execute([]);

        self::assertSame(Command::SUCCESS, $status);

        $display = $tester->getDisplay();

        self::assertStringContainsString('Database "sync" created.', $display);
        self::assertStringContainsString('All Done', $display);
        self::assertStringContainsString('Schema for "sync" is ready.', $display);
    }

    public function testFailsWhenTheSchemaCannotBeCreated(): void
    {
        $creator = new FakeSchemaCreator();
        $creator->failure = new RuntimeException('database is unreachable');

        $tester = new CommandTester(new CreateSchemaCommand($creator));
        $status = $tester->execute([]);

        self::assertSame(Command::FAILURE, $status);
        self::assertStringContainsString('database is unreachable', $tester->getDisplay());
    }
}

final class FakeSchemaCreator implements SchemaCreatorInterface
{
    public ?SchemaCreationResult $result = null;

    public ?\Throwable $failure = null;

    public function create(): SchemaCreationResult
    {
        if ($this->failure !== null) {
            throw $this->failure;
        }

        return $this->result ?? new SchemaCreationResult('sync', false, true, []);
    }
}
